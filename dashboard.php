<?php
/* Prototype dashboard: a quick snapshot of the signed-in member. */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$uid = (int)$me['id'];

$orgs = $pdo->prepare(
    'SELECT o.*, m.role,
        (SELECT COUNT(*) FROM organization_members x WHERE x.org_id = o.id) AS member_count
     FROM organization_members m
     JOIN organizations o ON o.id = m.org_id
     WHERE m.user_id = ?
     ORDER BY o.created_at DESC'
);
$orgs->execute([$uid]);
$orgs = $orgs->fetchAll();

$eventStmt = $pdo->prepare(
    'SELECT e.*, o.name AS org_name
     FROM events e
     JOIN organization_members m ON m.org_id = e.org_id AND m.user_id = ?
     JOIN organizations o ON o.id = e.org_id
     WHERE e.starts_at >= NOW()
     ORDER BY e.starts_at ASC LIMIT 4'
);
$eventStmt->execute([$uid]);
$events = $eventStmt->fetchAll();

$newsStmt = $pdo->prepare(
    'SELECT a.*, o.name AS org_name, u.username AS author
     FROM announcements a
     JOIN organization_members m ON m.org_id = a.org_id AND m.user_id = ?
     JOIN organizations o ON o.id = a.org_id
     LEFT JOIN users u ON u.id = a.author_id
     ORDER BY a.created_at DESC LIMIT 4'
);
$newsStmt->execute([$uid]);
$news = $newsStmt->fetchAll();

$countEvents = $pdo->prepare(
    'SELECT COUNT(*) FROM events e
     JOIN organization_members m ON m.org_id = e.org_id AND m.user_id = ?
     WHERE e.starts_at >= NOW()'
);
$countEvents->execute([$uid]);

$countNews = $pdo->prepare(
    'SELECT COUNT(*) FROM announcements a
     JOIN organization_members m ON m.org_id = a.org_id AND m.user_id = ?'
);
$countNews->execute([$uid]);

page_start('Dashboard', 'dashboard', $me);
?>
<section class="welcome">
    <div>
        <h1>Hello, <?= e($me['username']) ?>.</h1>
        <p>Here is what is happening across your organizations.</p>
    </div>
    <div class="welcome-actions">
        <a class="btn" href="organizations.php#create">Create organization</a>
        <a class="btn btn-ghost" href="organizations.php#join">Join with a code</a>
    </div>
</section>

<section class="stat-grid">
    <div class="stat"><span>My organizations</span><strong><?= count($orgs) ?></strong></div>
    <div class="stat"><span>Upcoming events</span><strong><?= (int)$countEvents->fetchColumn() ?></strong></div>
    <div class="stat"><span>Announcements</span><strong><?= (int)$countNews->fetchColumn() ?></strong></div>
</section>

<div class="dashboard-grid">
    <section class="panel">
        <div class="panel-head"><h2>My organizations</h2><a href="organizations.php">View all</a></div>
        <?php if (!$orgs): ?>
            <p class="empty">You have not joined an organization yet.</p>
        <?php endif; ?>
        <?php foreach ($orgs as $org): ?>
            <a class="org-row" href="organization.php?id=<?= (int)$org['id'] ?>">
                <span class="org-avatar"><?= e(org_initials($org['name'])) ?></span>
                <span class="grow"><b><?= e($org['name']) ?></b><small><?= (int)$org['member_count'] ?> member<?= (int)$org['member_count'] === 1 ? '' : 's' ?> - <?= e(ucfirst($org['role'])) ?></small></span>
                <span class="chev">&#8250;</span>
            </a>
        <?php endforeach; ?>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Upcoming events</h2><a href="events.php">View all</a></div>
        <?php if (!$events): ?><p class="empty">Nothing scheduled yet.</p><?php endif; ?>
        <?php foreach ($events as $event): ?>
            <div class="event-row">
                <div class="date-box"><b><?= e(date('j', strtotime($event['starts_at']))) ?></b><small><?= e(date('M', strtotime($event['starts_at']))) ?></small></div>
                <div class="grow">
                    <b><?= e($event['title']) ?></b>
                    <small><?= e(date('D, g:i A', strtotime($event['starts_at']))) ?> - <?= e($event['org_name']) ?></small>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
</div>

<section class="panel">
    <div class="panel-head"><h2>Latest announcements</h2><a href="announcements.php">View all</a></div>
    <?php if (!$news): ?><p class="empty">No announcements yet.</p><?php endif; ?>
    <?php foreach ($news as $post): ?>
        <article class="news-row">
            <span class="tag"><?= e($post['org_name']) ?></span>
            <h3><a href="organization.php?id=<?= (int)$post['org_id'] ?>#post<?= (int)$post['id'] ?>"><?= e($post['title']) ?></a></h3>
            <p>Posted <?= e(time_ago($post['created_at'])) ?><?= $post['author'] ? ' by ' . e($post['author']) : '' ?></p>
        </article>
    <?php endforeach; ?>
</section>
<?php page_end(); ?>
