<?php
/* Stage 2 organizations: create, join and list. */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$userId = (int)$me['id'];

if (is_post()) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $name = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $nameLength = mb_strlen($name);

        if ($nameLength < 3 || $nameLength > 120) {
            flash('error', 'Organization name must be 3 to 120 characters.');
        } elseif (strlen($description) > 500) {
            flash('error', 'Description is too long (500 characters max).');
        } else {
            try {
                $pdo->beginTransaction();
                $code = make_code($pdo);
                $pdo->prepare('INSERT INTO organizations (name, description, code, owner_id, created_at) VALUES (?, ?, ?, ?, NOW())')
                    ->execute([$name, $description, $code, $userId]);
                $orgId = (int)$pdo->lastInsertId();
                $pdo->prepare("INSERT INTO organization_members (org_id, user_id, role, can_announce, can_events, can_members, joined_at)
                               VALUES (?, ?, 'owner', 1, 1, 1, NOW())")
                    ->execute([$orgId, $userId]);
                log_activity($pdo, $orgId, $userId, 'created the organization "' . $name . '"');
                $pdo->commit();
                flash('success', 'Organization created. Share the join code with your members.');
                redirect('organization.php?id=' . $orgId);
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash('error', 'Could not create the organization. Did you import database.sql?');
            }
        }
    }

    if ($action === 'join') {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['code'] ?? '')));
        $stmt = $pdo->prepare('SELECT id, name FROM organizations WHERE code = ?');
        $stmt->execute([$code]);
        $org = $stmt->fetch();

        if (!$org) {
            flash('error', 'No organization found with that code.');
        } elseif (get_member($pdo, (int)$org['id'], $userId)) {
            flash('info', 'You are already in ' . $org['name'] . '.');
            redirect('organization.php?id=' . (int)$org['id']);
        } else {
            $pdo->prepare("INSERT INTO organization_members (org_id, user_id, role, joined_at) VALUES (?, ?, 'member', NOW())")
                ->execute([(int)$org['id'], $userId]);
            log_activity($pdo, (int)$org['id'], $userId, 'joined the organization');
            flash('success', 'You joined ' . $org['name'] . '.');
            redirect('organization.php?id=' . (int)$org['id']);
        }
    }
    redirect('organizations.php');
}

$orgs = my_orgs($pdo, $userId);
layout_start($me, 'Organizations', 'organizations', 'Create or join an organization, then manage its posts and events.');
?>
<div class="bottom-grid mb30">
    <section class="panel" id="create">
        <div class="section-header"><h2>Create an organization</h2></div>
        <form method="post" action="organizations.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <label for="name">Organization name</label>
            <input type="text" id="name" name="name" maxlength="120" placeholder="e.g. IT Society" required>
            <label for="description">Description (optional)</label>
            <textarea id="description" name="description" maxlength="500" placeholder="What is this organization about?"></textarea>
            <p class="muted small mt12">You become the owner and a join code is generated for you.</p>
            <button class="btn mt16" type="submit">Create organization</button>
        </form>
    </section>

    <section class="panel" id="join">
        <div class="section-header"><h2>Join with a code</h2></div>
        <form method="post" action="organizations.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="join">
            <label for="code">Join code</label>
            <input type="text" id="code" name="code" maxlength="8" placeholder="e.g. K7M2QX" autocomplete="off" required>
            <p class="muted small mt12">Ask the owner for the six-character code.</p>
            <button class="btn mt16" type="submit">Join organization</button>
        </form>
    </section>
</div>

<section class="section">
    <div class="section-header"><h2>My organizations</h2></div>
    <?php if (!$orgs): ?>
        <div class="panel"><p class="empty">Nothing here yet. Create or join an organization above.</p></div>
    <?php else: ?>
        <div class="organizations"><?php foreach ($orgs as $org) echo org_card($org); ?></div>
    <?php endif; ?>
</section>
<?php layout_end(); ?>
