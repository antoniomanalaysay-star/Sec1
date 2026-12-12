<?php
/* Stage 2 activity feed. */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$userId = (int)$me['id'];

$acts = recent_activities($pdo, $userId, 60);
layout_start($me, 'Activities', 'activities', 'Who did what across your organizations.');
?>
<section class="panel">
    <?php if (!$acts): ?><p class="empty">No activity yet.</p><?php endif; ?>
    <?php foreach ($acts as $act): ?>
        <div class="mini">
            <h3><?= e($act['username'] ?? 'Someone') ?> <?= e($act['action']) ?></h3>
            <p><a href="organization.php?id=<?= (int)$act['org_id'] ?>"><?= e($act['org_name']) ?></a> - <?= e(time_ago($act['created_at'])) ?></p>
        </div>
    <?php endforeach; ?>
</section>
<?php layout_end(); ?>
