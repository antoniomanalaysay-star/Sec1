<?php
require __DIR__ . '/inc.php';
$me  = require_login($pdo);
$uid = (int)$me['id'];

$acts = recent_activities($pdo, $uid, 60);
layout_start($me, 'Activities', 'activity', 'Who did what across your classes.');
?>

<section class="panel">
    <?php if (!$acts): ?><p class="empty">No activity yet.</p><?php endif; ?>
    <?php foreach ($acts as $x): ?>
        <div class="mini">
            <h3><?php echo e($x['username'] ?? 'Someone'); ?> <?php echo e($x['action']); ?></h3>
            <p><a href="Organization.php?id=<?php echo (int)$x['org_id']; ?>"><?php echo e($x['org_name']); ?></a> - <?php echo e(time_ago($x['created_at'])); ?></p>
        </div>
    <?php endforeach; ?>
</section>

<?php layout_end(); ?>