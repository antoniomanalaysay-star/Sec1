<?php
/* Stage 2 password reset using two security questions (no email codes yet). */
require_once __DIR__ . '/config.php';

if (!empty($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

if (isset($_GET['restart'])) {
    unset($_SESSION['reset']);
    redirect('forgot.php');
}

if (is_post()) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'identify') {
        $identity = trim((string)($_POST['identity'] ?? ''));
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute([$identity, strtolower($identity)]);
        $user = $stmt->fetch();

        if ($user) {
            $_SESSION['reset'] = [
                'user_id'  => (int)$user['id'],
                'attempts' => 0,
                'verified' => false,
            ];
            log_event($pdo, 'RESET_REQUESTED', $user['username'], (int)$user['id'], 'security questions shown');
        } else {
            flash('error', 'If that account exists, its recovery questions will appear.');
        }
        redirect('forgot.php');
    }

    if ($action === 'verify') {
        $reset = $_SESSION['reset'] ?? null;
        if (!$reset || empty($reset['user_id'])) {
            flash('error', 'Start the password reset again.');
            redirect('forgot.php?restart=1');
        }

        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([(int)$reset['user_id']]);
        $user = $stmt->fetch();

        $ok = $user
            && answer_matches((string)($_POST['answer1'] ?? ''), $user['auth_q1_hash'])
            && answer_matches((string)($_POST['answer2'] ?? ''), $user['auth_q2_hash']);

        if ($ok) {
            $_SESSION['reset']['verified'] = true;
            flash('success', 'Answers verified. Choose a new password.');
            redirect('forgot.php');
        }

        $_SESSION['reset']['attempts'] = (int)$reset['attempts'] + 1;
        if ($_SESSION['reset']['attempts'] >= 3) {
            unset($_SESSION['reset']);
            flash('error', 'Too many wrong answers. Start the password reset again.');
            redirect('forgot.php');
        }
        flash('error', 'One or both answers are incorrect. ' . (3 - (int)$_SESSION['reset']['attempts']) . ' attempt(s) left.');
        redirect('forgot.php');
    }

    if ($action === 'reset_password') {
        $reset = $_SESSION['reset'] ?? null;
        if (!$reset || empty($reset['verified'])) {
            flash('error', 'Verify your security answers first.');
            redirect('forgot.php');
        }

        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if (!valid_password($password)) {
            flash('error', 'Use 9-64 characters with uppercase, lowercase, a number and a symbol.');
        } elseif ($password !== $confirm) {
            flash('error', 'The two passwords do not match.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), (int)$reset['user_id']]);
            $stmt = $pdo->prepare('SELECT username FROM users WHERE id = ?');
            $stmt->execute([(int)$reset['user_id']]);
            $username = (string)$stmt->fetchColumn();
            log_event($pdo, 'PASSWORD_RESET', $username, (int)$reset['user_id'], 'recovered with security questions');
            unset($_SESSION['reset']);
            flash('success', 'Password changed. You can sign in now.');
            redirect('login.php');
        }
        redirect('forgot.php');
    }
}

$step = 'identify';
$resetUser = null;
if (!empty($_SESSION['reset']['user_id'])) {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([(int)$_SESSION['reset']['user_id']]);
    $resetUser = $stmt->fetch();
    if ($resetUser) {
        $step = !empty($_SESSION['reset']['verified']) ? 'reset' : 'questions';
    }
}

$questions = [];
if ($step === 'questions' && $resetUser) {
    foreach ([$resetUser['auth_q1_code'], $resetUser['auth_q2_code']] as $position => $code) {
        $stmt = $pdo->prepare('SELECT question FROM security_questions WHERE code = ?');
        $stmt->execute([$code]);
        $questions[$position + 1] = (string)$stmt->fetchColumn();
    }
}

page_start('Forgot password');
?>
<div class="auth-wrap">
    <div class="auth-art" aria-hidden="true">
        <div class="auth-star s-a"><?= orgbit_star('forgot-a') ?></div>
        <div class="auth-star s-b"><?= orgbit_star('forgot-b') ?></div>
    </div>

    <section class="auth-card">
        <div class="auth-brand">
            <div class="brand-mark"><?= orgbit_star('forgot-brand') ?></div>
            <span><?= e(APP_NAME) ?></span>
        </div>

        <?php if ($step === 'identify'): ?>
            <h1>Forgot password</h1>
            <p class="subtitle">Enter your username or email to see your recovery questions.</p>
            <?= flash_render() ?>
            <form method="post" action="forgot.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="identify">
                <label for="identity">Username or email</label>
                <input type="text" id="identity" name="identity" maxlength="100" required autofocus>
                <button class="btn btn-block" type="submit">Continue</button>
            </form>
            <p class="switch"><a href="login.php">Back to sign in</a></p>

        <?php elseif ($step === 'questions' && $resetUser): ?>
            <h1>Recovery questions</h1>
            <p class="subtitle">Answer both questions for <b><?= e($resetUser['username']) ?></b>.</p>
            <?= flash_render() ?>
            <form method="post" action="forgot.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="verify">
                <label for="answer1"><?= e($questions[1] ?? 'Question 1') ?></label>
                <input type="text" id="answer1" name="answer1" maxlength="50" required autofocus>
                <label for="answer2"><?= e($questions[2] ?? 'Question 2') ?></label>
                <input type="text" id="answer2" name="answer2" maxlength="50" required>
                <button class="btn btn-block" type="submit">Verify answers</button>
            </form>
            <p class="switch"><a href="forgot.php?restart=1">Start over</a> &middot; <a href="login.php">Back to sign in</a></p>

        <?php else: ?>
            <h1>Choose a new password</h1>
            <p class="subtitle">Your answers were verified. Set a new password.</p>
            <?= flash_render() ?>
            <form method="post" action="forgot.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_password">
                <label for="password">New password</label>
                <div class="password-wrap">
                    <input type="password" id="password" name="password" maxlength="64" data-password-meter required>
                    <button type="button" class="password-toggle" data-toggle-password data-password-target="password" aria-label="Show password">Show</button>
                </div>
                <div class="meter"><div class="meter-bar" data-meter-bar></div></div>
                <p class="field-note" data-meter-text>9-64 chars, mixed case, number and symbol.</p>
                <label for="confirm_password">Confirm new password</label>
                <input type="password" id="confirm_password" name="confirm_password" maxlength="64" data-confirm-target="password" required>
                <p class="field-note" data-confirm-note></p>
                <button class="btn btn-block" type="submit">Change password</button>
            </form>
            <p class="switch"><a href="forgot.php?restart=1">Start over</a> &middot; <a href="login.php">Back to sign in</a></p>
        <?php endif; ?>
    </section>
</div>
<?php page_end(); ?>
