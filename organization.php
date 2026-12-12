<?php
/* Stage 2 organization page: announcements + comments, events, members, settings. */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$userId = (int)$me['id'];

$orgId = (int)($_GET['id'] ?? 0);
$member = get_member($pdo, $orgId, $userId);
if (!$member) {
    flash('error', 'You are not a member of that organization.');
    redirect('organizations.php');
}

$owner = is_owner($member);
$canPost = can($member, 'announce');
$canEvents = can($member, 'events');
$canMembers = can($member, 'members');

$tab = (string)($_GET['tab'] ?? 'stream');
$allowed = ['stream', 'events'];
if ($canMembers) $allowed[] = 'members';
if ($owner) $allowed[] = 'settings';
if (!in_array($tab, $allowed, true)) $tab = 'stream';

$self = 'organization.php?id=' . $orgId;
$back = $self . '&tab=' . $tab;

function deny(string $target): void
{
    flash('error', 'You do not have permission to do that.');
    redirect($target);
}

if (is_post()) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    /* ---------- announcements ---------- */
    if ($action === 'post_announcement') {
        if (!$canPost) deny($back);
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));

        if ($title === '' || strlen($title) > 150 || $body === '' || strlen($body) > 5000) {
            flash('error', 'Add a title (150 max) and a message (5000 max).');
            redirect($back);
        }
        try {
            $image = save_image($_FILES['image'] ?? []);
        } catch (RuntimeException $ex) {
            flash('error', $ex->getMessage());
            redirect($back);
        }
        $pdo->prepare('INSERT INTO announcements (org_id, author_id, title, body, image, created_at) VALUES (?, ?, ?, ?, ?, NOW())')
            ->execute([$orgId, $userId, $title, $body, $image]);
        log_activity($pdo, $orgId, $userId, 'posted an announcement: ' . $title);
        flash('success', 'Announcement posted.');
        redirect($self . '&tab=stream');
    }

    if ($action === 'delete_announcement') {
        $stmt = $pdo->prepare('SELECT * FROM announcements WHERE id = ? AND org_id = ?');
        $stmt->execute([(int)($_POST['id'] ?? 0), $orgId]);
        $post = $stmt->fetch();
        if ($post) {
            if (!($owner || ($canPost && (int)$post['author_id'] === $userId))) deny($back);
            delete_image($post['image']);
            $pdo->prepare('DELETE FROM announcements WHERE id = ?')->execute([(int)$post['id']]);
            flash('success', 'Announcement deleted.');
        }
        redirect($back);
    }

    /* ---------- comments ---------- */
    if ($action === 'add_comment') {
        $body = trim((string)($_POST['body'] ?? ''));
        $stmt = $pdo->prepare('SELECT id FROM announcements WHERE id = ? AND org_id = ?');
        $stmt->execute([(int)($_POST['announcement_id'] ?? 0), $orgId]);
        $announcementId = (int)$stmt->fetchColumn();

        if (!$announcementId || $body === '' || strlen($body) > 1000) {
            flash('error', 'Write a comment (1000 characters max).');
            redirect($back);
        }
        $pdo->prepare('INSERT INTO announcement_comments (announcement_id, author_id, body, created_at) VALUES (?, ?, ?, NOW())')
            ->execute([$announcementId, $userId, $body]);
        redirect($back . '#a' . $announcementId);
    }

    if ($action === 'delete_comment') {
        $stmt = $pdo->prepare('SELECT c.* FROM announcement_comments c JOIN announcements a ON a.id = c.announcement_id WHERE c.id = ? AND a.org_id = ?');
        $stmt->execute([(int)($_POST['id'] ?? 0), $orgId]);
        $comment = $stmt->fetch();
        if ($comment) {
            if (!($owner || (int)$comment['author_id'] === $userId)) deny($back);
            $pdo->prepare('DELETE FROM announcement_comments WHERE id = ?')->execute([(int)$comment['id']]);
        }
        redirect($back);
    }

    /* ---------- events ---------- */
    if ($action === 'add_event') {
        if (!$canEvents) deny($back);
        $title = trim((string)($_POST['title'] ?? ''));
        $type = ($_POST['type'] ?? '') === 'meeting' ? 'meeting' : 'event';
        $start = DateTime::createFromFormat('Y-m-d\TH:i', (string)($_POST['starts_at'] ?? ''));
        $endRaw = trim((string)($_POST['ends_at'] ?? ''));
        $end = $endRaw !== '' ? DateTime::createFromFormat('Y-m-d\TH:i', $endRaw) : null;
        $location = trim((string)($_POST['location'] ?? ''));
        $link = trim((string)($_POST['meeting_link'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));

        $error = '';
        if ($title === '' || strlen($title) > 150) {
            $error = 'Give the event a title (150 characters max).';
        } elseif (!$start) {
            $error = 'Pick a valid start date and time.';
        } elseif ($endRaw !== '' && (!$end || $end <= $start)) {
            $error = 'The end time must be after the start time.';
        } elseif (strlen($location) > 150 || strlen($description) > 2000) {
            $error = 'The location or description is too long.';
        } elseif ($link !== '' && (strlen($link) > 300 || !filter_var($link, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $link))) {
            $error = 'The meeting link must start with http:// or https://';
        }

        if ($error !== '') {
            flash('error', $error);
            redirect($back . '#new');
        }

        $pdo->prepare('INSERT INTO events (org_id, created_by, title, description, type, starts_at, ends_at, location, meeting_link, created_at)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')
            ->execute([
                $orgId, $userId, $title, $description !== '' ? $description : null, $type,
                $start->format('Y-m-d H:i:s'), $end ? $end->format('Y-m-d H:i:s') : null,
                $location !== '' ? $location : null, $link !== '' ? $link : null,
            ]);
        log_activity($pdo, $orgId, $userId, 'scheduled ' . ($type === 'meeting' ? 'a meeting' : 'an event') . ': ' . $title);
        flash('success', ($type === 'meeting' ? 'Meeting' : 'Event') . ' added to the calendar.');
        redirect($self . '&tab=events&m=' . $start->format('Y-m'));
    }

    if ($action === 'delete_event') {
        if (!$canEvents) deny($back);
        $pdo->prepare('DELETE FROM events WHERE id = ? AND org_id = ?')->execute([(int)($_POST['id'] ?? 0), $orgId]);
        flash('success', 'Removed from the calendar.');
        redirect($back);
    }

    /* ---------- members ---------- */
    if ($action === 'set_perms') {
        if (!$owner) deny($back);
        $target = (int)($_POST['user_id'] ?? 0);
        $targetMember = get_member($pdo, $orgId, $target);
        if ($targetMember && $targetMember['role'] === 'member') {
            $pdo->prepare('UPDATE organization_members SET can_announce = ?, can_events = ?, can_members = ? WHERE org_id = ? AND user_id = ?')
                ->execute([
                    isset($_POST['can_announce']) ? 1 : 0,
                    isset($_POST['can_events']) ? 1 : 0,
                    isset($_POST['can_members']) ? 1 : 0,
                    $orgId, $target,
                ]);
            flash('success', 'Permissions updated.');
        }
        redirect($self . '&tab=members');
    }

    if ($action === 'remove_member') {
        if (!$canMembers) deny($back);
        $target = (int)($_POST['user_id'] ?? 0);
        $targetMember = get_member($pdo, $orgId, $target);
        if ($targetMember && $targetMember['role'] !== 'owner') {
            $hasPermission = $targetMember['can_announce'] || $targetMember['can_events'] || $targetMember['can_members'];
            if ($hasPermission && !$owner) deny($back);
            $pdo->prepare('DELETE FROM organization_members WHERE org_id = ? AND user_id = ?')->execute([$orgId, $target]);
            $pdo->prepare('DELETE c FROM announcement_comments c JOIN announcements a ON a.id = c.announcement_id WHERE a.org_id = ? AND c.author_id = ?')
                ->execute([$orgId, $target]);
            log_activity($pdo, $orgId, $userId, 'removed a member');
            flash('success', 'Member removed.');
        }
        redirect($self . '&tab=members');
    }

    if ($action === 'leave') {
        if ($owner) deny($back);
        $pdo->prepare('DELETE FROM organization_members WHERE org_id = ? AND user_id = ?')->execute([$orgId, $userId]);
        log_activity($pdo, $orgId, $userId, 'left the organization');
        flash('success', 'You left ' . $member['name'] . '.');
        redirect('organizations.php');
    }

    /* ---------- settings ---------- */
    if ($action === 'update_org') {
        if (!$owner) deny($back);
        $name = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120 || strlen($description) > 500) {
            flash('error', 'Name must be 3-120 characters and description 500 max.');
        } else {
            $pdo->prepare('UPDATE organizations SET name = ?, description = ? WHERE id = ?')->execute([$name, $description, $orgId]);
            flash('success', 'Organization updated.');
        }
        redirect($self . '&tab=settings');
    }

    if ($action === 'regen_code') {
        if (!$owner) deny($back);
        $pdo->prepare('UPDATE organizations SET code = ? WHERE id = ?')->execute([make_code($pdo), $orgId]);
        flash('success', 'New join code generated. The old one no longer works.');
        redirect($self . '&tab=settings');
    }

    if ($action === 'delete_org') {
        if (!$owner) deny($back);
        $images = $pdo->prepare('SELECT image FROM announcements WHERE org_id = ? AND image IS NOT NULL');
        $images->execute([$orgId]);
        $files = $images->fetchAll(PDO::FETCH_COLUMN);
        $pdo->prepare('DELETE FROM organizations WHERE id = ?')->execute([$orgId]);
        foreach ($files as $file) delete_image($file);
        flash('success', 'Organization deleted.');
        redirect('organizations.php');
    }

    redirect($back);
}

