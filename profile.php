<?php
require_once __DIR__ . '/inc.php';
require_once __DIR__ . '/mailer.php';

$me  = require_login($pdo);
$uid = (int)$me['id'];

if (is_post()) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'username') {
        $name = trim((string)($_POST['username'] ?? ''));
        if (!valid_username($name)) {
            flash('error', 'Username must be 6-20 letters only. Numbers are not allowed.');
        } elseif (!username_available($pdo, $name, $uid)) {
            flash('error', 'That username is already taken.');
        } else {
            $pdo->prepare('UPDATE users SET username = ?, updated_at = NOW() WHERE id = ?')->execute([$name, $uid]);
            $_SESSION['username'] = $name;
            flash('success', 'Username updated.');
        }
    }

    if ($action === 'password') {
        $current = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        $confirm = (string)($_POST['confirm'] ?? '');

        if (!password_verify($current, $me['password_hash'])) {
            flash('error', 'Your current password is incorrect.');
        } elseif ($new !== $confirm || $confirm === '') {
            flash('error', 'Mismatch Password');
        } elseif (!valid_password($new)) {
            flash('error', 'Password must be 9-64 characters and include uppercase, lowercase, a number and a symbol.');
        } else {
            $history = $pdo->prepare('SELECT password_hash FROM password_history WHERE user_id = ? ORDER BY id DESC LIMIT 3');
            $history->execute([$uid]);
            $hashes = array_merge([$me['password_hash']], array_column($history->fetchAll(PDO::FETCH_ASSOC), 'password_hash'));
            $reused = false;
            foreach ($hashes as $old) { if (password_verify($new, $old)) { $reused = true; break; } }
            if ($reused) {
                flash('error', 'You cannot reuse any of your last 3 passwords.');
            } else {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?')->execute([$hash, $uid]);
                $pdo->prepare('INSERT INTO password_history (user_id, password_hash) VALUES (?, ?)')->execute([$uid, $hash]);
                log_event($pdo, 'PASSWORD_CHANGED', $me['username'], $uid, 'changed from profile');
                send_password_changed_email($pdo, $me);
                flash('success', 'Successfully Change Password');
            }
        }
    }
    redirect('profile.php');
}

$me = require_login($pdo);
$orgs  = my_orgs($pdo, $uid);
$owned = count(array_filter($orgs, function ($o) { return $o['role'] === 'owner'; }));
$since = !empty($me['created_at']) ? date('F j, Y', strtotime($me['created_at'])) : 'Not recorded';

layout_start($me, 'Profile', 'profile', 'Your account and the classes you belong to.');
?>

<section class="panel">
    <div class="profile-top">
        <div class="avatar xl"><?php echo e(initial($me['username'])); ?></div>
        <div>
            <h2><?php echo e($me['username']); ?></h2>
            <p class="muted"><?php echo e($me['email']); ?></p>
        </div>
    </div>
    <dl class="kv">
        <dt>Email</dt><dd><?php echo e($me['email']); ?></dd>
        <dt>Member since</dt><dd><?php echo e($since); ?></dd>
        <dt>Classes joined</dt><dd><?php echo count($orgs); ?></dd>
        <dt>Classes you own</dt><dd><?php echo $owned; ?></dd>
    </dl>
</section>

<div class="bottom-grid mt18">
    <section class="panel mt0">
        <div class="section-header"><h2>Change username</h2></div>
        <form method="post" action="profile.php">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="username">
            <?php echo required_label('username', 'Username'); ?>
            <input type="text" id="username" name="username" maxlength="20" pattern="[A-Za-z]{6,20}"
                   title="6-20 letters only, no numbers" value="<?php echo e($me['username']); ?>" data-username-check required>
            <p class="field-note" data-username-status></p>
            <button class="btn mt16" type="submit">Save username</button>
        </form>
    </section>

    <section class="panel mt0">
        <div class="section-header"><h2>Change password</h2></div>
        <form method="post" action="profile.php">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="password">
            <?php echo required_label('current', 'Current password'); ?>
            <input type="password" id="current" name="current" required>
            <?php echo required_label('new', 'New password'); ?>
            <input type="password" id="new" name="new" maxlength="64" data-password-meter required>
            <div class="meter"><div class="meter-bar" data-meter-bar></div></div>
            <p class="meter-text">Strength: <span data-meter-text>Weak</span></p>
            <?php echo required_label('confirm', 'Confirm new password'); ?>
            <input type="password" id="confirm" name="confirm" maxlength="64" data-confirm-password required>
            <p class="field-note" data-confirm-note></p>
            <button class="btn mt16" type="submit">Change password</button>
        </form>
    </section>
</div>

<section class="section mt30">
    <div class="section-header"><h2>My classes</h2></div>
    <?php if (!$orgs): ?>
        <div class="panel"><p class="empty">You have not joined any class yet.</p></div>
    <?php else: ?>
        <div class="organizations"><?php foreach ($orgs as $o) echo org_card($o); ?></div>
    <?php endif; ?>
</section>

<?php layout_end(); ?>
