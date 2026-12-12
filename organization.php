<?php
/* Prototype organization page: announcements, events and members. */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$uid = (int)$me['id'];

$orgId = (int)($_GET['id'] ?? 0);
$member = get_member($pdo, $orgId, $uid);
if (!$member) {
    flash('error', 'You are not a member of that organization.');
    redirect('organizations.php');
}

$owner = is_owner($member);

if (is_post()) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'post_announcement') {
        if (!$owner) {
            flash('error', 'Only the owner can post announcements in the prototype.');
        } else {
            $title = trim((string)($_POST['title'] ?? ''));
            $body = trim((string)($_POST['body'] ?? ''));
            if ($title === '' || strlen($title) > 150 || $body === '') {
                flash('error', 'Add a title (150 characters max) and a message.');
            } else {
                $pdo->prepare('INSERT INTO announcements (org_id, author_id, title, body, created_at) VALUES (?, ?, ?, ?, NOW())')
                    ->execute([$orgId, $uid, $title, $body]);
                log_activity($pdo, $orgId, $uid, 'posted an announcement: ' . $title);
                flash('success', 'Announcement posted.');
            }
        }
        redirect('organization.php?id=' . $orgId . '#announcements');
    }

    if ($action === 'delete_announcement') {
        $stmt = $pdo->prepare('SELECT * FROM announcements WHERE id = ? AND org_id = ?');
        $stmt->execute([(int)($_POST['id'] ?? 0), $orgId]);
        $post = $stmt->fetch();
        if ($post && ($owner || (int)$post['author_id'] === $uid)) {
            $pdo->prepare('DELETE FROM announcements WHERE id = ?')->execute([(int)$post['id']]);
            flash('success', 'Announcement deleted.');
        }
        redirect('organization.php?id=' . $orgId . '#announcements');
    }

    if ($action === 'add_event') {
        if (!$owner) {
            flash('error', 'Only the owner can schedule events in the prototype.');
        } else {
            $title = trim((string)($_POST['title'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $location = trim((string)($_POST['location'] ?? ''));
            $type = ($_POST['type'] ?? '') === 'meeting' ? 'meeting' : 'event';
            $starts = (string)($_POST['starts_at'] ?? '');
            $startDate = DateTime::createFromFormat('Y-m-d\TH:i', $starts);

            if ($title === '' || strlen($title) > 150) {
                flash('error', 'Give the event a title (150 characters max).');
            } elseif (!$startDate) {
                flash('error', 'Choose a valid date and time.');
            } elseif (strlen($location) > 150 || strlen($description) > 2000) {
                flash('error', 'The location or description is too long.');
            } else {
                $pdo->prepare('INSERT INTO events (org_id, created_by, title, description, type, starts_at, location, created_at)
                               VALUES (?, ?, ?, ?, ?, ?, ?, NOW())')
                    ->execute([$orgId, $uid, $title, $description !== '' ? $description : null, $type,
                               $startDate->format('Y-m-d H:i:s'), $location !== '' ? $location : null]);
                log_activity($pdo, $orgId, $uid, 'scheduled ' . ($type === 'meeting' ? 'a meeting' : 'an event') . ': ' . $title);
                flash('success', ucfirst($type) . ' added.');
            }
        }
        redirect('organization.php?id=' . $orgId . '#events');
    }

    if ($action === 'delete_event' && $owner) {
        $pdo->prepare('DELETE FROM events WHERE id = ? AND org_id = ?')->execute([(int)($_POST['id'] ?? 0), $orgId]);
        flash('success', 'Event removed.');
        redirect('organization.php?id=' . $orgId . '#events');
    }

    if ($action === 'remove_member' && $owner) {
        $target = (int)($_POST['user_id'] ?? 0);
        $targetMember = get_member($pdo, $orgId, $target);
        if ($targetMember && $targetMember['role'] !== 'owner') {
            $pdo->prepare('DELETE FROM organization_members WHERE org_id = ? AND user_id = ?')->execute([$orgId, $target]);
            log_activity($pdo, $orgId, $uid, 'removed a member');
            flash('success', 'Member removed.');
        }
        redirect('organization.php?id=' . $orgId . '#members');
    }

    if ($action === 'leave' && !$owner) {
        $pdo->prepare('DELETE FROM organization_members WHERE org_id = ? AND user_id = ?')->execute([$orgId, $uid]);
        log_activity($pdo, $orgId, $uid, 'left the organization');
        flash('success', 'You left ' . $member['name'] . '.');
        redirect('organizations.php');
    }

    if ($action === 'update_org' && $owner) {
        $name = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        if (strlen($name) < 3 || strlen($name) > 120 || strlen($description) > 500) {
            flash('error', 'Name must be 3-120 characters and description 500 max.');
        } else {
            $pdo->prepare('UPDATE organizations SET name = ?, description = ? WHERE id = ?')->execute([$name, $description, $orgId]);
            flash('success', 'Organization updated.');
        }
        redirect('organization.php?id=' . $orgId);
    }

    redirect('organization.php?id=' . $orgId);
}

$posts = $pdo->prepare('SELECT a.*, u.username AS author FROM announcements a LEFT JOIN users u ON u.id = a.author_id WHERE a.org_id = ? ORDER BY a.created_at DESC');
$posts->execute([$orgId]);
$posts = $posts->fetchAll();

$events = $pdo->prepare('SELECT * FROM events WHERE org_id = ? AND starts_at >= NOW() ORDER BY starts_at ASC');
$events->execute([$orgId]);
$events = $events->fetchAll();

$people = $pdo->prepare('SELECT m.*, u.username, u.email FROM organization_members m JOIN users u ON u.id = m.user_id WHERE m.org_id = ? ORDER BY m.role = "owner" DESC, m.joined_at ASC');
$people->execute([$orgId]);
$people = $people->fetchAll();

$memberCount = count($people);

page_start($member['name'], 'organizations', $me);
?>
<section class="org-hero">
    <div>
        <span class="chip"><?= e(ucfirst($member['role'])) ?></span>
        <h1><?= e($member['name']) ?></h1>
        <p><?= e($member['description'] !== '' ? $member['description'] : 'No description yet.') ?></p>
        <small><?= $memberCount ?> member<?= $memberCount === 1 ? '' : 's' ?></small>
    </div>
    <div class="org-hero-side">
        <div class="join-code"><span>Join code</span><b><?= e($member['code']) ?></b></div>
        <?php if (!$owner): ?>
            <form method="post" action="organization.php?id=<?= $orgId ?>" onsubmit="return confirm('Leave this organization?');">
                <?= csrf_field() ?><input type="hidden" name="action" value="leave">
                <button class="btn btn-danger btn-sm" type="submit">Leave organization</button>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php if ($owner): ?>
<section class="panel">
    <h2>Post an announcement</h2>
    <form method="post" action="organization.php?id=<?= $orgId ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="post_announcement">
        <label for="title">Title</label>
        <input type="text" id="title" name="title" maxlength="150" required>
        <label for="body">Message</label>
        <textarea id="body" name="body" required></textarea>
        <button class="btn" type="submit">Post announcement</button>
    </form>
</section>
<?php endif; ?>

<div class="org-layout">
    <section class="panel" id="announcements">
        <div class="panel-head"><h2>Announcements</h2><span class="muted"><?= count($posts) ?></span></div>
        <?php if (!$posts): ?><p class="empty">No announcements yet.</p><?php endif; ?>
        <?php foreach ($posts as $post): ?>
            <article class="post" id="post<?= (int)$post['id'] ?>">
                <header>
                    <span class="avatar"><?= e(initial($post['author'] ?? '?')) ?></span>
                    <div class="grow"><b><?= e($post['author'] ?? 'Unknown') ?></b><small><?= e(date('M j, Y g:i A', strtotime($post['created_at']))) ?></small></div>
                    <?php if ($owner || (int)$post['author_id'] === $uid): ?>
                        <form method="post" action="organization.php?id=<?= $orgId ?>" onsubmit="return confirm('Delete this announcement?');">
                            <?= csrf_field() ?><input type="hidden" name="action" value="delete_announcement"><input type="hidden" name="id" value="<?= (int)$post['id'] ?>">
                            <button class="btn btn-danger btn-sm" type="submit">Delete</button>
                        </form>
                    <?php endif; ?>
                </header>
                <h3><?= e($post['title']) ?></h3>
                <p class="post-body"><?= nl2br(e($post['body'])) ?></p>
            </article>
        <?php endforeach; ?>
    </section>

    <div>
        <section class="panel" id="events">
            <div class="panel-head"><h2>Upcoming events</h2></div>
            <?php if (!$events): ?><p class="empty">Nothing scheduled yet.</p><?php endif; ?>
            <?php foreach ($events as $event): ?>
                <div class="event-row">
                    <div class="date-box"><b><?= e(date('j', strtotime($event['starts_at']))) ?></b><small><?= e(date('M', strtotime($event['starts_at']))) ?></small></div>
                    <div class="grow">
                        <b><?= e($event['title']) ?> <span class="chip"><?= e(ucfirst($event['type'])) ?></span></b>
                        <small><?= e(date('D, g:i A', strtotime($event['starts_at']))) ?><?= $event['location'] ? ' - ' . e($event['location']) : '' ?></small>
                        <?php if ($event['description']): ?><p class="small"><?= e($event['description']) ?></p><?php endif; ?>
                    </div>
                    <?php if ($owner): ?>
                        <form method="post" action="organization.php?id=<?= $orgId ?>" onsubmit="return confirm('Remove this event?');">
                            <?= csrf_field() ?><input type="hidden" name="action" value="delete_event"><input type="hidden" name="id" value="<?= (int)$event['id'] ?>">
                            <button class="btn btn-danger btn-sm" type="submit">Remove</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <?php if ($owner): ?>
                <details class="fold">
                    <summary>Add an event or meeting</summary>
                    <form method="post" action="organization.php?id=<?= $orgId ?>">
                        <?= csrf_field() ?><input type="hidden" name="action" value="add_event">
                        <label for="event_title">Title</label>
                        <input type="text" id="event_title" name="title" maxlength="150" required>
                        <div class="form-row">
                            <div><label for="type">Type</label><select id="type" name="type"><option value="event">Event</option><option value="meeting">Meeting</option></select></div>
                            <div><label for="starts_at">Starts at</label><input type="datetime-local" id="starts_at" name="starts_at" required></div>
                        </div>
                        <label for="location">Location (optional)</label>
                        <input type="text" id="location" name="location" maxlength="150">
                        <label for="event_description">Description (optional)</label>
                        <textarea id="event_description" name="description" maxlength="2000"></textarea>
                        <button class="btn" type="submit">Add to calendar</button>
                    </form>
                </details>
            <?php endif; ?>
        </section>

        <section class="panel" id="members">
            <div class="panel-head"><h2>Members</h2><span class="muted"><?= $memberCount ?></span></div>
            <?php foreach ($people as $person): ?>
                <div class="member-row">
                    <span class="avatar"><?= e(initial($person['username'])) ?></span>
                    <div class="grow"><b><?= e($person['username']) ?><?= (int)$person['user_id'] === $uid ? ' (you)' : '' ?></b><small><?= e($person['email']) ?></small></div>
                    <span class="chip"><?= e(ucfirst($person['role'])) ?></span>
                    <?php if ($owner && $person['role'] !== 'owner' && (int)$person['user_id'] !== $uid): ?>
                        <form method="post" action="organization.php?id=<?= $orgId ?>" onsubmit="return confirm('Remove this member?');">
                            <?= csrf_field() ?><input type="hidden" name="action" value="remove_member"><input type="hidden" name="user_id" value="<?= (int)$person['user_id'] ?>">
                            <button class="btn btn-danger btn-sm" type="submit">Remove</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>

        <?php if ($owner): ?>
        <section class="panel">
            <h2>Organization settings</h2>
            <form method="post" action="organization.php?id=<?= $orgId ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="update_org">
                <label for="org_name">Name</label>
                <input type="text" id="org_name" name="name" maxlength="120" value="<?= e($member['name']) ?>" required>
                <label for="org_description">Description</label>
                <textarea id="org_description" name="description" maxlength="500"><?= e($member['description']) ?></textarea>
                <button class="btn" type="submit">Save changes</button>
            </form>
        </section>
        <?php endif; ?>
    </div>
</div>
<?php page_end(); ?>
