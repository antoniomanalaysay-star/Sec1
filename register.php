<?php
/* Prototype registration: minimal fields, account is active immediately. */
require_once __DIR__ . '/config.php';

if (!empty($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

$values = ['username' => '', 'email' => ''];
$errors = [];

if (is_post()) {
    csrf_check();
    $values['username'] = trim((string)($_POST['username'] ?? ''));
    $values['email'] = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if (!valid_username($values['username'])) {
        $errors['username'] = 'Username must be 6-20 letters, no numbers or spaces.';
    } else {
        $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
        $check->execute([$values['username']]);
        if ((int)$check->fetchColumn() > 0) {
            $errors['username'] = 'That username is already taken.';
        }
    }

    if (!valid_email($values['email'])) {
        $errors['email'] = 'Enter a valid email address.';
    } else {
        $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $check->execute([$values['email']]);
        if ((int)$check->fetchColumn() > 0) {
            $errors['email'] = 'That email is already registered.';
        }
    }

    if (strlen($password) < 8) {
        $errors['password'] = 'Use at least 8 characters for the prototype.';
    }
    if ($password !== $confirm || $confirm === '') {
        $errors['confirm_password'] = 'The two passwords do not match.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare('INSERT INTO users (username, email, password_hash, created_at) VALUES (?, ?, ?, NOW())');
        $stmt->execute([$values['username'], $values['email'], password_hash($password, PASSWORD_DEFAULT)]);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$pdo->lastInsertId();
        flash('success', 'Welcome to CampusConnect! Your account is ready.');
        redirect('dashboard.php');
    }
}

page_start('Create account');
?>
<div class="auth-card">
    <a class="brand" href="index.php"><span class="brand-mark">C</span><?= e(APP_NAME) ?></a>
    <h1>Create account</h1>
    <p class="muted">This is the prototype sign-up: just the basics.</p>
    <?= flash_render() ?>

    <form method="post" action="register.php" novalidate>
        <?= csrf_field() ?>
        <label for="username">Username</label>
        <input type="text" id="username" name="username" maxlength="20" value="<?= e($values['username']) ?>" placeholder="6-20 letters" required>
        <?php if (!empty($errors['username'])): ?><p class="field-error"><?= e($errors['username']) ?></p><?php endif; ?>

        <label for="email">Email address</label>
        <input type="email" id="email" name="email" maxlength="100" value="<?= e($values['email']) ?>" placeholder="you@school.edu" required>
        <?php if (!empty($errors['email'])): ?><p class="field-error"><?= e($errors['email']) ?></p><?php endif; ?>

        <label for="password">Password</label>
        <input type="password" id="password" name="password" minlength="8" required>
        <?php if (!empty($errors['password'])): ?><p class="field-error"><?= e($errors['password']) ?></p><?php endif; ?>

        <label for="confirm_password">Confirm password</label>
        <input type="password" id="confirm_password" name="confirm_password" minlength="8" required>
        <?php if (!empty($errors['confirm_password'])): ?><p class="field-error"><?= e($errors['confirm_password']) ?></p><?php endif; ?>

        <button class="btn btn-block" type="submit">Create account</button>
    </form>
    <p class="switch">Already have an account? <a href="login.php">Sign in</a></p>
</div>
<?php page_end(); ?>
