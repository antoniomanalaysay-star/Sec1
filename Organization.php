<?php
require __DIR__ . '/inc.php';
$me  = require_login($pdo);
$uid = (int)$me['id'];

$orgId = (int)($_GET['id'] ?? 0);
$m = get_member($pdo, $orgId, $uid);
if (!$m) {
    flash('error', 'You are not a member of that class.');
    redirect('Organizations.php');
}

$isOwner   = is_owner($m);
$canPost   = can($m, 'announce');
$canEvents = can($m, 'events');
$canMem    = can($m, 'members');

$tab = $_GET['tab'] ?? 'stream';
$allowed = ['stream', 'events'];
if ($canMem) $allowed[] = 'members';
if ($isOwner) $allowed[] = 'settings';
if (!in_array($tab, $allowed, true)) $tab = 'stream';

$self = 'Organization.php?id=' . $orgId;
$back = $self . '&tab=' . $tab;
$now  = date('Y-m-d H:i:s');

function deny(string $to): void { flash('error', 'You do not have permission to do that.'); redirect($to); }
function wipe_member_comments(PDO $pdo, int $org, int $userId): void {
    $pdo->prepare("DELETE c FROM announcement_comments c JOIN announcements a ON a.id = c.announcement_id
                   WHERE a.org_id = ? AND c.member_id = ?")->execute([$org, $userId]);
}

/* =====================================================================
   POST actions (every one re-checks permissions on the server)
   ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    /* ---- announcements ---- */
    if ($action === 'post_announcement') {
        if (!$canPost) deny($back);
        $title = trim($_POST['title'] ?? '');
        $body  = trim($_POST['body'] ?? '');
        if ($title === '' || strlen($title) > 150 || $body === '' || strlen($body) > 5000) {
            flash('error', 'Add a title (150 characters max) and a message (5000 max).');
            redirect($back);
        }
        try {
            $img = save_image($_FILES['image'] ?? []);
        } catch (RuntimeException $ex) {
            flash('error', $ex->getMessage());
            redirect($back);
        }
        $pdo->prepare("INSERT INTO announcements (org_id, author_id, title, body, image, created_at) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute([$orgId, $uid, $title, $body, $img, $now]);
        log_activity($pdo, $orgId, $uid, 'posted an announcement: ' . $title);
        flash('success', 'Announcement posted.');
        redirect($self . '&tab=stream');
    }

    if ($action === 'delete_announcement') {
        $s = $pdo->prepare("SELECT * FROM announcements WHERE id = ? AND org_id = ?");
        $s->execute([(int)($_POST['id'] ?? 0), $orgId]);
        $a = $s->fetch(PDO::FETCH_ASSOC);
        if ($a) {
            if (!($isOwner || ($canPost && (int)$a['author_id'] === $uid))) deny($back);
            delete_image($a['image']);
            $pdo->prepare("DELETE FROM announcements WHERE id = ?")->execute([(int)$a['id']]);
            flash('success', 'Announcement deleted.');
        }
        redirect($back);
    }

    /* ---- private comments ---- */
    if ($action === 'add_comment') {
        $body = trim($_POST['body'] ?? '');
        $s = $pdo->prepare("SELECT id FROM announcements WHERE id = ? AND org_id = ?");
        $s->execute([(int)($_POST['announcement_id'] ?? 0), $orgId]);
        $aid = (int)$s->fetchColumn();
        if (!$aid || $body === '' || strlen($body) > 1000) {
            flash('error', 'Write a comment (1000 characters max).');
            redirect($back);
        }
        if ($canPost) {                                   /* staff reply inside a member's thread */
            $student = (int)($_POST['student_id'] ?? 0);
            if (!$student || !get_member($pdo, $orgId, $student)) redirect($back);
        } else {                                          /* a member always writes in their own thread */
            $student = $uid;
        }
        $pdo->prepare("INSERT INTO announcement_comments (announcement_id, member_id, author_id, body, created_at) VALUES (?, ?, ?, ?, ?)")
            ->execute([$aid, $student, $uid, $body, $now]);
        redirect($back . '#a' . $aid);
    }

    if ($action === 'delete_comment') {
        $s = $pdo->prepare("SELECT c.* FROM announcement_comments c JOIN announcements a ON a.id = c.announcement_id
                            WHERE c.id = ? AND a.org_id = ?");
        $s->execute([(int)($_POST['id'] ?? 0), $orgId]);
        $c = $s->fetch(PDO::FETCH_ASSOC);
        if ($c) {
            if (!($isOwner || (int)$c['author_id'] === $uid)) deny($back);
            $pdo->prepare("DELETE FROM announcement_comments WHERE id = ?")->execute([(int)$c['id']]);
            redirect($back . '#a' . (int)$c['announcement_id']);
        }
        redirect($back);
    }

    /* ---- events and meetings ---- */
    if ($action === 'add_event') {
        if (!$canEvents) deny($back);
        $title = trim($_POST['title'] ?? '');
        $type  = ($_POST['type'] ?? '') === 'meeting' ? 'meeting' : 'event';
        $start = DateTime::createFromFormat('Y-m-d\TH:i|', (string)($_POST['starts_at'] ?? ''));
        $endRaw = trim((string)($_POST['ends_at'] ?? ''));
        $end   = $endRaw !== '' ? DateTime::createFromFormat('Y-m-d\TH:i|', $endRaw) : null;
        $loc   = trim($_POST['location'] ?? '');
        $link  = trim($_POST['meeting_link'] ?? '');
        $desc  = trim($_POST['description'] ?? '');
        $err = '';
        if ($title === '' || strlen($title) > 150) $err = 'Give the event a title (150 characters max).';
        elseif (!$start) $err = 'Pick a start date and time.';
        elseif ($endRaw !== '' && (!$end || $end <= $start)) $err = 'The end time must be after the start time.';
        elseif (strlen($loc) > 150 || strlen($desc) > 2000) $err = 'Location or description is too long.';
        elseif ($link !== '' && (strlen($link) > 300 || !filter_var($link, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $link))) $err = 'The meeting link must start with http:// or https://';
        if ($err !== '') { flash('error', $err); redirect($back . '#new'); }
        $pdo->prepare("INSERT INTO events (org_id, created_by, title, description, type, starts_at, ends_at, location, meeting_link, created_at)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$orgId, $uid, $title, $desc !== '' ? $desc : null, $type, $start->format('Y-m-d H:i:s'),
                       $end ? $end->format('Y-m-d H:i:s') : null, $loc !== '' ? $loc : null, $link !== '' ? $link : null, $now]);
        log_activity($pdo, $orgId, $uid, 'scheduled ' . ($type === 'meeting' ? 'a meeting' : 'an event') . ': ' . $title);
        flash('success', ($type === 'meeting' ? 'Meeting' : 'Event') . ' added to the calendar.');
        redirect($self . '&tab=events&m=' . $start->format('Y-m'));
    }

    if ($action === 'delete_event') {
        if (!$canEvents) deny($back);
        $pdo->prepare("DELETE FROM events WHERE id = ? AND org_id = ?")->execute([(int)($_POST['id'] ?? 0), $orgId]);
        flash('success', 'Removed from the calendar.');
        redirect($back);
    }

    /* ---- members + permissions ---- */
    if ($action === 'set_perms') {
        if (!$isOwner) deny($back);
        $target = (int)($_POST['user_id'] ?? 0);
        $t = get_member($pdo, $orgId, $target);
        if ($t && $t['role'] === 'member') {
            $pdo->prepare("UPDATE organization_members SET can_announce = ?, can_events = ?, can_members = ? WHERE org_id = ? AND user_id = ?")
                ->execute([isset($_POST['can_announce']) ? 1 : 0, isset($_POST['can_events']) ? 1 : 0, isset($_POST['can_members']) ? 1 : 0, $orgId, $target]);
            flash('success', 'Permissions updated.');
        }
        redirect($self . '&tab=members');
    }

    if ($action === 'remove_member') {
        if (!$canMem) deny($back);
        $target = (int)($_POST['user_id'] ?? 0);
        $t = get_member($pdo, $orgId, $target);
        if ($t && $t['role'] !== 'owner') {
            $hasPerm = $t['can_announce'] || $t['can_events'] || $t['can_members'];
            if ($hasPerm && !$isOwner) deny($back);   /* only the owner can remove officers */
            $pdo->prepare("DELETE FROM organization_members WHERE org_id = ? AND user_id = ?")->execute([$orgId, $target]);
            wipe_member_comments($pdo, $orgId, $target);
            log_activity($pdo, $orgId, $uid, 'removed a member from the class');
            flash('success', 'Member removed.');
        }
        redirect($self . '&tab=members');
    }

    if ($action === 'leave') {
        if ($isOwner) deny($back);
        $pdo->prepare("DELETE FROM organization_members WHERE org_id = ? AND user_id = ?")->execute([$orgId, $uid]);
        wipe_member_comments($pdo, $orgId, $uid);
        log_activity($pdo, $orgId, $uid, 'left the class');
        flash('success', 'You left ' . $m['name'] . '.');
        redirect('Organizations.php');
    }

    /* ---- settings (owner) ---- */
    if ($action === 'update_org') {
        if (!$isOwner) deny($back);
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        if (strlen($name) < 3 || strlen($name) > 120 || strlen($desc) > 500) {
            flash('error', 'Name must be 3 to 120 characters, description 500 max.');
        } else {
            $pdo->prepare("UPDATE organizations SET name = ?, description = ? WHERE id = ?")->execute([$name, $desc, $orgId]);
            flash('success', 'Class updated.');
        }
        redirect($self . '&tab=settings');
    }

    if ($action === 'regen_code') {
        if (!$isOwner) deny($back);
        $pdo->prepare("UPDATE organizations SET code = ? WHERE id = ?")->execute([make_code($pdo), $orgId]);
        flash('success', 'New join code generated. The old one no longer works.');
        redirect($self . '&tab=settings');
    }

    if ($action === 'delete_org') {
        if (!$isOwner) deny($back);
        $imgs = $pdo->prepare("SELECT image FROM announcements WHERE org_id = ? AND image IS NOT NULL");
        $imgs->execute([$orgId]);
        $files = $imgs->fetchAll(PDO::FETCH_COLUMN);
        $pdo->prepare("DELETE FROM organizations WHERE id = ?")->execute([$orgId]);
        foreach ($files as $f) delete_image($f);
        flash('success', 'Class deleted.');
        redirect('Organizations.php');
    }

    redirect($back);
}

/* =====================================================================
   Page data
   ===================================================================== */
$memberCount = (int)$pdo->query("SELECT COUNT(*) FROM organization_members WHERE org_id = " . $orgId)->fetchColumn();

layout_start($me, 'Organizations', 'orgs', 'Announcements, events and members for this class.');
?>

<div class="org-head">
    <div class="org-banner b<?php echo $orgId % 4; ?>"></div>
    <div class="inner">
        <div>
            <h1><?php echo e($m['name']); ?></h1>
            <p><?php echo e($m['description'] !== '' ? $m['description'] : 'No description yet.'); ?></p>
            <div class="row mt12">
                <?php echo role_pill($m); ?>
                <span class="muted small"><?php echo $memberCount; ?> member<?php echo $memberCount === 1 ? '' : 's'; ?></span>
            </div>
        </div>
        <div class="row">
            <?php if ($canMem): ?><div class="code-box">Join code<b><?php echo e($m['code']); ?></b></div><?php endif; ?>
            <?php if (!$isOwner): ?>
                <form method="post" action="<?php echo e($back); ?>" onsubmit="return confirm('Leave this class?');">
                    <?php echo csrf_field(); ?><input type="hidden" name="action" value="leave">
                    <button class="btn danger sm" type="submit">Leave class</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<nav class="tabs">
    <a href="<?php echo e($self . '&tab=stream'); ?>" class="<?php echo $tab === 'stream' ? 'on' : ''; ?>">Announcements</a>
    <a href="<?php echo e($self . '&tab=events'); ?>" class="<?php echo $tab === 'events' ? 'on' : ''; ?>">Events &amp; Meetings</a>
    <?php if ($canMem): ?><a href="<?php echo e($self . '&tab=members'); ?>" class="<?php echo $tab === 'members' ? 'on' : ''; ?>">Members</a><?php endif; ?>
    <?php if ($isOwner): ?><a href="<?php echo e($self . '&tab=settings'); ?>" class="<?php echo $tab === 'settings' ? 'on' : ''; ?>">Settings</a><?php endif; ?>
</nav>

<?php /* ===================== ANNOUNCEMENTS ===================== */ ?>
<?php if ($tab === 'stream'):
    $s = $pdo->prepare("SELECT a.*, u.username AS author FROM announcements a LEFT JOIN users u ON u.id = a.author_id
                        WHERE a.org_id = ? ORDER BY a.created_at DESC LIMIT 30");
    $s->execute([$orgId]);
    $posts = $s->fetchAll(PDO::FETCH_ASSOC);

    $threads = [];
    if ($posts) {
        $in = implode(',', array_map('intval', array_column($posts, 'id')));
        $sql = "SELECT c.*, au.username AS author_name, st.username AS student_name
                FROM announcement_comments c
                LEFT JOIN users au ON au.id = c.author_id
                LEFT JOIN users st ON st.id = c.member_id
                WHERE c.announcement_id IN ($in)";
        if (!$canPost) $sql .= " AND c.member_id = " . $uid;     /* members only ever load their own thread */
        $sql .= " ORDER BY c.created_at ASC";
        foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $threads[(int)$c['announcement_id']][(int)$c['member_id']]['name'] = $c['student_name'];
            $threads[(int)$c['announcement_id']][(int)$c['member_id']]['items'][] = $c;
        }
    }
?>
    <?php if ($canPost): ?>
    <details class="fold" <?php echo $posts ? '' : 'open'; ?>>
        <summary>Post an announcement</summary>
        <div class="body">
            <form method="post" action="<?php echo e($back); ?>" enctype="multipart/form-data">
                <?php echo csrf_field(); ?><input type="hidden" name="action" value="post_announcement">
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

    <?php if (!$posts): ?>
        <div class="panel"><p class="empty">No announcements yet.<?php echo $canPost ? '' : ' Check back later.'; ?></p></div>
    <?php endif; ?>

    <?php foreach ($posts as $a):
        $aid = (int)$a['id'];
        $myThreads = $threads[$aid] ?? [];
        $count = 0;
        foreach ($myThreads as $th) $count += count($th['items']);
    ?>
        <article class="post" id="a<?php echo $aid; ?>">
            <div class="post-head">
                <div class="avatar sm"><?php echo e(initial($a['author'] ?? '?')); ?></div>
                <div class="who"><b><?php echo e($a['author'] ?? 'Unknown'); ?></b><span><?php echo e(date('M j, Y g:i A', strtotime($a['created_at']))); ?></span></div>
                <?php if ($isOwner || ($canPost && (int)$a['author_id'] === $uid)): ?>
                    <form method="post" action="<?php echo e($back); ?>" onsubmit="return confirm('Delete this announcement?');">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="delete_announcement"><input type="hidden" name="id" value="<?php echo $aid; ?>">
                        <button class="btn danger sm" type="submit">Delete</button>
                    </form>
                <?php endif; ?>
            </div>
            <h3><?php echo e($a['title']); ?></h3>
            <div class="text"><?php echo e($a['body']); ?></div>
            <?php if (!empty($a['image'])): ?>
                <a href="<?php echo e(UPLOAD_URL . $a['image']); ?>" target="_blank" rel="noopener"><img class="pic" src="<?php echo e(UPLOAD_URL . $a['image']); ?>" alt="Image attached to <?php echo e($a['title']); ?>"></a>
            <?php endif; ?>

            <details class="threads" <?php echo $count ? 'open' : ''; ?>>
                <summary><?php echo $canPost ? 'Private comments (' . $count . ')' : 'Private comment to staff' . ($count ? ' (' . $count . ')' : ''); ?></summary>

                <?php if ($canPost): ?>
                    <?php if (!$myThreads): ?><p class="muted small">No private comments yet. Members' comments show up here, and only you and other staff can see them.</p><?php endif; ?>
                    <?php foreach ($myThreads as $sid => $th): ?>
                        <div class="thread">
                            <h4><?php echo e($th['name'] ?? 'Member'); ?></h4>
                            <?php foreach ($th['items'] as $c): ?>
                                <div class="comment"><b><?php echo e($c['author_name'] ?? 'Unknown'); ?></b><time><?php echo e(time_ago($c['created_at'])); ?></time>
                                    <?php if ($isOwner || (int)$c['author_id'] === $uid): ?>
                                        <form class="inline" method="post" action="<?php echo e($back); ?>" onsubmit="return confirm('Delete this comment?');">
                                            <?php echo csrf_field(); ?><input type="hidden" name="action" value="delete_comment"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                            <button class="btn ghost sm tiny-btn" type="submit">Delete</button>
                                        </form>
                                    <?php endif; ?>
                                    <p><?php echo e($c['body']); ?></p></div>
                            <?php endforeach; ?>
                            <form class="comment-form" method="post" action="<?php echo e($back); ?>">
                                <?php echo csrf_field(); ?><input type="hidden" name="action" value="add_comment">
                                <input type="hidden" name="announcement_id" value="<?php echo $aid; ?>"><input type="hidden" name="student_id" value="<?php echo (int)$sid; ?>">
                                <input type="text" name="body" maxlength="1000" placeholder="Reply privately to <?php echo e($th['name'] ?? 'this member'); ?>" required>
                                <button class="btn sm" type="submit">Reply</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="thread">
                        <p class="muted small">Only you and the class staff can see this conversation.</p>
                        <?php foreach ($myThreads[$uid]['items'] ?? [] as $c): ?>
                            <div class="comment"><b><?php echo e($c['author_name'] ?? 'Unknown'); ?></b><time><?php echo e(time_ago($c['created_at'])); ?></time>
                                <?php if ((int)$c['author_id'] === $uid): ?>
                                    <form class="inline" method="post" action="<?php echo e($back); ?>" onsubmit="return confirm('Delete this comment?');">
                                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="delete_comment"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                        <button class="btn ghost sm tiny-btn" type="submit">Delete</button>
                                    </form>
                                <?php endif; ?>
                                <p><?php echo e($c['body']); ?></p></div>
                        <?php endforeach; ?>
                        <form class="comment-form" method="post" action="<?php echo e($back); ?>">
                            <?php echo csrf_field(); ?><input type="hidden" name="action" value="add_comment"><input type="hidden" name="announcement_id" value="<?php echo $aid; ?>">
                            <input type="text" name="body" maxlength="1000" placeholder="Add a private comment" required>
                            <button class="btn sm" type="submit">Send</button>
                        </form>
                    </div>
                <?php endif; ?>
            </details>
        </article>
    <?php endforeach; ?>
<?php endif; ?>

<?php /* ===================== EVENTS & MEETINGS ===================== */ ?>
<?php if ($tab === 'events'):
    [$y, $mo] = parse_month($_GET['m'] ?? null);
    $evs = events_in_month($pdo, $uid, $y, $mo, $orgId);
?>
    <?php if ($canEvents): ?>
    <details class="fold" id="new">
        <summary>Add an event or meeting</summary>
        <div class="body">
            <form method="post" action="<?php echo e($back); ?>">
                <?php echo csrf_field(); ?><input type="hidden" name="action" value="add_event">
                <div class="grid2">
                    <div><label for="e_title">Title</label><input type="text" id="e_title" name="title" maxlength="150" required></div>
                    <div><label for="e_type">Type</label>
                        <select id="e_type" name="type"><option value="event">Event</option><option value="meeting">Meeting</option></select></div>
                    <div><label for="e_start">Starts</label><input type="datetime-local" id="e_start" name="starts_at" required></div>
                    <div><label for="e_end">Ends (optional)</label><input type="datetime-local" id="e_end" name="ends_at"></div>
                    <div><label for="e_loc">Location (optional)</label><input type="text" id="e_loc" name="location" maxlength="150" placeholder="Room, hall, field..."></div>
                    <div><label for="e_link">Meeting link (optional)</label><input type="url" id="e_link" name="meeting_link" maxlength="300" placeholder="https://meet.google.com/..."></div>
                </div>
                <label for="e_desc">Details (optional)</label>
                <textarea id="e_desc" name="description" maxlength="2000"></textarea>
                <button class="btn mt16" type="submit">Add to calendar</button>
            </form>
        </div>
    </details>
    <?php endif; ?>

    <?php echo render_calendar($evs, $y, $mo, $self . '&tab=events&'); ?>

    <section class="panel">
        <div class="section-header"><h2>Scheduled in <?php echo e(date('F Y', mktime(0, 0, 0, $mo, 1, $y))); ?></h2></div>
        <?php if (!$evs): ?><p class="empty">Nothing scheduled this month.</p><?php endif; ?>
        <?php foreach ($evs as $ev):
            $del = '';
            if ($canEvents) {
                $del = '<form method="post" action="' . e($back) . '" onsubmit="return confirm(\'Remove this from the calendar?\');">'
                     . csrf_field() . '<input type="hidden" name="action" value="delete_event"><input type="hidden" name="id" value="' . (int)$ev['id'] . '">'
                     . '<button class="btn danger sm" type="submit">Remove</button></form>';
            }
            echo event_item($ev, false, $del);
        endforeach; ?>
    </section>
<?php endif; ?>

<?php /* ===================== MEMBERS ===================== */ ?>
<?php if ($tab === 'members' && $canMem):
    $s = $pdo->prepare("SELECT m.*, u.username, u.email FROM organization_members m JOIN users u ON u.id = m.user_id
                        WHERE m.org_id = ? ORDER BY (m.role = 'owner') DESC, u.username ASC");
    $s->execute([$orgId]);
    $people = $s->fetchAll(PDO::FETCH_ASSOC);
?>
    <section class="panel">
        <div class="section-header"><h2>Members (<?php echo count($people); ?>)</h2></div>
        <?php if ($isOwner): ?>
            <div class="flash info">Permissions: <b>Announcements</b> lets someone post announcements and read private comments.
                <b>Events</b> lets them add and remove events and meetings. <b>Members</b> lets them see this list and remove regular members.</div>
        <?php endif; ?>
        <div class="table-wrap">
        <table class="members">
            <tr><th>Member</th><th>Joined</th><th>Permissions</th><th></th></tr>
            <?php foreach ($people as $p):
                $pid = (int)$p['user_id'];
                $isOwnerRow = $p['role'] === 'owner';
                $hasPerm = $p['can_announce'] || $p['can_events'] || $p['can_members'];
            ?>
            <tr>
                <td><div class="person"><div class="avatar sm"><?php echo e(initial($p['username'])); ?></div>
                    <div><b><?php echo e($p['username']); ?><?php echo $pid === $uid ? ' (you)' : ''; ?></b><span><?php echo e($p['email']); ?></span></div></div></td>
                <td><?php echo e(date('M j, Y', strtotime($p['joined_at']))); ?></td>
                <td>
                <?php if ($isOwnerRow): ?>
                    <span class="pill owner">Owner - everything</span>
                <?php elseif ($isOwner): ?>
                    <form method="post" action="<?php echo e($self . '&tab=members'); ?>" class="perms">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="set_perms"><input type="hidden" name="user_id" value="<?php echo $pid; ?>">
                        <label class="check"><input type="checkbox" name="can_announce" <?php echo $p['can_announce'] ? 'checked' : ''; ?>> Announcements</label>
                        <label class="check"><input type="checkbox" name="can_events" <?php echo $p['can_events'] ? 'checked' : ''; ?>> Events</label>
                        <label class="check"><input type="checkbox" name="can_members" <?php echo $p['can_members'] ? 'checked' : ''; ?>> Members</label>
                        <button class="btn ghost sm" type="submit">Save</button>
                    </form>
                <?php else: ?>
                    <?php if ($p['can_announce']) echo '<span class="pill">Announcements</span> '; ?>
                    <?php if ($p['can_events']) echo '<span class="pill">Events</span> '; ?>
                    <?php if ($p['can_members']) echo '<span class="pill">Members</span> '; ?>
                    <?php if (!$hasPerm) echo '<span class="muted small">Member</span>'; ?>
                <?php endif; ?>
                </td>
                <td>
                <?php if (!$isOwnerRow && $pid !== $uid && ($isOwner || !$hasPerm)): ?>
                    <form method="post" action="<?php echo e($self . '&tab=members'); ?>" onsubmit="return confirm('Remove this member from the class?');">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="remove_member"><input type="hidden" name="user_id" value="<?php echo $pid; ?>">
                        <button class="btn danger sm" type="submit">Remove</button>
                    </form>
                <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
        </div>
    </section>
<?php endif; ?>

<?php /* ===================== SETTINGS (owner) ===================== */ ?>
<?php if ($tab === 'settings' && $isOwner): ?>
    <section class="panel">
        <div class="section-header"><h2>Class details</h2></div>
        <form method="post" action="<?php echo e($self . '&tab=settings'); ?>">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="update_org">
            <label for="s_name">Name</label>
            <input type="text" id="s_name" name="name" maxlength="120" value="<?php echo e($m['name']); ?>" required>
            <label for="s_desc">Description</label>
            <textarea id="s_desc" name="description" maxlength="500"><?php echo e($m['description']); ?></textarea>
            <button class="btn mt16" type="submit">Save changes</button>
        </form>
    </section>

    <section class="panel">
        <div class="section-header"><h2>Join code</h2></div>
        <p class="muted mb14 small">Current code: <span class="code-box"><b><?php echo e($m['code']); ?></b></span></p>
        <form method="post" action="<?php echo e($self . '&tab=settings'); ?>" onsubmit="return confirm('Generate a new code? The old one will stop working.');">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="regen_code">
            <button class="btn ghost" type="submit">Generate a new code</button>
        </form>
    </section>

    <section class="panel danger-panel">
        <div class="section-header"><h2>Delete this class</h2></div>
        <p class="muted mb14 small">This removes the class, its announcements, comments, events and members for good.</p>
        <form method="post" action="<?php echo e($self . '&tab=settings'); ?>" onsubmit="return confirm('Delete this class permanently? This cannot be undone.');">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="delete_org">
            <button class="btn danger" type="submit">Delete class</button>
        </form>
    </section>
<?php endif; ?>

<?php layout_end(); ?>