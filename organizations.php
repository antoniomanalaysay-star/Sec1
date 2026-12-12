<?php
/* Prototype organizations page: create and join. */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$uid = (int)$me['id'];

if (is_post()) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $name = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));

        if (strlen($name) < 3 || strlen($name) > 120) {
            flash('error', 'Organization name must be 3 to 120 characters.');
        } elseif (strlen($description) > 500) {
            flash('error', 'Description must be 500 characters or fewer.');
        } else {
            try {
                $pdo->beginTransaction();
                $code = make_code($pdo);
                $insert = $pdo->prepare('INSERT INTO organizations (name, description, code, owner_id, created_at) VALUES (?, ?, ?, ?, NOW())');
                $insert->execute([$name, $description, $code, $uid]);
                $orgId = (int)$pdo->lastInsertId();
                $pdo->prepare("INSERT INTO organization_members (org_id, user_id, role, joined_at) VALUES (?, ?, 'owner', NOW())")
                    ->execute([$orgId, $uid]);
                log_activity($pdo, $orgId, $uid, 'created the organization "' . $name . '"');
                $pdo->commit();
                flash('success', 'Organization created. Share the join code with your members.');
                redirect('organization.php?id=' . $orgId);
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash('error', 'The organization could not be created.');
            }
        }
    }

    if ($action === 'join') {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['code'] ?? '')));
        $stmt = $pdo->prepare('SELECT id, name FROM organizations WHERE code = ?');
        $stmt->execute([$code]);
        $org = $stmt->fetch();

        if (!$org) {
            flash('error', 'No organization was found with that code.');
        } elseif (get_member($pdo, (int)$org['id'], $uid)) {
            flash('info', 'You are already a member of ' . $org['name'] . '.');
            redirect('organization.php?id=' . (int)$org['id']);
        } else {
            $pdo->prepare("INSERT INTO organization_members (org_id, user_id, role, joined_at) VALUES (?, ?, 'member', NOW())")
                ->execute([(int)$org['id'], $uid]);
            log_activity($pdo, (int)$org['id'], $uid, 'joined the organization');
            flash('success', 'You joined ' . $org['name'] . '.');
            redirect('organization.php?id=' . (int)$org['id']);
        }
    }
    redirect('organizations.php');
}

$stmt = $pdo->prepare(
    'SELECT o.*, m.role,
        (SELECT COUNT(*) FROM organization_members x WHERE x.org_id = o.id) AS member_count
     FROM organization_members m
     JOIN organizations o ON o.id = m.org_id
     WHERE m.user_id = ?
     ORDER BY o.created_at DESC'
);
$stmt->execute([$uid]);
$orgs = $stmt->fetchAll();

page_start('Organizations', 'organizations', $me);
?>
<div class="page-head">
    <div><h1>Organizations</h1><p>Create your own organization or join one with a code.</p></div>
</div>

<div class="two-col">
    <section class="panel" id="create">
        <h2>Create an organization</h2>
        <form method="post" action="organizations.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" maxlength="120" placeholder="e.g. IT Society" required>
            <label for="description">Description (optional)</label>
            <textarea id="description" name="description" maxlength="500" placeholder="What does this organization do?"></textarea>
            <button class="btn" type="submit">Create organization</button>
        </form>
    </section>

    <section class="panel" id="join">
        <h2>Join with a code</h2>
        <form method="post" action="organizations.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="join">
            <label for="code">Six-character join code</label>
            <input type="text" id="code" name="code" maxlength="6" placeholder="e.g. IT2026" autocomplete="off" required>
            <button class="btn" type="submit">Join organization</button>
        </form>
    </section>
</div>

<section class="panel">
    <div class="panel-head"><h2>My organizations</h2><span class="muted"><?= count($orgs) ?> total</span></div>
    <?php if (!$orgs): ?>
        <p class="empty">Nothing here yet. Create or join an organization above.</p>
    <?php else: ?>
        <div class="org-grid">
            <?php foreach ($orgs as $org): ?>
                <a class="org-card" href="organization.php?id=<?= (int)$org['id'] ?>">
                    <span class="org-avatar lg"><?= e(org_initials($org['name'])) ?></span>
                    <h3><?= e($org['name']) ?></h3>
                    <p><?= e($org['description'] !== '' ? $org['description'] : 'No description yet.') ?></p>
                    <div class="org-meta"><span class="chip"><?= e(ucfirst($org['role'])) ?></span><span><?= (int)$org['member_count'] ?> member<?= (int)$org['member_count'] === 1 ? '' : 's' ?></span></div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php page_end(); ?>
