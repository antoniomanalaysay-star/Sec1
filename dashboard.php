<?php
/* Stage 2 dashboard. */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$userId = (int)$me['id'];

$week = date('Y-m-d H:i:s', strtotime('-7 days'));
$orgs = my_orgs($pdo, $userId, 6);
$orgTotal = count(my_orgs($pdo, $userId));
$events = upcoming_events($pdo, $userId, 4);
$news = recent_announcements($pdo, $userId, 4);
$acts = recent_activities($pdo, $userId, 6);
$newsWeek = count(recent_announcements($pdo, $userId, 500, $week));
$actsWeek = count(recent_activities($pdo, $userId, 500, $week));

layout_start($me, 'Dashboard', 'dashboard', "Welcome back! Here's what is happening in your organizations.");
?>
<section class="welcome-card">
    <h2>Welcome back, <span><?= e($me['username']) ?></span>!</h2>
    <p>Stay connected with your organizations, events and activities.</p>
    <div class="row">
        <a class="btn" href="organizations.php#create">Create an organization</a>
        <a class="btn ghost" href="organizations.php#join">Join with a code</a>
    </div>
</section>

<div class="stats">
    <div class="stat-card"><div class="stat-icon"><?= icon('members') ?></div><div><p>My organizations</p><h2><?= $orgTotal ?></h2></div></div>
    <div class="stat-card"><div class="stat-icon"><?= icon('calendar') ?></div><div><p>Upcoming events</p><h2><?= count_upcoming($pdo, $userId) ?></h2></div></div>
    <div class="stat-card"><div class="stat-icon"><?= icon('megaphone') ?></div><div><p>Announcements (7 days)</p><h2><?= $newsWeek ?></h2></div></div>
    <div class="stat-card"><div class="stat-icon"><?= icon('pulse') ?></div><div><p>Activities (7 days)</p><h2><?= $actsWeek ?></h2></div></div>
</div>

<section class="section">
    <div class="section-header"><h2>My organizations</h2><a class="view-all" href="organizations.php">View all</a></div>
    <?php if (!$orgs): ?>
        <div class="panel"><p class="empty">You are not in any organization yet. Create one, or join with a code.</p></div>
    <?php else: ?>
        <div class="organizations"><?php foreach ($orgs as $org) echo org_card($org); ?></div>
    <?php endif; ?>
</section>

<div class="bottom-grid">
    <section class="panel">
        <div class="section-header"><h2>Upcoming events</h2><a class="view-all" href="events.php">Open calendar</a></div>
        <?php if (!$events): ?><p class="empty">Nothing scheduled yet.</p><?php endif; ?>
        <?php foreach ($events as $event) echo event_item($event, true); ?>
    </section>

    <div>
        <section class="panel">
            <div class="section-header"><h2>Announcements</h2><a class="view-all" href="announcements.php">View all</a></div>
            <?php if (!$news): ?><p class="empty">No announcements yet.</p><?php endif; ?>
            <?php foreach ($news as $post): ?>
                <div class="mini">
                    <span class="tag"><?= e($post['org_name']) ?></span>
                    <h3><a href="organization.php?id=<?= (int)$post['org_id'] ?>#a<?= (int)$post['id'] ?>"><?= e($post['title']) ?></a></h3>
                    <p>Posted <?= e(time_ago($post['created_at'])) ?><?= $post['author'] ? ' by ' . e($post['author']) : '' ?></p>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="panel">
            <div class="section-header"><h2>Recent activity</h2><a class="view-all" href="activities.php">View all</a></div>
            <?php if (!$acts): ?><p class="empty">No activity yet.</p><?php endif; ?>
            <?php foreach ($acts as $act): ?>
                <div class="mini">
                    <h3><?= e($act['username'] ?? 'Someone') ?> <?= e($act['action']) ?></h3>
                    <p><?= e($act['org_name']) ?> - <?= e(time_ago($act['created_at'])) ?></p>
                </div>
            <?php endforeach; ?>
        </section>
    </div>
</div>
<?php layout_end(); ?>
