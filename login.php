<?php
/* Step 1 of log-in: username or email, password and CAPTCHA. */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/mailer.php';

$error = '';
$lockSeconds = 0;
$typed = '';
$showForgot = (int)($_SESSION['login_fail_count'] ?? 0) >= setting_int($pdo, 'forgot_after_failures', 2);

if (is_post()) {
    if (trim((string)($_POST['website'] ?? '')) !== '') redirect('login.php');
    csrf_check();
    $typed = trim((string)($_POST['username'] ?? ''));
    $_SESSION['login_typed'] = $typed;

    if (is_ip_blocked($pdo)) {
        $lockSeconds = ip_block_seconds_left($pdo);
        $error = 'Invalid username or password.';
        $_SESSION['login_fail_count'] = (int)($_SESSION['login_fail_count'] ?? 0) + 1;

    } elseif (!captcha_verify((string)($_POST['captcha'] ?? ''))) {
        log_event($pdo, 'CAPTCHA_FAILED', $typed !== '' ? $typed : null, null, 'login CAPTCHA incorrect');
        record_login_failure($pdo, null, $typed, 'captcha');
        $_SESSION['login_fail_count'] = (int)($_SESSION['login_fail_count'] ?? 0) + 1;
        $error = 'Invalid username or password.';

    } else {
        $identity = mb_strtolower($typed);
        $s = $pdo->prepare('SELECT * FROM users WHERE LOWER(username) = ? OR email = ? ORDER BY id DESC LIMIT 1');
        $s->execute([$identity, $identity]);
        $user = $s->fetch(PDO::FETCH_ASSOC);

        if ($user && !empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
            $lockSeconds = max(1, (int)strtotime($user['locked_until']) - time());
            $error = 'Invalid username or password.';
            $showForgot = true;

        } elseif (!$user || !password_verify((string)($_POST['password'] ?? ''), $user['password_hash'])) {
            [$lockSeconds] = record_login_failure($pdo, $user ?: null, $typed, 'password');
            $_SESSION['login_fail_count'] = (int)($_SESSION['login_fail_count'] ?? 0) + 1;
            $showForgot = true;
            $error = 'Invalid username or password.';

        } elseif (empty($user['is_active'])) {
            record_login_failure($pdo, $user, $typed, 'inactive account');
            $_SESSION['login_fail_count'] = (int)($_SESSION['login_fail_count'] ?? 0) + 1;
            $showForgot = true;
            $error = 'Invalid username or password.';

        } else {
            reset_login_failures($pdo, (int)$user['id']);
            unset($_SESSION['login_fail_count'], $_SESSION['login_typed']);
            begin_otp_session((int)$user['id'], $user['email'], 'login');
            $code = issue_otp($pdo, (int)$user['id'], 'login', (string)$_SESSION['pending_otp']['token']);
            send_otp_email($pdo, $user['email'], $code, 'login', (int)$user['id']);
            redirect('otp.php');
        }
    }
}

/* A fresh page load still shows a server-enforced countdown if this IP is blocked. */
if ($lockSeconds === 0 && is_ip_blocked($pdo)) $lockSeconds = ip_block_seconds_left($pdo);

/* Failed-attempt progress: 1/3, 2/3, 3/3, then restarts for the next tier. */
$attemptCount = (int)($_SESSION['login_fail_count'] ?? 0);
$attemptInTier = 0;
$attemptsLeft = 3;
if ($attemptCount > 0) {
    $attemptInTier = ((($attemptCount - 1) % 3) + 1);
    $attemptsLeft = 3 - $attemptInTier;
}

page_start('Log in', 'login');
?>
<div class="auth-shell login-shell">
    <?php echo auth_art_side('login'); ?>

    <section class="form-side login-side">
        <?php echo auth_brand('login'); ?>
        <h1>Welcome</h1>
        <p class="subtitle">Log in to continue.</p>

        <?php if ($error !== '' && $attemptInTier <= 0): ?>
            <div class="flash error"><?php echo e($error); ?></div>
        <?php endif; ?>
        <?php if ($attemptInTier > 0): ?>
            <div class="attempt-box<?php echo $lockSeconds > 0 ? ' is-locked' : ''; ?>" data-attempt-badge>
                <div class="attempt-counter"><?php echo $attemptInTier; ?>/3</div>
                <div class="attempt-info">
                    <p class="attempt-reason"><?php echo e($error !== '' ? $error : 'Invalid username or password.'); ?></p>
                    <?php if ($lockSeconds > 0): ?>
                        <p class="attempt-note">You have been temporarily locked out of the system. Please wait before trying again.</p>
                    <?php else: ?>
                        <p class="attempt-note"><?php echo $attemptsLeft; ?> attempt<?php echo $attemptsLeft === 1 ? '' : 's'; ?> left before you will be locked out of the system.</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        <?php echo flash_render(); ?>

        <?php if ($lockSeconds > 0): ?>
            <div class="lock-timer" data-countdown="<?php echo (int)$lockSeconds; ?>" data-done-text="You can try again now.">
                Try again in <span class="countdown-inline" data-countdown-value="<?php echo (int)$lockSeconds; ?>"><?php echo (int)$lockSeconds; ?></span> seconds.
            </div>
        <?php endif; ?>

        <form method="post" action="login.php">
            <?php echo csrf_field(); ?>
            <div class="hp-field" aria-hidden="true">
                <label for="website">Website</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>

            <?php echo required_label('username', 'Username or Gmail'); ?>
            <input type="text" id="username" name="username" maxlength="100" autocomplete="username"
                   placeholder="Username or email address" value="<?php echo e($typed); ?>" required>
            <?php echo field_error([], 'username'); ?>

            <?php echo required_label('password', 'Password'); ?>
            <div class="password-wrap">
                <input type="password" id="password" name="password" maxlength="64" autocomplete="current-password" required>
                <?php echo password_toggle_button('password'); ?>
            </div>
            <?php echo field_error([], 'password'); ?>

            <?php echo required_label('captcha', 'CAPTCHA'); ?>
            <div class="captcha-row">
                <input type="text" id="captcha" name="captcha" data-captcha-input maxlength="6"
                       autocomplete="off" placeholder="Enter the 6 characters" required>
                <img class="captcha-img" data-captcha-image src="captcha.php" alt="CAPTCHA code"
                     data-captcha-refresh title="Click for a new code">
                <button type="button" class="captcha-refresh" data-captcha-refresh>New code</button>
            </div>
            <?php echo field_error([], 'captcha'); ?>

            <div class="forgot<?php echo $showForgot ? ' is-alert' : ''; ?>">
                <a href="forgot.php">Forgot Password?</a>
            </div>
            <button type="submit" class="btn" data-lock-disable>Login</button>
        </form>

        <p class="switch">Need an account? <a href="register.php">Sign up</a></p>
    </section>
</div>
<?php page_end(); ?>
