<?php
/* Shared helpers for the Stage 2 halfway build. */

/* ---------- output, flash, CSRF ---------- */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_render(): string
{
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as $item) {
        $out .= '<div class="flash ' . e($item['type']) . '">' . e($item['message']) . '</div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        $typed = (string)($_POST['username'] ?? $_POST['identity'] ?? '');
        if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
            log_event($GLOBALS['pdo'], 'CSRF_REJECTED', $typed !== '' ? $typed : null, null, 'invalid CSRF token');
        }
        http_response_code(400);
        die('Invalid or expired form. Go back, refresh the page and try again.');
    }
}

/* ---------- request helpers ---------- */
function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function user_agent(): string
{
    return $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
}

function time_ago(string $date): string
{
    $diff = time() - strtotime($date);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hr ago';
    if ($diff < 604800) {
        $days = (int)floor($diff / 86400);
        return $days . ' day' . ($days === 1 ? '' : 's') . ' ago';
    }
    return date('M j, Y', strtotime($date));
}

function initial(string $name): string
{
    return mb_strtoupper(mb_substr(trim($name), 0, 1));
}

function org_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    return initial($parts[0] ?? '?') . (isset($parts[1]) ? initial($parts[1]) : '');
}

/* ---------- logging ---------- */
function log_event(PDO $pdo, string $type, ?string $typed = null, ?int $userId = null, ?string $details = null): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO activity_log (event_type, username_typed, user_id, ip_address, user_agent, details, created_at)
         VALUES (?, ?, ?, ?, ?, ?, NOW())'
    );
    $stmt->execute([
        $type,
        $typed !== null ? mb_substr($typed, 0, 100) : null,
        $userId,
        mb_substr(client_ip(), 0, 45),
        mb_substr(user_agent(), 0, 255),
        $details !== null ? mb_substr($details, 0, 500) : null,
    ]);
}

function log_activity(PDO $pdo, int $orgId, int $userId, string $action): void
{
    $stmt = $pdo->prepare('INSERT INTO activities (org_id, user_id, action, created_at) VALUES (?, ?, ?, NOW())');
    $stmt->execute([$orgId, $userId, mb_substr($action, 0, 255)]);
}

/* ---------- validation ---------- */
function valid_username(string $value): bool
{
    return (bool)preg_match('/^[A-Za-z]{6,20}$/D', $value);
}

function valid_email(string $value): bool
{
    return mb_strlen($value) <= 100 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
}

function password_strength(string $password): string
{
    $length = strlen($password);
    if ($length < 9 || $length > 64) return 'Weak';
    if (preg_match('/^(?:password|123456|qwerty|admin|letmein)/i', $password)) return 'Weak';

    $hasLower  = (bool)preg_match('/[a-z]/', $password);
    $hasUpper  = (bool)preg_match('/[A-Z]/', $password);
    $hasNumber = (bool)preg_match('/\d/', $password);
    $hasSymbol = (bool)preg_match('/[^A-Za-z0-9]/', $password);
    if (!$hasLower || !$hasUpper || !$hasNumber || !$hasSymbol) return 'Weak';

    return ($length >= 12) ? 'Strong' : 'Medium';
}

function valid_password(string $password): bool
{
    return strlen($password) >= 9 && strlen($password) <= 64 && password_strength($password) !== 'Weak';
}

function valid_answer(string $value): bool
{
    $value = trim($value);
    $length = mb_strlen($value);
    return $length >= 2 && $length <= 50
        && (bool)preg_match('/^[\p{L} ]+$/u', $value)
        && !preg_match('/  /', $value);
}

function answer_hash(string $value): string
{
    return password_hash(mb_strtolower(trim($value)), PASSWORD_DEFAULT);
}

function answer_matches(string $value, string $hash): bool
{
    return password_verify(mb_strtolower(trim($value)), $hash);
}

/* ---------- login lockouts (halfway version) ---------- */
function tier_for_attempts(int $attempts): int
{
    if ($attempts >= 9) return 3;
    if ($attempts >= 6) return 2;
    if ($attempts >= 3) return 1;
    return 0;
}

