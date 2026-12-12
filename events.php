<?php
/* Prototype events page: simple upcoming list (no calendar yet). */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$uid = (int)$me['id'];

$stmt = $pdo->prepare(
    'SELECT e.*, o.name AS org_name
     FROM events e
     JOIN organization_members m ON m.org_id = e.org_id AND m.user_id = ?
     JOIN organizations o ON o.id = e.org_id
     WHERE e.starts_at >= NOW()
     ORDER BY e.starts_at ASC'
);
$stmt->execute([$uid]);
$events = $stmt->fetchAll();

page_start('Events', 'events', $me);
?>
<div class="page-head"><div><h1>Upcoming events</h1><p>Events and meetings from all your organizations.</p></div></div>

<section class="panel">
    <?php if (!$events): ?>
        <p class="empty">Nothing scheduled yet. Open an organization you own to add one.</p>
    <?php endif; ?>
    <?php foreach ($events as $event): ?>
        <div class="event-row">
            <div class="date-box"><b><?= e(date('j', strtotime($event['starts_at']))) ?></b><small><?= e(date('M', strtotime($event['starts_at']))) ?></small></div>
            <div class="grow">
                <b><?= e($event['title']) ?> <span class="chip"><?= e(ucfirst($event['type'])) ?></span></b>
                <small><?= e(date('D, g:i A', strtotime($event['starts_at']))) ?> - <a href="organization.php?id=<?= (int)$event['org_id'] ?>"><?= e($event['org_name']) ?></a><?= $event['location'] ? ' - ' . e($event['location']) : '' ?></small>
                <?php if ($event['description']): ?><p class="small"><?= e($event['description']) ?></p><?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</section>
<?php page_end(); ?>
