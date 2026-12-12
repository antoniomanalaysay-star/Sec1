<?php
require __DIR__ . '/inc.php';
$me  = require_login($pdo);
$uid = (int)$me['id'];

$posts = recent_announcements($pdo, $uid, 30);
layout_start($me, 'Announcements', 'news', 'The latest from all your classes. Open one to leave a private comment.');
?>

<?php if (!$posts): ?>
    <div class="panel"><p class="empty">No announcements yet.</p></div>
<?php endif; ?>

<?php foreach ($posts as $a): ?>
    <article class="post">
        <div class="post-head">
            <div class="avatar sm"><?php echo e(initial($a['author'] ?? '?')); ?></div>
            <div class="who"><b><?php echo e($a['author'] ?? 'Unknown'); ?></b><span><?php echo e(date('M j, Y g:i A', strtotime($a['created_at']))); ?></span></div>
            <span class="tag org-tag"><?php echo e($a['org_name']); ?></span>
        </div>
        <h3><?php echo e($a['title']); ?></h3>
        <div class="text"><?php echo e($a['body']); ?></div>
        <?php if (!empty($a['image'])): ?>
            <img class="pic" src="<?php echo e(UPLOAD_URL . $a['image']); ?>" alt="Image attached to <?php echo e($a['title']); ?>">
        <?php endif; ?>
        <p class="mt16"><a class="btn ghost sm" href="Organization.php?id=<?php echo (int)$a['org_id']; ?>#a<?php echo (int)$a['id']; ?>">Open in class</a></p>
    </article>
<?php endforeach; ?>

<?php layout_end(); ?>