/* ---------- page data ---------- */
$memberCount = (int)$pdo->query('SELECT COUNT(*) FROM organization_members WHERE org_id = ' . $orgId)->fetchColumn();

layout_start($me, 'Organizations', 'organizations', 'Announcements, events and members for this organization.');
?>
<div class="org-head">
    <div class="org-banner b<?= $orgId % 4 ?>"></div>
    <div class="inner">
        <div>
            <h1><?= e($member['name']) ?></h1>
            <p><?= e($member['description'] !== '' ? $member['description'] : 'No description yet.') ?></p>
            <div class="row mt12">
                <span class="pill owner"><?= e(role_label($member)) ?></span>
                <span class="muted small"><?= $memberCount ?> member<?= $memberCount === 1 ? '' : 's' ?></span>
            </div>
        </div>
        <div class="row">
            <?php if ($canMembers): ?><div class="code-box">Join code<b><?= e($member['code']) ?></b></div><?php endif; ?>
            <?php if (!$owner): ?>
                <form method="post" action="<?= e($back) ?>" onsubmit="return confirm('Leave this organization?');">
                    <?= csrf_field() ?><input type="hidden" name="action" value="leave">
                    <button class="btn danger sm" type="submit">Leave organization</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<nav class="tabs">
    <a href="<?= e($self . '&tab=stream') ?>" class="<?= $tab === 'stream' ? 'on' : '' ?>">Announcements</a>
    <a href="<?= e($self . '&tab=events') ?>" class="<?= $tab === 'events' ? 'on' : '' ?>">Events &amp; Meetings</a>
    <?php if ($canMembers): ?><a href="<?= e($self . '&tab=members') ?>" class="<?= $tab === 'members' ? 'on' : '' ?>">Members</a><?php endif; ?>
    <?php if ($owner): ?><a href="<?= e($self . '&tab=settings') ?>" class="<?= $tab === 'settings' ? 'on' : '' ?>">Settings</a><?php endif; ?>