function tier_seconds(int $tier): int
{
    return [0 => 0, 1 => 21, 2 => 42, 3 => 84][$tier] ?? 0;
}

function record_login_failure(PDO $pdo, ?array $user, string $typed, string $kind = 'password'): int
{
    log_event($pdo, 'LOGIN_FAILED', $typed !== '' ? $typed : null, $user ? (int)$user['id'] : null, $kind . ' failure');
    if (!$user) return 0;

    $userId = (int)$user['id'];
    $attempts = (int)$user['failed_attempts'] + 1;
    $tier = tier_for_attempts($attempts);
    $seconds = 0;

    if ($tier > 0) {
        $seconds = tier_seconds($tier);
        $pdo->prepare('UPDATE users SET failed_attempts = ?, locked_until = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id = ?')
            ->execute([$attempts, $seconds, $userId]);
        log_event($pdo, 'LOCKOUT_TIER_' . $tier, $typed, $userId, $attempts . ' failures; locked ' . $seconds . ' seconds');
    } else {
        $pdo->prepare('UPDATE users SET failed_attempts = ? WHERE id = ?')->execute([$attempts, $userId]);
    }
    return $seconds;
}

function reset_login_failures(PDO $pdo, int $userId): void
{
    $pdo->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?')->execute([$userId]);
}

function user_lock_seconds(array $user): int
{
    if (empty($user['locked_until'])) return 0;
    return max(0, (int)strtotime($user['locked_until']) - time());
}

/* ---------- CAPTCHA ---------- */
function captcha_verify(string $code): bool
{
    $code = strtoupper(trim($code));
    $hash = (string)($_SESSION['captcha_hash'] ?? '');
    unset($_SESSION['captcha_hash']);
    return $hash !== '' && $code !== '' && password_verify($code, $hash);
}

/* ---------- organizations ---------- */
function make_code(PDO $pdo): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $check = $pdo->prepare('SELECT 1 FROM organizations WHERE code = ?');
        $check->execute([$code]);
    } while ($check->fetchColumn());
    return $code;
}

function get_member(PDO $pdo, int $orgId, int $userId)
{
    $stmt = $pdo->prepare(
        'SELECT m.*, o.name, o.description, o.code, o.owner_id
         FROM organization_members m
         JOIN organizations o ON o.id = m.org_id
         WHERE m.org_id = ? AND m.user_id = ?'
    );
    $stmt->execute([$orgId, $userId]);
    return $stmt->fetch();
}

function can($member, string $permission): bool
{
    if (!$member) return false;
    if ($member['role'] === 'owner') return true;
    return !empty($member['can_' . $permission]);
}

function is_owner($member): bool
{
    return $member && $member['role'] === 'owner';
}

function role_label($member): string
{
    if ($member['role'] === 'owner') return 'Owner';
    return (!empty($member['can_announce']) || !empty($member['can_events']) || !empty($member['can_members'])) ? 'Officer' : 'Member';
}

