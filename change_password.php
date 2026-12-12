<?php
/* Reset destination: only reachable after a correct reset OTP. */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/mailer.php';

if (empty($_SESSION['reset_user_id']) || empty($_SESSION['reset_token'])) redirect(LOGIN_PAGE);
$uid = (int)$_SESSION['reset_user_id'];
$token = (string)$_SESSION['reset_token'];

$check = $pdo->prepare(
    'SELECT 1 FROM otp_codes
     WHERE session_token = ? AND purpose = ? AND used_at IS NOT NULL
     ORDER BY id DESC LIMIT 1'
);
$check->execute([$token, 'reset']);
if (!$check->fetchColumn()) {
    unset($_SESSION['reset_user_id'], $_SESSION['reset_token']);
    redirect(LOGIN_PAGE);
}

$s = $pdo->prepare('SELECT * FROM users WHERE id = ?');
$s->execute([$uid]);
$user = $s->fetch(PDO::FETCH_ASSOC);
if (!$user) {
    unset($_SESSION['reset_user_id'], $_SESSION['reset_token']);
    redirect(LOGIN_PAGE);
}

$error = '';
if (is_post()) {
    if (trim((string)($_POST['website'] ?? '')) !== '') redirect('change_password.php');
    csrf_check();

    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if ($password !== $confirm || $confirm === '') {
        $error = 'Mismatch Password';
    } elseif (!valid_password($password)) {
        $error = 'Password must be 9-64 characters and include uppercase, lowercase, a number and a symbol.';
    } else {
        $history = $pdo->prepare(
            'SELECT password_hash FROM password_history WHERE user_id = ? ORDER BY id DESC LIMIT 3'
        );
        $history->execute([$uid]);
        $hashes = array_merge([$user['password_hash']], array_column($history->fetchAll(PDO::FETCH_ASSOC), 'password_hash'));
        $reused = false;
        foreach ($hashes as $old) { if (password_verify($password, $old)) { $reused = true; break; } }
        if ($reused) {
            $error = 'You cannot reuse any of your last 3 passwords.';
        } else {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = NOW(), failed_attempts = 0, locked_until = NULL, alerted_tier = 0 WHERE id = ?')
                ->execute([$newHash, $uid]);
            $pdo->prepare('INSERT INTO password_history (user_id, password_hash) VALUES (?, ?)')
                ->execute([$uid, $newHash]);
            log_event($pdo, 'PASSWORD_CHANGED', $user['username'], $uid, 'password reset completed');
            send_password_changed_email($pdo, $user);

            unset($_SESSION['reset_user_id'], $_SESSION['reset_token'], $_SESSION['otp_token']);
            flash('success', 'Successfully Change Password');
            redirect(LOGIN_PAGE);
        }
    }
}

page_start('Change Password', 'visitor');
?>
<div class="auth-shell password-shell">
    <?php echo auth_art_side('password'); ?>

    <section class="form-side password-side">
        <?php echo auth_brand('password'); ?>
        <h1>Change Password</h1>
        <p class="subtitle">Your reset code was verified. Choose a new password below.</p>

        <?php if ($error !== ''): ?>
            <div class="flash error"><?php echo e($error); ?></div>
        <?php endif; ?>
        <?php echo flash_render(); ?>

        <form method="post" action="change_password.php">
            <?php echo csrf_field(); ?>
            <div class="hp-field" aria-hidden="true">
                <label for="website">Website</label>
                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
            </div>

            <?php echo required_label('password', 'New Password'); ?>
            <div class="password-wrap">
                <input type="password" id="password" name="password" maxlength="64" autocomplete="new-password"
                       data-password-meter required>
                <?php echo password_toggle_button('password'); ?>
            </div>
            <div class="meter"><div class="meter-bar" data-meter-bar></div></div>
            <p class="meter-text">Strength: <span data-meter-text>Weak</span></p>
            <?php echo field_error(['password' => $error === 'Mismatch Password' ? '' : $error], 'password'); ?>

            <?php echo required_label('confirm_password', 'Re-enter Password'); ?>
            <div class="password-wrap">
                <input type="password" id="confirm_password" name="confirm_password" maxlength="64"
                       autocomplete="new-password" data-confirm-password required>
                <?php echo password_toggle_button('confirm_password'); ?>
            </div>
            <p class="field-note" data-confirm-note></p>
            <?php echo field_error(['confirm_password' => $error === 'Mismatch Password' ? $error : ''], 'confirm_password'); ?>

            <button type="submit" class="btn">Change password</button>
        </form>
        <p class="switch"><a href="login.php">Back to log-in</a></p>
    </section>
</div>
<?php page_end(); ?>