</nav>

<?php if ($tab === 'stream'): ?>
    <?php
    $stmt = $pdo->prepare('SELECT a.*, u.username AS author FROM announcements a LEFT JOIN users u ON u.id = a.author_id WHERE a.org_id = ? ORDER BY a.created_at DESC LIMIT 30');
    $stmt->execute([$orgId]);
    $posts = $stmt->fetchAll();

    $comments = [];
    if ($posts) {
        $ids = implode(',', array_map('intval', array_column($posts, 'id')));
        $sql = 'SELECT c.*, u.username AS author FROM announcement_comments c LEFT JOIN users u ON u.id = c.author_id WHERE c.announcement_id IN (' . $ids . ') ORDER BY c.created_at ASC';
        foreach ($pdo->query($sql)->fetchAll() as $comment) {
            $comments[(int)$comment['announcement_id']][] = $comment;
        }
    }
    ?>

    <?php if ($canPost): ?>
        <details class="fold" <?= $posts ? '' : 'open' ?>>
            <summary>Post an announcement</summary>
            <div class="body">
                <form method="post" action="<?= e($back) ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?><input type="hidden" name="action" value="post_announcement">
                    <label for="a_title">Title</label>
                    <input type="text" id="a_title" name="title" maxlength="150" required>
                    <label for="a_body">Message</label>
                    <textarea id="a_body" name="body" maxlength="5000" required></textarea>
                    <label for="a_img">Image (optional, JPG / PNG / GIF / WEBP, up to 5 MB)</label>
                    <input type="file" id="a_img" name="image" accept="image/jpeg,image/png,image/gif,image/webp">
                    <button class="btn mt16" type="submit">Post announcement</button>
                </form>
            </div>
        </details>
    <?php endif; ?>

    <?php if (!$posts): ?><div class="panel"><p class="empty">No announcements yet.</p></div><?php endif; ?>

    <?php foreach ($posts as $post): ?>
        <?php $postId = (int)$post['id']; ?>
        <article class="post" id="a<?= $postId ?>">
            <div class="post-head">
                <div class="avatar sm"><?= e(initial($post['author'] ?? '?')) ?></div>
                <div class="who"><b><?= e($post['author'] ?? 'Unknown') ?></b><span><?= e(date('M j, Y g:i A', strtotime($post['created_at']))) ?></span></div>
                <?php if ($owner || ($canPost && (int)$post['author_id'] === $userId)): ?>
                    <form method="post" action="<?= e($back) ?>" onsubmit="return confirm('Delete this announcement?');">
                        <?= csrf_field() ?><input type="hidden" name="action" value="delete_announcement"><input type="hidden" name="id" value="<?= $postId ?>">
                        <button class="btn danger sm" type="submit">Delete</button>
                    </form>
                <?php endif; ?>
            </div>
            <h3><?= e($post['title']) ?></h3>
            <div class="text"><?= nl2br(e($post['body'])) ?></div>
            <?php if (!empty($post['image'])): ?>
                <a href="<?= e(UPLOAD_URL . $post['image']) ?>" target="_blank" rel="noopener"><img class="pic" src="<?= e(UPLOAD_URL . $post['image']) ?>" alt="Image attached to <?= e($post['title']) ?>"></a>
            <?php endif; ?>

            <div class="thread">
                <?php foreach ($comments[$postId] ?? [] as $comment): ?>
                    <div class="comment">
                        <div class="avatar xs"><?= e(initial($comment['author'] ?? '?')) ?></div>
                        <div class="grow">
                            <b><?= e($comment['author'] ?? 'Unknown') ?></b>
                            <span><?= e(time_ago($comment['created_at'])) ?></span>
                            <p><?= nl2br(e($comment['body'])) ?></p>
                        </div>
                        <?php if ($owner || (int)$comment['author_id'] === $userId): ?>
                            <form method="post" action="<?= e($back) ?>" onsubmit="return confirm('Delete this comment?');">
                                <?= csrf_field() ?><input type="hidden" name="action" value="delete_comment"><input type="hidden" name="id" value="<?= (int)$comment['id'] ?>">
                                <button class="btn ghost sm" type="submit">Delete</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <form class="comment-form" method="post" action="<?= e($back) ?>">
                    <?= csrf_field() ?><input type="hidden" name="action" value="add_comment"><input type="hidden" name="announcement_id" value="<?= $postId ?>">
                    <input type="text" name="body" maxlength="1000" placeholder="Write a comment..." required>
                    <button class="btn ghost sm" type="submit">Comment</button>
                </form>
            </div>
        </article>
    <?php endforeach; ?>

