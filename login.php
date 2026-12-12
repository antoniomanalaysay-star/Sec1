<?php
/* Stage 2 login: CAPTCHA, tiered lockout and activity logging. */
require_once __DIR__ . '/config.php';

if (!empty($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

$error = '';
$typed = '';
$lockSeconds = 0;
$attemptInTier = 0;

if (is_post()) {
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        redirect('login.php');
    }
    csrf_check();

    $typed = trim((string)($_POST['identity'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? OR email = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$typed, strtolower($typed)]);
    $user = $stmt->fetch();

    if ($user) {
        $lockSeconds = user_lock_seconds($user);
    }

    if ($user && $lockSeconds > 0) {
        $error = 'This account is temporarily locked.';
        $attemptInTier = 3;
    } elseif (!captcha_verify((string)($_POST['captcha'] ?? ''))) {
        $error = 'The CAPTCHA code is incorrect.';
        log_event($pdo, 'CAPTCHA_FAILED', $typed !== '' ? $typed : null, null, 'login CAPTCHA incorrect');
        if ($user) {
            $attemptInTier = ((int)$user['failed_attempts'] % 3) + 1;
        }
    } elseif (!$user || !password_verify($password, $user['password_hash'])) {
        $seconds = record_login_failure($pdo, $user ?: null, $typed, 'password');
        $lockSeconds = $seconds;
        $error = 'Incorrect username/email or password.';
        if ($user) {
            $attempt = (int)$user['failed_attempts'] + 1;
            $attemptInTier = (($attempt - 1) % 3) + 1;
        }
    } else {
        complete_login($pdo, $user);
        flash('success', 'Welcome back, ' . $user['username'] . '!');
        redirect('dashboard.php');
    }
}

$showForgot = $attemptInTier > 0;
page_start('Sign in');
?>
<div class="auth-wrap">
    <div class="auth-art" aria-hidden="true">
        <div class="auth-star s-a"><?= orgbit_star('login-a') ?></div>
        <div class="auth-star s-b"><?= orgbit_star('login-b') ?></div>
        <div class="auth-star s-c"><?= orgbit_star('login-c') ?></div>
    </div>

    <section class="auth-card">
        <div class="auth-brand">
            <div class="brand-mark"><?= orgbit_star('login-brand') ?></div>
            <span><?= e(APP_NAME) ?></span>
        </div>
        <h1>Welcome back</h1>
        <p class="subtitle">Sign in to open your organizations.</p>

        <?php if ($error !== '' && $attemptInTier === 0): ?>
            <div class="flash error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($attemptInTier > 0): ?>
            <div class="attempt-box<?= $lockSeconds > 0 ? ' locked' : '' ?>">
                <div class="attempt-counter"><?= $attemptInTier ?>/3</div>
                <div>
                    <p class="attempt-title"><?= e($error !== '' ? $error : 'Incorrect username/email or password.') ?></p>
                    <?php if ($lockSeconds > 0): ?>
                        <p class="attempt-note">Temporarily locked. Try again in <span data-countdown-value="<?= (int)$lockSeconds ?>"><?= (int)$lockSeconds ?></span> seconds.</p>
                    <?php else: ?>
                        <p class="attempt-note"><?= 3 - $attemptInTier ?> attempt<?= (3 - $attemptInTier) === 1 ? '' : 's' ?> left before a short lockout.</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?= flash_render() ?>

        <form method="post" action="login.php">
            <?= csrf_field() ?>
            <div class="hp-field" aria-hidden="true">
                <label for="website">Website</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>

            <label for="identity">Username or email</label>
            <input type="text" id="identity" name="identity" maxlength="100" value="<?= e($typed) ?>" required autofocus>

            <label for="password">Password</label>
            <div class="password-wrap">
                <input type="password" id="password" name="password" maxlength="64" required>
                <button type="button" class="password-toggle" data-toggle-password data-password-target="password" aria-label="Show password">Show</button>
            </div>

            <label for="captcha">CAPTCHA</label>
            <div class="captcha-row">
                <input type="text" id="captcha" name="captcha" maxlength="6" autocomplete="off" placeholder="Enter the 6 characters" required>
                <img class="captcha-img" src="captcha.php" alt="CAPTCHA code" data-captcha-image data-captcha-refresh title="Click for a new code">
                <button type="button" class="captcha-refresh" data-captcha-refresh>New code</button>
            </div>

            <div class="forgot"><a href="forgot.php">Forgot password?</a></div>
            <button class="btn btn-block" type="submit">Sign in</button>
        </form>

        <div class="demo-box">
            <b>Demo accounts</b><br>
            Admin: admin@orgbit.test / Admin123!<br>
            Member: maria@orgbit.test / Member123!
        </div>
        <p class="switch">New here? <a href="register.php">Create an account</a></p>
    </section>
</div>
<?php page_end(); ?>
