<?php
require __DIR__ . '/inc.php';
$me  = require_login($pdo);
$uid = (int)$me['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $len = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
        if ($len < 3 || $len > 120) {
            flash('error', 'Class name must be 3 to 120 characters.');
        } elseif (strlen($desc) > 500) {
            flash('error', 'Description is too long (500 characters max).');
        } else {
            try {
                $pdo->beginTransaction();
                $code = make_code($pdo);
                $pdo->prepare("INSERT INTO organizations (name, description, code, owner_id, created_at) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$name, $desc, $code, $uid, date('Y-m-d H:i:s')]);
                $orgId = (int)$pdo->lastInsertId();
                $pdo->prepare("INSERT INTO organization_members (org_id, user_id, role, can_announce, can_events, can_members, joined_at)
                               VALUES (?, ?, 'owner', 1, 1, 1, ?)")
                    ->execute([$orgId, $uid, date('Y-m-d H:i:s')]);
                log_activity($pdo, $orgId, $uid, 'created the class "' . $name . '"');
                $pdo->commit();
                flash('success', 'Class created. Share the join code with your members.');
                redirect('Organization.php?id=' . $orgId);
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash('error', 'Could not create the class. Did you run setup.sql?');
            }
        }
    }

    if ($action === 'join') {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $_POST['code'] ?? ''));
        $s = $pdo->prepare("SELECT id, name FROM organizations WHERE code = ?");
        $s->execute([$code]);
        $org = $s->fetch(PDO::FETCH_ASSOC);
        if ($code === '' || !$org) {
            flash('error', 'No class found with that code.');
        } elseif (get_member($pdo, (int)$org['id'], $uid)) {
            flash('info', 'You are already in ' . $org['name'] . '.');
            redirect('Organization.php?id=' . (int)$org['id']);
        } else {
            $pdo->prepare("INSERT INTO organization_members (org_id, user_id, role, joined_at) VALUES (?, ?, 'member', ?)")
                ->execute([(int)$org['id'], $uid, date('Y-m-d H:i:s')]);
            log_activity($pdo, (int)$org['id'], $uid, 'joined the class');
            flash('success', 'You joined ' . $org['name'] . '.');
            redirect('Organization.php?id=' . (int)$org['id']);
        }
    }
    redirect('Organizations.php');
}

$orgs = my_orgs($pdo, $uid);
layout_start($me, 'Organizations', 'orgs', 'Your classes, plus a place to create or join one.');
?>

<div class="bottom-grid mb30">
    <section class="panel" id="create">
        <div class="section-header"><h2>Create a class</h2></div>
        <form method="post" action="Organizations.php">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create">
            <label for="name">Class or organization name</label>
            <input type="text" id="name" name="name" maxlength="120" placeholder="e.g. IT Society" required>
            <label for="description">Description (optional)</label>
            <textarea id="description" name="description" maxlength="500" placeholder="What is this class about?"></textarea>
            <p class="muted small mt12">You become the owner. A join code is generated for you to share.</p>
            <button class="btn mt16" type="submit">Create class</button>
        </form>
    </section>

    <section class="panel" id="join">
        <div class="section-header"><h2>Join with a code</h2></div>
        <form method="post" action="Organizations.php">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="join">
            <label for="code">Join code</label>
            <input type="text" id="code" name="code" maxlength="8" placeholder="e.g. K7M2QX" autocomplete="off" class="letter-space" required>
            <p class="muted small mt12">Ask the owner of the class for the 6-character code.</p>
            <button class="btn mt16" type="submit">Join class</button>
        </form>
    </section>
</div>

<section class="section">
    <div class="section-header"><h2>My classes</h2></div>
    <?php if (!$orgs): ?>
        <div class="panel"><p class="empty">Nothing here yet. Create a class or join one above.</p></div>
    <?php else: ?>
        <div class="organizations"><?php foreach ($orgs as $o) echo org_card($o); ?></div>
    <?php endif; ?>
</section>

<?php layout_end(); ?>