<?php elseif ($tab === 'events'): ?>
    <?php
    [$year, $month] = parse_month($_GET['m'] ?? null);
    $events = events_in_month($pdo, $userId, $year, $month, $orgId);
    $upcoming = $pdo->prepare('SELECT * FROM events WHERE org_id = ? AND starts_at >= NOW() ORDER BY starts_at ASC');
    $upcoming->execute([$orgId]);
    $upcoming = $upcoming->fetchAll();
    ?>
    <?= render_calendar($events, $year, $month, $self . '&tab=events&') ?>

    <section class="panel">
        <div class="section-header"><h2>Scheduled in <?= e(date('F Y', mktime(0, 0, 0, $month, 1, $year))) ?></h2></div>
        <?php if (!$upcoming): ?><p class="empty">Nothing scheduled yet.</p><?php endif; ?>
        <?php foreach ($upcoming as $event): ?>
            <?php
            $actions = '';
            if ($canEvents) {
                $actions = '<form method="post" action="' . e($self . '&tab=events') . '" onsubmit="return confirm(\'Remove this event?\');">'
                    . csrf_field() . '<input type="hidden" name="action" value="delete_event"><input type="hidden" name="id" value="' . (int)$event['id'] . '">'
                    . '<button class="btn danger sm" type="submit">Remove</button></form>';
            }
            echo event_item($event, false, $actions);
            ?>
        <?php endforeach; ?>
    </section>

    <?php if ($canEvents): ?>
        <section class="panel" id="new">
            <div class="section-header"><h2>Add an event or meeting</h2></div>
            <form method="post" action="<?= e($self . '&tab=events') ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="add_event">
                <label for="e_title">Title</label>
                <input type="text" id="e_title" name="title" maxlength="150" required>
                <div class="form-row">
                    <div>
                        <label for="e_type">Type</label>
                        <select id="e_type" name="type"><option value="event">Event</option><option value="meeting">Meeting</option></select>
                    </div>
                    <div>
                        <label for="e_start">Starts at</label>
                        <input type="datetime-local" id="e_start" name="starts_at" required>
                    </div>
                    <div>
                        <label for="e_end">Ends at (optional)</label>
                        <input type="datetime-local" id="e_end" name="ends_at">
                    </div>
                    <div>
                        <label for="e_location">Location (optional)</label>
                        <input type="text" id="e_location" name="location" maxlength="150">
                    </div>
                </div>
                <label for="e_link">Meeting link (optional)</label>
                <input type="url" id="e_link" name="meeting_link" maxlength="300" placeholder="https://...">
                <label for="e_desc">Description (optional)</label>
                <textarea id="e_desc" name="description" maxlength="2000"></textarea>
                <button class="btn mt16" type="submit">Add to calendar</button>
            </form>
        </section>
    <?php endif; ?>

