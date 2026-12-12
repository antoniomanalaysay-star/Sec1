<?php
/* Prototype profile: account details and password change. */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$uid = (int)$me['id'];

if (is_post()) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'password') {
        $current = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        $confirm = (string)($_POST['confirm'] ?? '');

        if (!password_verify($current, $me['password_hash'])) {
            flash('error', 'Your current password is incorrect.');
        } elseif ($new !== $confirm) {
            flash('error', 'The new passwords do not match.');
        } elseif (strlen($new) < 8) {
            flash('error', 'The new password must be at least 8 characters.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            flash('success', 'Password changed.');
        }
    }
    redirect('profile.php');
}

$orgCount = $pdo->prepare('SELECT COUNT(*) FROM organization_members WHERE user_id = ?');
$orgCount->execute([$uid]);

page_start('Profile', '', $me);
?>
<div class="page-head"><div><h1>Profile</h1><p>Your account details.</p></div></div>

<div class="two-col">
    <section class="panel">
        <span class="avatar xl"><?= e(initial($me['username'])) ?></span>
        <h2><?= e($me['username']) ?></h2>
        <p class="muted"><?= e($me['email']) ?></p>
        <dl class="details">
            <dt>Member since</dt><dd><?= e(date('F j, Y', strtotime($me['created_at']))) ?></dd>
            <dt>Organizations</dt><dd><?= (int)$orgCount->fetchColumn() ?></dd>
        </dl>
    </section>

    <section class="panel">
        <h2>Change password</h2>
        <form method="post" action="profile.php">
            <?= csrf_field() ?><input type="hidden" name="action" value="password">
            <label for="current">Current password</label>
            <input type="password" id="current" name="current" required>
            <label for="new">New password</label>
            <input type="password" id="new" name="new" minlength="8" required>
            <div class="meter"><div class="meter-bar" data-meter-bar></div></div>
            <p class="muted small" data-meter-text>Strength: not checked yet</p>
            <label for="confirm">Confirm new password</label>
            <input type="password" id="confirm" name="confirm" minlength="8" required>
            <button class="btn" type="submit">Change password</button>
        </form>
    </section>
</div>
<?php page_end(); ?>