function my_orgs(PDO $pdo, int $userId, int $limit = 0): array
{
    $sql = 'SELECT o.*, m.role, m.can_announce, m.can_events, m.can_members,
                (SELECT COUNT(*) FROM organization_members x WHERE x.org_id = o.id) AS member_count
            FROM organization_members m
            JOIN organizations o ON o.id = m.org_id
            WHERE m.user_id = ?
            ORDER BY o.created_at DESC';
    if ($limit > 0) $sql .= ' LIMIT ' . (int)$limit;
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/* ---------- feeds ---------- */
function upcoming_events(PDO $pdo, int $userId, int $limit = 5): array
{
    $stmt = $pdo->prepare(
        'SELECT e.*, o.name AS org_name
         FROM events e
         JOIN organization_members m ON m.org_id = e.org_id AND m.user_id = ?
         JOIN organizations o ON o.id = e.org_id
         WHERE e.starts_at >= NOW()
         ORDER BY e.starts_at ASC LIMIT ' . (int)$limit
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function count_upcoming(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM events e
         JOIN organization_members m ON m.org_id = e.org_id AND m.user_id = ?
         WHERE e.starts_at >= NOW()'
    );
    $stmt->execute([$userId]);
    return (int)$stmt->fetchColumn();
}

function events_in_month(PDO $pdo, int $userId, int $year, int $month, int $orgId = 0): array
{
    $start = sprintf('%04d-%02d-01 00:00:00', $year, $month);
    $end = date('Y-m-d 00:00:00', strtotime('+1 month', strtotime($start)));
    $sql = 'SELECT e.*, o.name AS org_name
            FROM events e
            JOIN organization_members m ON m.org_id = e.org_id AND m.user_id = ?
            JOIN organizations o ON o.id = e.org_id
            WHERE e.starts_at >= ? AND e.starts_at < ?';
    $args = [$userId, $start, $end];
    if ($orgId > 0) {
        $sql .= ' AND e.org_id = ?';
        $args[] = $orgId;
    }
    $sql .= ' ORDER BY e.starts_at ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

function recent_announcements(PDO $pdo, int $userId, int $limit = 5, string $since = ''): array
{
    $sql = 'SELECT a.*, o.name AS org_name, u.username AS author,
                (SELECT COUNT(*) FROM announcement_comments c WHERE c.announcement_id = a.id) AS comment_count
            FROM announcements a
            JOIN organization_members m ON m.org_id = a.org_id AND m.user_id = ?
            JOIN organizations o ON o.id = a.org_id
            LEFT JOIN users u ON u.id = a.author_id';
    $args = [$userId];
    if ($since !== '') {
        $sql .= ' WHERE a.created_at >= ?';
        $args[] = $since;
    }
    $sql .= ' ORDER BY a.created_at DESC LIMIT ' . (int)$limit;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

function recent_activities(PDO $pdo, int $userId, int $limit = 6, string $since = ''): array
{
    $sql = 'SELECT x.*, o.name AS org_name, u.username
            FROM activities x
            JOIN organization_members m ON m.org_id = x.org_id AND m.user_id = ?
            JOIN organizations o ON o.id = x.org_id
            LEFT JOIN users u ON u.id = x.user_id';
    $args = [$userId];
    if ($since !== '') {
        $sql .= ' WHERE x.created_at >= ?';
        $args[] = $since;
    }
    $sql .= ' ORDER BY x.created_at DESC LIMIT ' . (int)$limit;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($args);
    return $stmt->fetchAll();
}

/* ---------- uploads ---------- */
function save_image(array $file)
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('The image could not be uploaded.');
    if ($file['size'] > 5 * 1024 * 1024) throw new RuntimeException('Image is too large. The limit is 5 MB.');

    $info = @getimagesize($file['tmp_name']);
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    if (!$info || !isset($types[$info['mime']])) throw new RuntimeException('Only JPG, PNG, GIF or WEBP images are allowed.');

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) {
        throw new RuntimeException('Could not create the uploads folder.');
    }
    $name = bin2hex(random_bytes(12)) . '.' . $types[$info['mime']];
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $name)) {
        throw new RuntimeException('Could not save the image.');
    }
    return $name;
}

function delete_image(?string $name): void
{
    if ($name && preg_match('/^[a-f0-9]{24}\.(jpg|png|gif|webp)$/', $name) && is_file(UPLOAD_DIR . $name)) {
        @unlink(UPLOAD_DIR . $name);
    }
}

/* ---------- sessions ---------- */
function require_login(PDO $pdo): array
{
    if (empty($_SESSION['user_id'])) redirect('login.php');
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        $_SESSION = [];
        session_destroy();
        redirect('login.php');
    }
    $_SESSION['username'] = $user['username'];
    $_SESSION['last_activity'] = time();
    return $user;
}

function require_admin(PDO $pdo): array
{
    $me = require_login($pdo);
    if (empty($me['is_admin'])) {
        log_event($pdo, 'ADMIN_ACCESS_DENIED', $me['username'], (int)$me['id'], 'non-admin attempted admin page');
        flash('error', 'You do not have permission to view that page.');
        redirect('dashboard.php');
    }
    return $me;
}

