<?php
/* Stage 2 profile: username, password and organization summary. */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$userId = (int)$me['id'];

if (is_post()) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'username') {
        $username = trim((string)($_POST['username'] ?? ''));
        if (!valid_username($username)) {
            flash('error', 'Username must be 6-20 letters, with no numbers or spaces.');
        } elseif (strcasecmp($username, $me['username']) !== 0) {
            $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?');
            $check->execute([$username, $userId]);
            if ((int)$check->fetchColumn() > 0) {
                flash('error', 'That username is already taken.');
            } else {
                $pdo->prepare('UPDATE users SET username = ?, updated_at = NOW() WHERE id = ?')->execute([$username, $userId]);
                $_SESSION['username'] = $username;
                flash('success', 'Username updated.');
            }
        }
    }

    if ($action === 'password') {
        $current = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        $confirm = (string)($_POST['confirm'] ?? '');

        if (!password_verify($current, $me['password_hash'])) {
            flash('error', 'Your current password is incorrect.');
        } elseif ($new !== $confirm || $confirm === '') {
            flash('error', 'The new passwords do not match.');
        } elseif (!valid_password($new)) {
            flash('error', 'Use 9-64 characters with uppercase, lowercase, a number and a symbol.');
        } elseif (password_verify($new, $me['password_hash'])) {
            flash('error', 'Choose a password different from your current one.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
            log_event($pdo, 'PASSWORD_CHANGED', $me['username'], $userId, 'changed from profile');
            flash('success', 'Password changed.');
        }
    }
    redirect('profile.php');
}

$me = require_login($pdo);
$orgs = my_orgs($pdo, $userId);
$owned = count(array_filter($orgs, function ($org) {
    return $org['role'] === 'owner';
}));

layout_start($me, 'Profile', 'profile', 'Your account and the organizations you belong to.');
?>
<section class="panel">
    <div class="profile-top">
        <div class="avatar xl"><?= e(initial($me['username'])) ?></div>
        <div>
            <h2><?= e($me['username']) ?></h2>
            <p class="muted"><?= e($me['email']) ?></p>
        </div>
    </div>
    <dl class="kv">
        <dt>Email</dt><dd><?= e($me['email']) ?></dd>
        <dt>Member since</dt><dd><?= e(date('F j, Y', strtotime($me['created_at']))) ?></dd>
        <dt>Organizations joined</dt><dd><?= count($orgs) ?></dd>
        <dt>Organizations owned</dt><dd><?= $owned ?></dd>
    </dl>
</section>

<div class="bottom-grid mt18">
    <section class="panel mt0">
        <div class="section-header"><h2>Change username</h2></div>
        <form method="post" action="profile.php">
            <?= csrf_field() ?><input type="hidden" name="action" value="username">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" maxlength="20" value="<?= e($me['username']) ?>" required>
            <p class="field-note">6-20 letters only, no numbers.</p>
            <button class="btn mt16" type="submit">Save username</button>
        </form>
    </section>

    <section class="panel mt0">
        <div class="section-header"><h2>Change password</h2></div>
        <form method="post" action="profile.php">
            <?= csrf_field() ?><input type="hidden" name="action" value="password">
            <label for="current">Current password</label>
            <input type="password" id="current" name="current" required>
            <label for="new">New password</label>
            <div class="password-wrap">
                <input type="password" id="new" name="new" maxlength="64" data-password-meter required>
                <button type="button" class="password-toggle" data-toggle-password data-password-target="new" aria-label="Show password">Show</button>
            </div>
            <div class="meter"><div class="meter-bar" data-meter-bar></div></div>
            <p class="field-note" data-meter-text>9-64 chars, mixed case, number and symbol.</p>
            <label for="confirm">Confirm new password</label>
            <input type="password" id="confirm" name="confirm" maxlength="64" data-confirm-target="new" required>
            <p class="field-note" data-confirm-note></p>
            <button class="btn mt16" type="submit">Change password</button>
        </form>
    </section>
</div>

<section class="section mt30">
    <div class="section-header"><h2>My organizations</h2></div>
    <?php if (!$orgs): ?>
        <div class="panel"><p class="empty">You have not joined any organization yet.</p></div>
    <?php else: ?>
        <div class="organizations"><?php foreach ($orgs as $org) echo org_card($org); ?></div>
    <?php endif; ?>
</section>
<?php layout_end(); ?>
