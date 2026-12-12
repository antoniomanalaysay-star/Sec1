<?php
/* Prototype login: username or email + password. No lockout or CAPTCHA yet. */
require_once __DIR__ . '/config.php';

if (!empty($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

$error = '';
$typed = '';

if (is_post()) {
    csrf_check();
    $typed = trim((string)($_POST['identity'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1');
    $stmt->execute([$typed, strtolower($typed)]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        $error = 'Incorrect username/email or password.';
    } else {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        flash('success', 'Welcome back, ' . $user['username'] . '!');
        redirect('dashboard.php');
    }
}

page_start('Sign in');
?>
<div class="auth-card">
    <a class="brand" href="index.php"><span class="brand-mark">C</span><?= e(APP_NAME) ?></a>
    <h1>Welcome back</h1>
    <p class="muted">Sign in to open your organizations.</p>
    <?= flash_render() ?>
    <?php if ($error !== ''): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>

    <form method="post" action="login.php">
        <?= csrf_field() ?>
        <label for="identity">Username or email</label>
        <input type="text" id="identity" name="identity" maxlength="100" value="<?= e($typed) ?>" required autofocus>

        <label for="password">Password</label>
        <input type="password" id="password" name="password" required>

        <button class="btn btn-block" type="submit">Sign in</button>
    </form>

    <div class="demo-box">
        <b>Demo accounts</b><br>
        Admin: admin@campusconnect.test / Campus123!<br>
        Member: maria@campusconnect.test / Campus123!
    </div>
    <p class="switch">New here? <a href="register.php">Create an account</a></p>
</div>
<?php page_end(); ?>
