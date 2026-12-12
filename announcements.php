<?php
/* Stage 2 announcement feed across all organizations. */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$userId = (int)$me['id'];

$posts = recent_announcements($pdo, $userId, 30);
layout_start($me, 'Announcements', 'announcements', 'The latest from all your organizations. Open one to comment.');
?>
<?php if (!$posts): ?><div class="panel"><p class="empty">No announcements yet.</p></div><?php endif; ?>

<?php foreach ($posts as $post): ?>
    <article class="post panel">
        <div class="post-head">
            <div class="avatar sm"><?= e(initial($post['author'] ?? '?')) ?></div>
            <div class="who"><b><?= e($post['author'] ?? 'Unknown') ?></b><span><?= e(date('M j, Y g:i A', strtotime($post['created_at']))) ?></span></div>
            <span class="tag org-tag"><?= e($post['org_name']) ?></span>
        </div>
        <h3><?= e($post['title']) ?></h3>
        <div class="text"><?= nl2br(e($post['body'])) ?></div>
        <?php if (!empty($post['image'])): ?>
            <img class="pic" src="<?= e(UPLOAD_URL . $post['image']) ?>" alt="Image attached to <?= e($post['title']) ?>">
        <?php endif; ?>
        <p class="mt16">
            <a class="btn ghost sm" href="organization.php?id=<?= (int)$post['org_id'] ?>#a<?= (int)$post['id'] ?>">Open in organization</a>
            <span class="muted small"><?= (int)$post['comment_count'] ?> comment<?= (int)$post['comment_count'] === 1 ? '' : 's' ?></span>
        </p>
    </article>
<?php endforeach; ?>
<?php layout_end(); ?>