<?php elseif ($tab === 'members' && $canMembers): ?>
    <?php
    $people = $pdo->prepare('SELECT m.*, u.username, u.email FROM organization_members m JOIN users u ON u.id = m.user_id WHERE m.org_id = ? ORDER BY m.role = \'owner\' DESC, m.joined_at ASC');
    $people->execute([$orgId]);
    $people = $people->fetchAll();
    ?>
    <section class="panel">
        <div class="section-header"><h2>Members (<?= count($people) ?>)</h2></div>
        <?php if ($owner): ?>
            <div class="flash info">Permissions: <b>Announcements</b> lets an officer post and delete announcements and comments. <b>Events</b> lets them add and remove events. <b>Members</b> lets them see this list and remove regular members.</div>
        <?php endif; ?>
        <div class="table-wrap">
            <table class="members">
                <tr><th>Member</th><th>Joined</th><th>Permissions</th><th></th></tr>
                <?php foreach ($people as $person): ?>
                    <?php
                    $personId = (int)$person['user_id'];
                    $isOwnerRow = $person['role'] === 'owner';
                    $hasPermission = $person['can_announce'] || $person['can_events'] || $person['can_members'];
                    ?>
                    <tr>
                        <td><div class="person"><div class="avatar sm"><?= e(initial($person['username'])) ?></div><div><b><?= e($person['username']) ?><?= $personId === $userId ? ' (you)' : '' ?></b><span><?= e($person['email']) ?></span></div></div></td>
                        <td><?= e(date('M j, Y', strtotime($person['joined_at']))) ?></td>
                        <td>
                            <?php if ($isOwnerRow): ?>
                                <span class="pill owner">Owner - everything</span>
                            <?php elseif ($owner): ?>
                                <form method="post" action="<?= e($self . '&tab=members') ?>" class="perms">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="set_perms"><input type="hidden" name="user_id" value="<?= $personId ?>">
                                    <label class="check"><input type="checkbox" name="can_announce" <?= $person['can_announce'] ? 'checked' : '' ?>> Announcements</label>
                                    <label class="check"><input type="checkbox" name="can_events" <?= $person['can_events'] ? 'checked' : '' ?>> Events</label>
                                    <label class="check"><input type="checkbox" name="can_members" <?= $person['can_members'] ? 'checked' : '' ?>> Members</label>
                                    <button class="btn ghost sm" type="submit">Save</button>
                                </form>
                            <?php else: ?>
                                <?php if ($person['can_announce']) echo '<span class="pill">Announcements</span> '; ?>
                                <?php if ($person['can_events']) echo '<span class="pill">Events</span> '; ?>
                                <?php if ($person['can_members']) echo '<span class="pill">Members</span> '; ?>
                                <?php if (!$hasPermission) echo '<span class="muted small">Member</span>'; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!$isOwnerRow && $personId !== $userId && ($owner || !$hasPermission)): ?>
                                <form method="post" action="<?= e($self . '&tab=members') ?>" onsubmit="return confirm('Remove this member?');">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="remove_member"><input type="hidden" name="user_id" value="<?= $personId ?>">
                                    <button class="btn danger sm" type="submit">Remove</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </section>