function complete_login(PDO $pdo, array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['last_activity'] = time();
    reset_login_failures($pdo, (int)$user['id']);
    log_event($pdo, 'LOGIN_SUCCESS', $user['username'], (int)$user['id'], 'password verified');
}

/* ---------- tiny icons ---------- */
function icon(string $name): string
{
    static $paths = [
        'home'      => '<path d="M3 11 12 4l9 7"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'members'   => '<circle cx="9" cy="8" r="3.2"/><path d="M3 19c0-3.2 2.7-5 6-5s6 1.8 6 5"/><path d="M16 6.2a3 3 0 0 1 0 5.6"/><path d="M17.5 14.4c2.1.6 3.5 2.1 3.5 4.6"/>',
        'calendar'  => '<rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17"/><path d="M8 3v4M16 3v4"/><path d="M8 14h3"/>',
        'megaphone' => '<path d="M3 11v2a1 1 0 0 0 1 1h2l8 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M17.5 9a4 4 0 0 1 0 6"/>',
        'pulse'     => '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
        'user'      => '<circle cx="12" cy="8" r="3.6"/><path d="M5 20c0-3.6 3-6 7-6s7 2.4 7 6"/>',
        'logout'    => '<path d="M9 4H5v16h4"/><path d="M16 8l4 4-4 4"/><path d="M20 12H9"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

/* ---------- brand star ---------- */
function orgbit_star(string $id = 'a'): string
{
    $gradient = 'g' . preg_replace('/[^A-Za-z0-9]/', '', $id);
    return '<svg viewBox="0 0 100 100" aria-hidden="true">'
        . '<defs><linearGradient id="' . $gradient . '" x1="0" y1="0" x2="1" y2="1">'
        . '<stop offset="0" stop-color="#fff"/><stop offset=".5" stop-color="#555"/>'
        . '<stop offset="1" stop-color="#d8d8d8"/></linearGradient></defs>'
        . '<path d="M50 0C54 30 70 46 100 50 70 54 54 70 50 100 46 70 30 54 0 50 30 46 46 30 50 0Z"'
        . ' fill="#0a0a0a" stroke="url(#' . $gradient . ')" stroke-width="3"/></svg>';
}

/* ---------- page shell ---------- */
function page_start(string $title, string $state = 'visitor', ?array $me = null, string $active = ''): void
{
    $loggedIn = $state === 'logged_in';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e(APP_NAME . ' - ' . $title) . '</title>';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com">';
    echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    echo '<link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700&display=swap" rel="stylesheet">';
    echo '<link rel="stylesheet" href="app.css?v=' . (int)@filemtime(__DIR__ . '/app.css') . '">';
    echo '<script src="app.js?v=' . (int)@filemtime(__DIR__ . '/app.js') . '" defer></script>';
    echo '</head><body class="' . ($loggedIn ? 'app' : 'auth-page') . '">';

    if ($loggedIn) {
        $nav = [
            ['dashboard.php',     'dashboard',     'Dashboard',     'home'],
            ['organizations.php', 'organizations', 'Organizations', 'members'],
            ['announcements.php', 'announcements', 'Announcements', 'megaphone'],
            ['events.php',        'events',        'Events',        'calendar'],
            ['activities.php',    'activities',    'Activities',    'pulse'],
            ['profile.php',       'profile',       'Profile',       'user'],
        ];
        if (!empty($me['is_admin'])) {
            $nav[] = ['admin.php', 'admin', 'Security', 'pulse'];
        }

        echo '<header class="topbar">'
            . '<button class="iconbtn" id="sideToggle" aria-label="Toggle menu">&#9776;</button>'
            . '<a class="logo" href="dashboard.php"><span class="dot"></span>' . e(APP_NAME) . '</a>'
            . '<span class="tspace"></span>'
            . '<div class="menu"><button class="me" id="accountButton" aria-label="Account">' . e(initial($me['username'] ?? '?')) . '</button>'
            . '<div class="drop" id="accountDrop">'
            . '<p class="who"><b>' . e($me['username'] ?? '') . '</b><small>' . e($me['email'] ?? '') . '</small></p>'
            . '<a href="profile.php">Profile</a><a href="logout.php">Sign out</a></div></div>'
            . '</header>';

        echo '<aside class="side" id="side">';
        foreach ($nav as $item) {
            echo '<a href="' . e($item[0]) . '"' . ($active === $item[1] ? ' class="on"' : '') . '>'
                . '<span class="ini">' . icon($item[3]) . '</span>' . e($item[2]) . '</a>';
        }
        echo '<h4>Session</h4><a href="logout.php"><span class="ini">' . icon('logout') . '</span>Sign out</a>';
        echo '</aside>';
    }

    echo '<main class="' . ($loggedIn ? 'content' : 'auth-main') . '">';
}

function page_end(): void
{
    echo '</main>';
    echo '<footer class="site-footer">&copy; ' . date('Y') . ' ' . e(APP_NAME) . ' - ' . e(APP_STAGE) . '</footer>';
    echo '</body></html>';
}

function layout_start(array $me, string $title, string $active, string $sub = ''): void
{
    page_start($title, 'logged_in', $me, $active);
    echo '<div class="pagebar"><div><h1 class="grad">' . e($title) . '</h1>'
        . ($sub !== '' ? '<p class="sub">' . e($sub) . '</p>' : '') . '</div></div>';
    echo flash_render();
}

function layout_end(): void
{
    page_end();
}

/* ---------- small components ---------- */
function org_card(array $org): string
{
    $html = '<a class="organization" href="organization.php?id=' . (int)$org['id'] . '">';
    $html .= '<div class="org-banner b' . ((int)$org['id'] % 4) . '"><div class="org-logo">' . e(org_initials($org['name'])) . '</div></div>';
    $html .= '<div class="org-content"><h3>' . e($org['name']) . '</h3><p>' . e($org['description'] !== '' ? $org['description'] : 'No description yet.') . '</p>';
    $html .= '<div class="org-footer"><span class="chip">' . e(role_label($org)) . '</span><span>' . (int)$org['member_count'] . ' member' . ((int)$org['member_count'] === 1 ? '' : 's') . '</span></div></div></a>';
    return $html;
}

function event_item(array $event, bool $showOrg = false, string $actions = ''): string
{
    $start = strtotime($event['starts_at']);
    $when = date('D, g:i A', $start);
    if (!empty($event['ends_at'])) {
        $end = strtotime($event['ends_at']);
        $when .= ' to ' . (date('Y-m-d', $end) === date('Y-m-d', $start) ? date('g:i A', $end) : date('M j, g:i A', $end));
    }
    $meta = [$when];
    if ($showOrg && !empty($event['org_name'])) $meta[] = $event['org_name'];
    if (!empty($event['location'])) $meta[] = $event['location'];

    $html = '<div class="event"><div class="date-box"><strong>' . date('j', $start) . '</strong><small>' . date('M', $start) . '</small></div>';
    $html .= '<div class="info"><h3>' . e($event['title']) . ' <span class="pill ' . e($event['type']) . '">' . ($event['type'] === 'meeting' ? 'Meeting' : 'Event') . '</span></h3>';
    $html .= '<p>' . e(implode(' - ', $meta)) . '</p>';
    if (!empty($event['meeting_link'])) {
        $html .= '<p><a href="' . e($event['meeting_link']) . '" target="_blank" rel="noopener noreferrer">Join meeting link</a></p>';
    }
    if (!empty($event['description'])) $html .= '<p class="desc">' . e($event['description']) . '</p>';
    return $html . '</div>' . $actions . '</div>';
}

function parse_month($value): array
{
    if (is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m)) {
        return [(int)$m[1], (int)$m[2]];
    }
    return [(int)date('Y'), (int)date('n')];
}

function render_calendar(array $events, int $year, int $month, string $base): string
{
    $first = mktime(0, 0, 0, $month, 1, $year);
    $days = (int)date('t', $first);
    $lead = (int)date('w', $first);
    $prev = date('Y-m', strtotime('-1 month', $first));
    $next = date('Y-m', strtotime('+1 month', $first));
    $byDay = [];
    foreach ($events as $event) {
        $byDay[(int)date('j', strtotime($event['starts_at']))][] = $event;
    }
    $isThisMonth = date('Y-n') === $year . '-' . $month;
    $today = (int)date('j');

    $html = '<div class="cal-head"><a class="btn ghost sm" href="' . e($base . 'm=' . $prev) . '">Previous</a>'
        . '<h2>' . date('F Y', $first) . '</h2>'
        . '<a class="btn ghost sm" href="' . e($base . 'm=' . $next) . '">Next</a></div><div class="cal">';
    foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $label) {
        $html .= '<div class="dow">' . $label . '</div>';
    }
    for ($i = 0; $i < $lead; $i++) $html .= '<div class="day void"></div>';
    for ($day = 1; $day <= $days; $day++) {
        $html .= '<div class="day' . ($isThisMonth && $day === $today ? ' today' : '') . '"><div class="num">' . $day . '</div>';
        $list = $byDay[$day] ?? [];
        foreach (array_slice($list, 0, 3) as $event) {
            $tip = $event['title'] . ' - ' . date('g:i A', strtotime($event['starts_at']));
            $html .= '<span class="chip ' . e($event['type']) . '" title="' . e($tip) . '">'
                . e(date('g:ia', strtotime($event['starts_at']))) . ' ' . e($event['title']) . '</span>';
        }
        if (count($list) > 3) $html .= '<span class="chip more">+' . (count($list) - 3) . ' more</span>';
        $html .= '</div>';
    }
    $trail = (7 - (($lead + $days) % 7)) % 7;
    for ($i = 0; $i < $trail; $i++) $html .= '<div class="day void"></div>';
    return $html . '</div>';
}

