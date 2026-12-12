<?php
/* Prototype announcement feed across every organization the user belongs to. */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$uid = (int)$me['id'];

$stmt = $pdo->prepare(
    'SELECT a.*, o.name AS org_name, u.username AS author
     FROM announcements a
     JOIN organization_members m ON m.org_id = a.org_id AND m.user_id = ?
     JOIN organizations o ON o.id = a.org_id
     LEFT JOIN users u ON u.id = a.author_id
     ORDER BY a.created_at DESC LIMIT 50'
);
$stmt->execute([$uid]);
$posts = $stmt->fetchAll();

page_start('Announcements', 'announcements', $me);
?>
<div class="page-head"><div><h1>Announcements</h1><p>Every update from your organizations, newest first.</p></div></div>

<?php if (!$posts): ?>
    <div class="panel"><p class="empty">No announcements yet.</p></div>
<?php endif; ?>

<?php foreach ($posts as $post): ?>
    <article class="post panel">
        <span class="tag"><?= e($post['org_name']) ?></span>
        <h2><?= e($post['title']) ?></h2>
        <p class="post-body"><?= nl2br(e($post['body'])) ?></p>
        <p class="muted small">Posted <?= e(time_ago($post['created_at'])) ?><?= $post['author'] ? ' by ' . e($post['author']) : '' ?></p>
        <a class="btn btn-ghost btn-sm" href="organization.php?id=<?= (int)$post['org_id'] ?>#post<?= (int)$post['id'] ?>">Open in organization</a>
    </article>
<?php endforeach; ?>
<?php page_end(); ?>