<?php elseif ($tab === 'settings' && $owner): ?>
    <section class="panel">
        <div class="section-header"><h2>Organization details</h2></div>
        <form method="post" action="<?= e($self . '&tab=settings') ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="update_org">
            <label for="s_name">Name</label>
            <input type="text" id="s_name" name="name" maxlength="120" value="<?= e($member['name']) ?>" required>
            <label for="s_desc">Description</label>
            <textarea id="s_desc" name="description" maxlength="500"><?= e($member['description']) ?></textarea>
            <button class="btn mt16" type="submit">Save changes</button>
        </form>
    </section>

    <section class="panel">
        <div class="section-header"><h2>Join code</h2></div>
        <p class="muted mb14 small">Current code: <span class="code-box"><b><?= e($member['code']) ?></b></span></p>
        <form method="post" action="<?= e($self . '&tab=settings') ?>" onsubmit="return confirm('Generate a new code? The old one will stop working.');">
            <?= csrf_field() ?><input type="hidden" name="action" value="regen_code">
            <button class="btn ghost" type="submit">Generate a new code</button>
        </form>
    </section>

    <section class="panel danger-panel">
        <div class="section-header"><h2>Delete this organization</h2></div>
        <p class="muted mb14 small">This removes the organization, its announcements, comments, events and members for good.</p>
        <form method="post" action="<?= e($self . '&tab=settings') ?>" onsubmit="return confirm('Delete this organization permanently?');">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete_org">
            <button class="btn danger" type="submit">Delete organization</button>
        </form>
    </section>
<?php endif; ?>
<?php layout_end(); ?>