/* ---------- simplified admin snapshot ---------- */
function admin_snapshot(PDO $pdo): array
{
    $today = date('Y-m-d 00:00:00');
    $cards = [];
    foreach ([
        'users' => 'SELECT COUNT(*) FROM users',
        'organizations' => 'SELECT COUNT(*) FROM organizations',
        'announcements' => 'SELECT COUNT(*) FROM announcements',
        'login_success' => "SELECT COUNT(*) FROM activity_log WHERE event_type = 'LOGIN_SUCCESS' AND created_at >= " . $pdo->quote($today),
        'login_failed' => "SELECT COUNT(*) FROM activity_log WHERE event_type = 'LOGIN_FAILED' AND created_at >= " . $pdo->quote($today),
        'locked_accounts' => "SELECT COUNT(*) FROM users WHERE locked_until > NOW()",
    ] as $key => $sql) {
        $cards[$key] = (int)$pdo->query($sql)->fetchColumn();
    }

    $events = $pdo->query(
        'SELECT id, event_type, username_typed, ip_address, details, created_at
         FROM activity_log ORDER BY id DESC LIMIT 40'
    )->fetchAll();

    $topIps = $pdo->query(
        "SELECT ip_address, COUNT(*) AS failures
         FROM activity_log
         WHERE event_type = 'LOGIN_FAILED' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
         GROUP BY ip_address ORDER BY failures DESC LIMIT 5"
    )->fetchAll();

    return ['cards' => $cards, 'events' => $events, 'top_ips' => $topIps];
}

function log_event_types(): array
{
    return [
        'REGISTERED', 'LOGIN_SUCCESS', 'LOGIN_FAILED', 'LOCKOUT_TIER_1', 'LOCKOUT_TIER_2',
        'LOCKOUT_TIER_3', 'CAPTCHA_FAILED', 'CSRF_REJECTED', 'PASSWORD_RESET',
        'PASSWORD_CHANGED', 'ADMIN_VIEWED_DASHBOARD', 'ADMIN_ACCESS_DENIED',
    ];
}
