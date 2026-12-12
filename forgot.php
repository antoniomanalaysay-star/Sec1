<?php
/* Forgot Password: username or email, CAPTCHA, two different security questions, then reset OTP. */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/mailer.php';

$questions = [];
foreach ($pdo->query('SELECT code, question FROM auth_questions ORDER BY code') as $row) {
    $questions[$row['code']] = $row['question'];
}

$dummyHash = '$2y$10$u4ljlJrEFgrj5V6qh5aOpeO1mjTcQmFriFY5Af/gbGQsU1IF7J4nG';
$values = [
    'username' => '',
    'question1' => '', 'answer1' => '',
    'question2' => '', 'answer2' => '',
];
$lockSeconds = 0;
$notice = '';
/* One message for every failure so this step never reveals which part was wrong. */
$genericError = 'Invalid username, verification answer, or check code.';
$requestFailed = false;

if (is_post()) {
    if (trim((string)($_POST['website'] ?? '')) !== '') redirect('forgot.php');
    csrf_check();

    foreach (array_keys($values) as $key) $values[$key] = trim((string)($_POST[$key] ?? ''));
    $typed = $values['username'];
    $identity = mb_strtolower($typed);

    $captchaOk = captcha_verify((string)($_POST['captcha'] ?? ''));
    if (!$captchaOk) log_event($pdo, 'CAPTCHA_FAILED', $typed !== '' ? $typed : null, null, 'reset CAPTCHA incorrect');

    $identityOk = valid_username($typed) || valid_email($identity);
    $code1 = $values['question1'];
    $code2 = $values['question2'];
    $questionsOk = isset($questions[$code1]) && isset($questions[$code2]) && $code1 !== $code2;
    $answersOk = valid_auth_answer($values['answer1']) && valid_auth_answer($values['answer2']);
    $validForm = $captchaOk && $identityOk && $questionsOk && $answersOk;

    $user = null;
    $matches = false;
    if ($validForm) {
        $s = $pdo->prepare('SELECT * FROM users WHERE LOWER(username) = ? OR email = ? ORDER BY id DESC LIMIT 1');
        $s->execute([$identity, $identity]);
        $user = $s->fetch(PDO::FETCH_ASSOC) ?: null;

        $accountLocked = $user && !empty($user['locked_until']) && strtotime((string)$user['locked_until']) > time();
        if ($accountLocked) $lockSeconds = max(1, (int)strtotime((string)$user['locked_until']) - time());

        $columns = ($user && !$accountLocked)
            ? auth_question_columns($pdo, (int)$user['id'])
            : [];
        $column1 = $columns[$code1] ?? '';
        $column2 = $columns[$code2] ?? '';
        $stored1 = ($user && !$accountLocked && $column1 !== '' && !empty($user[$column1]))
            ? (string)$user[$column1]
            : $dummyHash;
        $stored2 = ($user && !$accountLocked && $column2 !== '' && !empty($user[$column2]))
            ? (string)$user[$column2]
            : $dummyHash;
        $matches = verify_auth_answer($values['answer1'], $stored1)
            && verify_auth_answer($values['answer2'], $stored2)
            && $user && !$accountLocked;
    } else {
        /* Keep response shape consistent when the form is invalid. */
        verify_auth_answer($values['answer1'] !== '' ? $values['answer1'] : 'x', $dummyHash);
        verify_auth_answer($values['answer2'] !== '' ? $values['answer2'] : 'x', $dummyHash);
    }

    if ($matches) {
        log_event(
            $pdo,
            'RESET_REQUESTED',
            $typed,
            (int)$user['id'],
            'questions ' . $code1 . ' and ' . $code2 . ' answered correctly'
        );
        begin_otp_session((int)$user['id'], (string)$user['email'], 'reset', [
            'question_code' => $code1,
            'question_codes' => [$code1, $code2],
        ]);
        $otp = issue_otp($pdo, (int)$user['id'], 'reset', (string)$_SESSION['pending_otp']['token']);
        send_otp_email($pdo, (string)$user['email'], $otp, 'reset', (int)$user['id']);
        redirect('otp.php');
    }

    /* Every failure path uses the same message and counts toward the same lockout. */
    [$seconds] = record_login_failure($pdo, $user, $typed, 'password reset');
    if ($lockSeconds === 0) $lockSeconds = $seconds;
    $requestFailed = true;
}

