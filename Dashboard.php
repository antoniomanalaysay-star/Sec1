<?php
require __DIR__ . '/inc.php';
$me  = require_login($pdo);
$uid = (int)$me['id'];
$_SESSION['username'] = $me['username'];

$week = date('Y-m-d H:i:s', strtotime('-7 days'));

$orgs     = my_orgs($pdo, $uid, 6);
$orgTotal = (int)$pdo->query("SELECT COUNT(*) FROM organization_members WHERE user_id = " . $uid)->fetchColumn();
$events   = upcoming_events($pdo, $uid, 5);
$news     = recent_announcements($pdo, $uid, 4);
$acts     = recent_activities($pdo, $uid, 6);
$newsWeek = count(recent_announcements($pdo, $uid, 500, $week));
$actsWeek = count(recent_activities($pdo, $uid, 500, $week));

layout_start($me, 'Dashboard', 'dashboard', "Welcome back! Here's what's happening on campus.");
?>

<div class="welcome-card">
    <?php echo campus_mark('welcome'); ?>
    <h2>Welcome back, <span><?php echo e($me['username']); ?></span>!</h2>
    <p>Stay connected with your school organizations, events, and activities.</p>
    <div class="row">
        <a class="btn" href="Organizations.php#create">Create a class</a>
        <a class="btn ghost" href="Organizations.php#join">Join with a code</a>
    </div>
</div>

<div class="stats">
    <div class="stat-card"><div class="stat-icon"><?php echo icon('members'); ?></div>
        <div><p>My Organizations</p><h2><?php echo $orgTotal; ?></h2></div></div>
    <div class="stat-card"><div class="stat-icon"><?php echo icon('calendar'); ?></div>
        <div><p>Upcoming Events</p><h2><?php echo count_upcoming($pdo, $uid); ?></h2></div></div>
    <div class="stat-card"><div class="stat-icon"><?php echo icon('megaphone'); ?></div>
        <div><p>Announcements (7 days)</p><h2><?php echo $newsWeek; ?></h2></div></div>
    <div class="stat-card"><div class="stat-icon"><?php echo icon('pulse'); ?></div>
        <div><p>Activities (7 days)</p><h2><?php echo $actsWeek; ?></h2></div></div>
</div>

<section class="section">
    <div class="section-header">
        <h2>My Organizations</h2>
        <a href="Organizations.php" class="view-all">View all</a>
    </div>
    <?php if (!$orgs): ?>
        <div class="panel"><p class="empty">You are not in any class yet. Create one, or join with a code from your officer.</p></div>
    <?php else: ?>
        <div class="organizations">
            <?php foreach ($orgs as $o) echo org_card($o); ?>
        </div>
    <?php endif; ?>
</section>

<div class="bottom-grid">
    <section class="panel">
        <div class="section-header"><h2>Upcoming Events</h2><a href="Events.php" class="view-all">Open calendar</a></div>
        <?php if (!$events): ?><p class="empty">Nothing scheduled yet.</p><?php endif; ?>
        <?php foreach ($events as $ev) echo event_item($ev, true); ?>
    </section>

    <div>
        <section class="panel">
            <div class="section-header"><h2>Announcements</h2><a href="Announcements.php" class="view-all">View all</a></div>
            <?php if (!$news): ?><p class="empty">No announcements yet.</p><?php endif; ?>
            <?php foreach ($news as $a): ?>
                <div class="mini">
                    <span class="tag"><?php echo e($a['org_name']); ?></span>
                    <h3><a href="Organization.php?id=<?php echo (int)$a['org_id']; ?>#a<?php echo (int)$a['id']; ?>"><?php echo e($a['title']); ?></a></h3>
                    <p>Posted <?php echo e(time_ago($a['created_at'])); ?><?php echo $a['author'] ? ' by ' . e($a['author']) : ''; ?></p>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="panel">
            <div class="section-header"><h2>Recent Activity</h2><a href="Activities.php" class="view-all">View all</a></div>
            <?php if (!$acts): ?><p class="empty">No activity yet.</p><?php endif; ?>
            <?php foreach ($acts as $x): ?>
                <div class="mini">
                    <h3><?php echo e($x['username'] ?? 'Someone'); ?> <?php echo e($x['action']); ?></h3>
                    <p><?php echo e($x['org_name']); ?> - <?php echo e(time_ago($x['created_at'])); ?></p>
                </div>
            <?php endforeach; ?>
        </section>
    </div>
</div>

<?php layout_end(); ?>