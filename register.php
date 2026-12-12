<?php
/* Stage 2 registration: account, two security questions, CAPTCHA and consent. */
require_once __DIR__ . '/config.php';

if (!empty($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

$questions = [];
foreach ($pdo->query('SELECT code, question FROM security_questions ORDER BY code') as $row) {
    $questions[$row['code']] = $row['question'];
}

$fields = ['username', 'email', 'question1', 'answer1', 'question2', 'answer2'];
$values = array_fill_keys($fields, '');
$values['consent'] = '';
$errors = [];

if (is_post()) {
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        redirect('register.php');
    }
    csrf_check();

    foreach ($fields as $field) {
        $values[$field] = trim((string)($_POST[$field] ?? ''));
    }
    $values['email'] = strtolower($values['email']);
    $values['consent'] = (string)($_POST['consent'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if (!valid_username($values['username'])) {
        $errors['username'] = 'Username must be 6-20 letters, with no numbers or spaces.';
    } else {
        $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
        $check->execute([$values['username']]);
        if ((int)$check->fetchColumn() > 0) $errors['username'] = 'That username is already taken.';
    }

    if (!valid_email($values['email'])) {
        $errors['email'] = 'Enter a valid email address (100 characters max).';
    } else {
        $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $check->execute([$values['email']]);
        if ((int)$check->fetchColumn() > 0) $errors['email'] = 'That email address is already registered.';
    }

    if (!valid_password($password)) {
        $errors['password'] = 'Use 9-64 characters with uppercase, lowercase, a number and a symbol.';
    }
    if ($password !== $confirm || $confirm === '') {
        $errors['confirm_password'] = 'The two passwords do not match.';
    }

    $chosen = [];
    for ($i = 1; $i <= 2; $i++) {
        $code = $values['question' . $i];
        if (!isset($questions[$code])) {
            $errors['question' . $i] = 'Choose a security question.';
        } elseif (in_array($code, $chosen, true)) {
            $errors['question' . $i] = 'Choose a different question for the second slot.';
        } else {
            $chosen[] = $code;
        }
        if (!valid_answer($values['answer' . $i])) {
            $errors['answer' . $i] = 'The answer must be 2-50 letters and single spaces only.';
        }
    }

    if ($values['consent'] !== '1') {
        $errors['consent'] = 'You must agree to the privacy notice before registering.';
    }

    if (!captcha_verify((string)($_POST['captcha'] ?? ''))) {
        $errors['captcha'] = 'The CAPTCHA code is incorrect. Try the new code.';
        log_event($pdo, 'CAPTCHA_FAILED', $values['username'] !== '' ? $values['username'] : null, null, 'registration CAPTCHA incorrect');
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, email, password_hash, auth_q1_code, auth_q1_hash, auth_q2_code, auth_q2_hash, is_admin, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, NOW())'
        );
        $stmt->execute([
            $values['username'],
            $values['email'],
            password_hash($password, PASSWORD_DEFAULT),
            $values['question1'],
            answer_hash($values['answer1']),
            $values['question2'],
            answer_hash($values['answer2']),
        ]);
        $userId = (int)$pdo->lastInsertId();
        log_event($pdo, 'REGISTERED', $values['username'], $userId, 'account created without email verification (added in final stage)');
        complete_login($pdo, ['id' => $userId, 'username' => $values['username'], 'email' => $values['email']]);
        flash('success', 'Welcome to Orgbit! Your account is ready.');
        redirect('dashboard.php');
    }
}

page_start('Create account');
?>
<div class="auth-wrap">
    <div class="auth-art" aria-hidden="true">
        <div class="auth-star s-a"><?= orgbit_star('reg-a') ?></div>
        <div class="auth-star s-b"><?= orgbit_star('reg-b') ?></div>
        <div class="auth-star s-c"><?= orgbit_star('reg-c') ?></div>
    </div>

    <section class="auth-card wide">
        <div class="auth-brand">
            <div class="brand-mark"><?= orgbit_star('reg-brand') ?></div>
            <span><?= e(APP_NAME) ?></span>
        </div>
        <h1>Create account</h1>
        <p class="subtitle">Set up your account and two recovery questions.</p>
        <?= flash_render() ?>

        <form method="post" action="register.php" novalidate>
            <?= csrf_field() ?>
            <div class="hp-field" aria-hidden="true">
                <label for="website">Website</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="form-row">
                <div>
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" maxlength="20" value="<?= e($values['username']) ?>" placeholder="6-20 letters" required>
                    <?php if (!empty($errors['username'])): ?><p class="field-error"><?= e($errors['username']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label for="email">Email address</label>
                    <input type="email" id="email" name="email" maxlength="100" value="<?= e($values['email']) ?>" placeholder="you@school.edu" required>
                    <?php if (!empty($errors['email'])): ?><p class="field-error"><?= e($errors['email']) ?></p><?php endif; ?>
                </div>
            </div>

            <div class="form-row">
                <div>
                    <label for="password">Password</label>
                    <div class="password-wrap">
                        <input type="password" id="password" name="password" maxlength="64" data-password-meter required>
                        <button type="button" class="password-toggle" data-toggle-password data-password-target="password" aria-label="Show password">Show</button>
                    </div>
                    <div class="meter"><div class="meter-bar" data-meter-bar></div></div>
                    <p class="field-note" data-meter-text>9-64 chars, mixed case, number and symbol.</p>
                    <?php if (!empty($errors['password'])): ?><p class="field-error"><?= e($errors['password']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label for="confirm_password">Confirm password</label>
                    <input type="password" id="confirm_password" name="confirm_password" maxlength="64" data-confirm-target="password" required>
                    <p class="field-note" data-confirm-note></p>
                    <?php if (!empty($errors['confirm_password'])): ?><p class="field-error"><?= e($errors['confirm_password']) ?></p><?php endif; ?>
                </div>
            </div>

            <h3 class="form-subhead">Recovery questions</h3>
            <?php for ($i = 1; $i <= 2; $i++): ?>
                <div class="question-block">
                    <div>
                        <label for="question<?= $i ?>">Question <?= $i ?></label>
                        <select id="question<?= $i ?>" name="question<?= $i ?>" required>
                            <option value="">Choose a question</option>
                            <?php foreach ($questions as $code => $text): ?>
                                <option value="<?= e($code) ?>"<?= $values['question' . $i] === $code ? ' selected' : '' ?>><?= e($text) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!empty($errors['question' . $i])): ?><p class="field-error"><?= e($errors['question' . $i]) ?></p><?php endif; ?>
                    </div>
                    <div>
                        <label for="answer<?= $i ?>">Answer <?= $i ?></label>
                        <input type="text" id="answer<?= $i ?>" name="answer<?= $i ?>" maxlength="50" value="<?= e($values['answer' . $i]) ?>" placeholder="Letters only" required>
                        <?php if (!empty($errors['answer' . $i])): ?><p class="field-error"><?= e($errors['answer' . $i]) ?></p><?php endif; ?>
                    </div>
                </div>
            <?php endfor; ?>

            <label for="captcha">CAPTCHA</label>
            <div class="captcha-row">
                <input type="text" id="captcha" name="captcha" maxlength="6" autocomplete="off" placeholder="Enter the 6 characters" required>
                <img class="captcha-img" src="captcha.php" alt="CAPTCHA code" data-captcha-image data-captcha-refresh title="Click for a new code">
                <button type="button" class="captcha-refresh" data-captcha-refresh>New code</button>
            </div>
            <?php if (!empty($errors['captcha'])): ?><p class="field-error"><?= e($errors['captcha']) ?></p><?php endif; ?>

            <label class="check-line">
                <input type="checkbox" name="consent" value="1"<?= $values['consent'] === '1' ? ' checked' : '' ?>>
                <span>I agree to the <a href="privacy.php" target="_blank" rel="noopener">privacy notice</a>.</span>
            </label>
            <?php if (!empty($errors['consent'])): ?><p class="field-error"><?= e($errors['consent']) ?></p><?php endif; ?>

            <button class="btn btn-block" type="submit">Create account</button>
        </form>

        <p class="switch">Already have an account? <a href="login.php">Sign in</a></p>
    </section>
</div>
<?php page_end(); ?>