$questionOptions = function (int $index) use ($questions, $values): string {
    $html = '<option value="">Choose a question</option>';
    $earlier = $values['question1'] !== '' ? [$values['question1']] : [];
    foreach ($questions as $qcode => $text) {
        $selected = $values['question' . $index] === $qcode ? ' selected' : '';
        $disabled = $index > 1 && in_array($qcode, $earlier, true) ? ' disabled' : '';
        $html .= '<option value="' . e($qcode) . '"' . $selected . $disabled . '>' . e($text) . '</option>';
    }
    return $html;
};

page_start('Forgot Password', 'visitor');
?>
<div class="auth-shell reset-shell">
    <?php echo auth_art_side('reset'); ?>

    <section class="form-side reset-side">
        <?php echo auth_brand('reset'); ?>
        <h1>Forgot Password</h1>
        <p class="subtitle">Complete every field below.</p>

        <?php if ($notice !== ''): ?><div class="flash success"><?php echo e($notice); ?></div><?php endif; ?>
        <?php if ($requestFailed): ?><div class="flash error"><?php echo e($genericError); ?></div><?php endif; ?>
        <?php echo flash_render(); ?>

        <?php if ($lockSeconds > 0): ?>
            <div class="lock-timer" data-countdown="<?php echo (int)$lockSeconds; ?>" data-done-text="You can try again now.">
                Too many attempts. Try again in <span class="countdown-inline" data-countdown-value="<?php echo (int)$lockSeconds; ?>"><?php echo (int)$lockSeconds; ?></span> seconds.
            </div>
        <?php endif; ?>

        <form method="post" action="forgot.php">
            <?php echo csrf_field(); ?>
            <div class="hp-field" aria-hidden="true">
                <label for="website">Website</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>

            <?php echo required_label('username', 'Username or Gmail'); ?>
            <input type="text" id="username" name="username" maxlength="100" autocomplete="username"
                   placeholder="Username or email address" value="<?php echo e($values['username']); ?>" required>

            <p class="field-note">Choose two different security questions and answer both.</p>
            <div class="reg-question-grid">
                <div class="reg-question-block reg-field is-stack">
                    <div class="reg-question-field">
                        <?php echo required_label('question1', 'First security question'); ?>
                        <select id="question1" name="question1" required>
                            <?php echo $questionOptions(1); ?>
                        </select>
                    </div>
                    <div class="reg-question-field">
                        <?php echo required_label('answer1', 'First answer'); ?>
                        <input type="text" id="answer1" name="answer1" maxlength="50"
                               value="<?php echo e($values['answer1']); ?>" required>
                    </div>
                </div>
                <div class="reg-question-block reg-field is-stack">
                    <div class="reg-question-field">
                        <?php echo required_label('question2', 'Second security question'); ?>
                        <select id="question2" name="question2" required>
                            <?php echo $questionOptions(2); ?>
                        </select>
                    </div>
                    <div class="reg-question-field">
                        <?php echo required_label('answer2', 'Second answer'); ?>
                        <input type="text" id="answer2" name="answer2" maxlength="50"
                               value="<?php echo e($values['answer2']); ?>" required>
                    </div>
                </div>
            </div>

            <?php echo required_label('captcha', 'CAPTCHA'); ?>
            <div class="captcha-row">
                <input type="text" id="captcha" name="captcha" data-captcha-input maxlength="6"
                       autocomplete="off" placeholder="Enter the 6 characters" required>
                <img class="captcha-img" data-captcha-image src="captcha.php" alt="CAPTCHA code"
                     data-captcha-refresh title="Click for a new code">
                <button type="button" class="captcha-refresh" data-captcha-refresh>New code</button>
            </div>

            <button type="submit" class="btn"<?php echo $lockSeconds > 0 ? ' data-lock-disable' : ''; ?>>Send reset code</button>
        </form>

        <p class="switch"><a href="login.php">Back to log-in</a></p>
    </section>
</div>
<?php page_end(); ?>
