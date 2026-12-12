<?php
/* =====================================================================
   Orgbit shared helpers.
   Loaded by bootstrap.php; safe to include through inc.php for old pages.
   ===================================================================== */

if (!defined('APP_NAME')) define('APP_NAME', 'Orgbit');
if (!defined('UPLOAD_DIR')) define('UPLOAD_DIR', __DIR__ . '/uploads/announcements/');
if (!defined('UPLOAD_URL')) define('UPLOAD_URL', 'uploads/announcements/');

/* ---------- output / flash / CSRF ---------- */
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* Orgbit star mark used throughout the new design. */
function orgbit_star(string $id = 'a'): string {
    $g = 'g' . preg_replace('/[^A-Za-z0-9]/', '', $id);
    return '<svg viewBox="0 0 100 100" aria-hidden="true">'
         . '<defs><linearGradient id="' . $g . '" x1="0" y1="0" x2="1" y2="1">'
         . '<stop offset="0" stop-color="#fff"/><stop offset=".5" stop-color="#555"/>'
         . '<stop offset="1" stop-color="#d8d8d8"/></linearGradient></defs>'
         . '<path d="M50 0C54 30 70 46 100 50 70 54 54 70 50 100 46 70 30 54 0 50 30 46 46 30 50 0Z"'
         . ' fill="#0a0a0a" stroke="url(#' . $g . ')" stroke-width="3"/></svg>';
}

function redirect(string $url): void { header('Location: ' . $url); exit; }

function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }

function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }

function flash_render(): string {
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as $f) {
        $out .= '<div class="flash ' . e($f[0]) . '">' . e($f[1]) . '</div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void {
    $ok = hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''));
    if (!$ok) {
        $typed = (string)($_POST['username'] ?? $_POST['id_number'] ?? $_POST['email'] ?? '');
        if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
            log_event($GLOBALS['pdo'], 'CSRF_REJECTED', $typed !== '' ? $typed : null, null, 'invalid CSRF token');
        }
        http_response_code(400);
        die('Invalid or expired form. Go back, refresh the page, and try again.');
    }
}

/* ---------- request / client ---------- */
function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }

function user_agent(): string { return $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'; }

function browser_label(): string {
    $ua = user_agent();
    foreach (['Edg/' => 'Edge', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'] as $needle => $name) {
        if (str_contains($ua, $needle)) return $name;
    }
    return 'Unknown';
}

function ph_time(?string $dt = null): string {
    $t = $dt ? strtotime($dt) : time();
    return date('Y-m-d H:i:s', $t) . ' PH time';
}

/* ---------- settings ---------- */
function setting(PDO $pdo, string $key, string $default = ''): string {
    static $cache = [];
    if (!array_key_exists($key, $cache)) {
        $s = $pdo->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ?');
        $s->execute([$key]);
        $v = $s->fetchColumn();
        $cache[$key] = ($v === false || $v === null) ? $default : (string)$v;
    }
    return $cache[$key];
}

function setting_int(PDO $pdo, string $key, int $default = 0): int { return (int)setting($pdo, $key, (string)$default); }

/* ---------- activity log ---------- */
function log_event(
    PDO $pdo,
    string $event_type,
    ?string $username_typed = null,
    ?int $user_id = null,
    ?string $details = null
): void {
    $s = $pdo->prepare(
        'INSERT INTO activity_log
         (event_type, username_typed, user_id, ip_address, user_agent, details, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $s->execute([
        $event_type,
        $username_typed !== null ? mb_substr($username_typed, 0, 100) : null,
        $user_id,
        mb_substr(client_ip(), 0, 45),
        mb_substr(user_agent(), 0, 255),
        $details !== null ? mb_substr($details, 0, 500) : null,
        date('Y-m-d H:i:s'),
    ]);
}

/* Compatibility alias for any older included page. */
function log_login(PDO $pdo, string $event, ?string $typed = null, ?int $uid = null, ?string $details = null): void {
    $map = [
        'success' => 'LOGIN_SUCCESS', 'failed_password' => 'LOGIN_FAILED',
        'unknown_user' => 'LOGIN_FAILED', 'account_locked' => 'LOCKOUT_TIER_1',
        'ip_blocked' => 'IP_BLOCKED', 'captcha_failed' => 'CAPTCHA_FAILED',
        'otp_sent' => 'OTP_SENT', 'otp_failed' => 'OTP_FAILED',
        'alert_sent' => 'ALERT_EMAIL_SENT', 'alert_failed' => 'ALERT_EMAIL_SENT',
    ];
    log_event($pdo, $map[$event] ?? strtoupper($event), $typed, $uid, $details);
}

/* ---------- IP blocking ---------- */
function is_ip_blocked(PDO $pdo): bool {
    $s = $pdo->prepare('SELECT 1 FROM ip_blocks WHERE ip_address = ? AND blocked_until > NOW() LIMIT 1');
    $s->execute([client_ip()]);
    return (bool)$s->fetchColumn();
}

function ip_block_seconds_left(PDO $pdo): int {
    $s = $pdo->prepare('SELECT TIMESTAMPDIFF(SECOND, NOW(), MAX(blocked_until)) FROM ip_blocks WHERE ip_address = ? AND blocked_until > NOW()');
    $s->execute([client_ip()]);
    return max(0, (int)$s->fetchColumn());
}

function record_ip_failure(PDO $pdo, string $typed): void {
    if (is_ip_blocked($pdo)) return;
    $threshold = setting_int($pdo, 'ip_block_failures', 17);
    $window = setting_int($pdo, 'ip_block_window_minutes', 10);
    $duration = setting_int($pdo, 'ip_block_duration_minutes', 10);

    $s = $pdo->prepare(
        'SELECT COUNT(*) FROM activity_log
         WHERE ip_address = ? AND event_type = \'LOGIN_FAILED\'
           AND created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)'
    );
    $s->execute([client_ip(), $window]);
    $count = (int)$s->fetchColumn();

    if ($count >= $threshold) {
        $q = $pdo->prepare(
            'INSERT INTO ip_blocks (ip_address, failures, blocked_until) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))'
        );
        $q->execute([client_ip(), $count, $duration]);
        log_event($pdo, 'IP_BLOCKED', $typed !== '' ? $typed : null, null, "$count failures in $window minutes; blocked $duration minutes");
    }
}

/* ---------- lockout tiers ---------- */
function tier_for_attempts(int $attempts): int {
    if ($attempts >= 9) return 3;
    if ($attempts >= 6) return 2;
    if ($attempts >= 3) return 1;
    return 0;
}

function tier_seconds(PDO $pdo, int $tier): int {
    return setting_int($pdo, 'lockout_tier_' . $tier . '_seconds', [0 => 0, 1 => 21, 2 => 42, 3 => 84][$tier] ?? 0);
}

function reset_login_failures(PDO $pdo, int $uid): void {
    $pdo->prepare(
        'UPDATE users SET failed_attempts = 0, locked_until = NULL, alerted_tier = 0 WHERE id = ?'
    )->execute([$uid]);
}

/*
 * Records a failed credential check. Alerts are sent only for a real account,
 * never for a username that does not exist.
 */
function record_login_failure(PDO $pdo, ?array $user, string $typed, string $kind = 'password'): array {
    log_event($pdo, 'LOGIN_FAILED', $typed !== '' ? $typed : null, $user ? (int)$user['id'] : null, "$kind failure");
    record_ip_failure($pdo, $typed);

    if (!$user) return [0, 0];

    $uid = (int)$user['id'];
    $attempts = (int)$user['failed_attempts'] + 1;
    $tier = tier_for_attempts($attempts);
    $seconds = 0;

    if ($tier > 0) {
        $seconds = tier_seconds($pdo, $tier);
        $pdo->prepare(
            'UPDATE users SET failed_attempts = ?, locked_until = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id = ?'
        )->execute([$attempts, $seconds, $uid]);
        log_event($pdo, 'LOCKOUT_TIER_' . $tier, $typed, $uid, "$attempts failed attempts; locked $seconds seconds");

        if ($tier > (int)($user['alerted_tier'] ?? 0) && function_exists('send_tier_alert')) {
            send_tier_alert($pdo, $user, $tier, $attempts, $kind);
            $pdo->prepare('UPDATE users SET alerted_tier = ? WHERE id = ?')->execute([$tier, $uid]);
        }
    } else {
        $pdo->prepare('UPDATE users SET failed_attempts = ? WHERE id = ?')->execute([$attempts, $uid]);
    }
    return [$seconds, $tier];
}

/* ---------- CAPTCHA ---------- */
function captcha_verify(string $code): bool {
    $code = strtoupper(trim($code));
    $hash = (string)($_SESSION['captcha_hash'] ?? '');
    unset($_SESSION['captcha_hash']);
    return $hash !== '' && $code !== '' && password_verify($code, $hash);
}

/* ---------- validation ---------- */
function valid_id_number(string $v): bool { return (bool)preg_match('/^\d{3,4}-\d{5}$/', trim($v)); }

function normalize_email(string $v): string { return mb_strtolower(trim($v)); }

function valid_email(string $v): bool {
    $v = trim($v);
    return mb_strlen($v) <= 100 && filter_var($v, FILTER_VALIDATE_EMAIL) !== false;
}

function valid_username(string $v): bool { return (bool)preg_match('/^[A-Za-z]{6,20}$/D', $v); }

function username_available(PDO $pdo, string $username, int $excludeId = 0): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?');
    $s->execute([$username, $excludeId]);
    return (int)$s->fetchColumn() === 0;
}

function email_available(PDO $pdo, string $email, int $excludeId = 0): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?');
    $s->execute([normalize_email($email), $excludeId]);
    return (int)$s->fetchColumn() === 0;
}

function id_available(PDO $pdo, string $idNumber): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id_number = ?');
    $s->execute([trim($idNumber)]);
    return (int)$s->fetchColumn() === 0;
}

function valid_name(string $v, int $max = 29): bool {
    $v = trim($v);
    $len = mb_strlen($v);
    if ($len < 2 || $len > $max) return false;
    if (!preg_match('/^\p{L}+(?: \p{L}+)*$/u', $v)) return false;
    if ($v === mb_strtoupper($v)) return false;
    if (preg_match('/(\p{L})\1\1/iu', $v)) return false;
    foreach (explode(' ', $v) as $word) {
        $first = mb_substr($word, 0, 1);
        $rest = mb_substr($word, 1);
        if ($first !== mb_strtoupper($first) || $rest !== mb_strtolower($rest)) return false;
    }
    return true;
}

function normalize_name(string $v): string {
    return trim(preg_replace('/\s+/u', ' ', $v));
}

/* Returns the value to save, or null when the selection/value is invalid. */
function validate_extension(string $selection, string $other, int $max = 29): ?string {
    $selection = trim($selection);
    $other = trim($other);
    if ($selection === '') return null;
    if ($selection === 'Jr.' || $selection === 'Sr.') return $selection;
    if ($selection !== 'Other') return null;
    if ($other === '' || mb_strlen($other) > $max) return null;
    if (!preg_match('/^[\p{L}.]+(?: [\p{L}.]+)*$/u', $other)) return null;
    return $other;
}

function country_options(): array {
    return [
        'Philippines', 'Australia', 'Canada', 'China', 'India', 'Indonesia',
        'Japan', 'Malaysia', 'New Zealand', 'Singapore', 'South Korea',
        'Thailand', 'United Arab Emirates', 'United Kingdom', 'United States', 'Vietnam',
    ];
}

function valid_country(string $v): bool { return in_array($v, country_options(), true); }

function calculate_age(string $birthdate): ?int {
    $d = DateTime::createFromFormat('!Y-m-d', $birthdate);
    $errors = DateTime::getLastErrors();
    if (!$d || ($errors && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) return null;
    return $d->diff(new DateTime('today'))->y;
}

function valid_birthdate(string $v, int $minAge = 18): bool {
    $age = calculate_age($v);
    return $age !== null && $age >= $minAge && $age <= 120;
}

function password_strength(string $pw): string {
    $len = strlen($pw);
    if ($len < 9 || $len > 64) return 'Weak';
    if (preg_match('/^(?:password|123456|qwerty|admin|letmein)/i', $pw)) return 'Weak';

    $hasLower  = (bool)preg_match('/[a-z]/', $pw);
    $hasUpper  = (bool)preg_match('/[A-Z]/', $pw);
    $hasNumber = (bool)preg_match('/\d/', $pw);
    $hasSymbol = (bool)preg_match('/[^A-Za-z0-9]/', $pw);

    /* A normal password needs every character class, not just two of them. */
    if (!$hasLower || !$hasUpper || !$hasNumber || !$hasSymbol) return 'Weak';

    $score = 4;
    if ($len >= 12) $score++;
    if (preg_match('/(.)\1\1/', $pw)) $score--;
    if ($score >= 5 && $len >= 12) return 'Strong';
    return 'Medium';
}

function valid_password(string $pw): bool {
    return strlen($pw) >= 9 && strlen($pw) <= 64 && password_strength($pw) !== 'Weak';
}

function valid_auth_answer(string $v): bool {
    $v = trim($v);
    $len = mb_strlen($v);
    return $len >= 2 && $len <= 50 && (bool)preg_match('/^[\p{L} ]+$/u', $v) && !preg_match('/  /', $v);
}

function auth_answer_hash(string $v): string { return password_hash(mb_strtolower(trim($v)), PASSWORD_DEFAULT); }

function verify_auth_answer(string $v, string $hash): bool { return password_verify(mb_strtolower(trim($v)), $hash); }

/* ---------- AES-256 with random IV ---------- */
function aes_encrypt(string $plain): array {
    $key = base64_decode((string)(SECRETS['aes_key'] ?? ''), true);
    if ($key === false || strlen($key) !== 32) throw new RuntimeException('AES key is not valid.');
    $iv = random_bytes(16);
    $ct = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    if ($ct === false) throw new RuntimeException('Encryption failed.');
    return ['iv' => base64_encode($iv), 'ciphertext' => base64_encode($ct)];
}

function aes_decrypt(string $ivB64, string $ctB64): string {
    $key = base64_decode((string)(SECRETS['aes_key'] ?? ''), true);
    $iv = base64_decode($ivB64, true);
    $ct = base64_decode($ctB64, true);
    if ($key === false || $iv === false || $ct === false) return '';
    $plain = openssl_decrypt($ct, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return $plain === false ? '' : $plain;
}

function save_user_secret(PDO $pdo, int $uid, string $field, string $plain): void {
    $enc = aes_encrypt($plain);
    $s = $pdo->prepare(
        'INSERT INTO user_secrets (user_id, field_name, iv, ciphertext) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE iv = VALUES(iv), ciphertext = VALUES(ciphertext)'
    );
    $s->execute([$uid, $field, $enc['iv'], $enc['ciphertext']]);
}

function read_user_secret(PDO $pdo, int $uid, string $field): string {
    $s = $pdo->prepare('SELECT iv, ciphertext FROM user_secrets WHERE user_id = ? AND field_name = ?');
    $s->execute([$uid, $field]);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    return $row ? aes_decrypt($row['iv'], $row['ciphertext']) : '';
}

/* Choose which saved-answer column belongs to a question code. New accounts
   store their chosen question order; older accounts keep the fixed Q2/Q5/Q7 layout. */
function auth_question_columns(PDO $pdo, ?int $uid): array {
    $legacy = ['Q2' => 'auth_q2_hash', 'Q5' => 'auth_q5_hash', 'Q7' => 'auth_q7_hash'];
    if ($uid === null) return $legacy;
    $saved = json_decode(read_user_secret($pdo, $uid, 'auth_question_codes'), true);
    if (!is_array($saved) || count($saved) !== 3) return $legacy;
    $slots = array_values($legacy);
    $map = [];
    foreach ($saved as $i => $code) {
        if (isset($slots[$i]) && is_string($code)) $map[$code] = $slots[$i];
    }
    return $map ?: $legacy;
}

/* ---------- OTP ---------- */
function otp_token(): string {
    if (empty($_SESSION['otp_token'])) $_SESSION['otp_token'] = bin2hex(random_bytes(32));
    return (string)$_SESSION['otp_token'];
}

function begin_otp_session(?int $uid, string $email, string $purpose, array $extra = []): void {
    session_regenerate_id(true);
    $_SESSION['pending_otp'] = [
        'user_id' => $uid,
        'email' => $email,
        'purpose' => $purpose,
        'token' => otp_token(),
        'question_code' => $extra['question_code'] ?? null,
        'question_codes' => $extra['question_codes'] ?? (isset($extra['question_code']) ? [$extra['question_code']] : []),
    ];
    $_SESSION['last_activity'] = time();
}

function has_pending_otp(): bool {
    return !empty($_SESSION['pending_otp']['token']) && !empty($_SESSION['pending_otp']['purpose']);
}

function clear_otp_session(): void {
    unset($_SESSION['pending_otp'], $_SESSION['otp_token'], $_SESSION['reset_user_id'], $_SESSION['reset_token']);
}

function issue_otp(PDO $pdo, ?int $uid, string $purpose, string $token): string {
    $pdo->prepare(
        'UPDATE otp_codes SET cancelled_at = NOW()
         WHERE session_token = ? AND purpose = ? AND used_at IS NULL AND cancelled_at IS NULL'
    )->execute([$token, $purpose]);

    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expiry = setting_int($pdo, 'otp_expiry_seconds', 180);
    $s = $pdo->prepare(
        'INSERT INTO otp_codes (user_id, session_token, purpose, code_hash, expires_at, attempts)
         VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND), 0)'
    );
    $s->execute([$uid, $token, $purpose, password_hash($code, PASSWORD_BCRYPT, ['cost' => 6]), $expiry]);
    return $code;
}

function current_otp(PDO $pdo, string $token, string $purpose): ?array {
    $s = $pdo->prepare(
        'SELECT id, code_hash, attempts, expires_at, used_at, cancelled_at,
                TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS seconds_left
         FROM otp_codes
         WHERE session_token = ? AND purpose = ?
         ORDER BY id DESC LIMIT 1'
    );
    $s->execute([$token, $purpose]);
    $row = $s->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function otp_resend_status(PDO $pdo, string $token, string $purpose): array {
    $cooldown = setting_int($pdo, 'otp_resend_cooldown_seconds', 60);
    $limit = setting_int($pdo, 'otp_resend_limit_15m', 3);

    $s = $pdo->prepare(
        'SELECT COUNT(*) FROM otp_resends
         WHERE session_token = ? AND purpose = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
    );
    $s->execute([$token, $purpose]);
    $used = (int)$s->fetchColumn();

    /* The original OTP delivery also starts the 60-second cooldown. */
    $elapsed = 1000000;
    $initial = $pdo->prepare(
        'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) FROM otp_codes
         WHERE session_token = ? AND purpose = ? ORDER BY id DESC LIMIT 1'
    );
    $initial->execute([$token, $purpose]);
    $first = (int)($initial->fetchColumn() ?: 0);
    $elapsed = min($elapsed, $first);

    $q = $pdo->prepare(
        'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed
         FROM otp_resends WHERE session_token = ? AND purpose = ? ORDER BY id DESC LIMIT 1'
    );
    $q->execute([$token, $purpose]);
    $last = $q->fetchColumn();
    if ($last !== false) $elapsed = min($elapsed, (int)$last);
    if ($elapsed > 1000000) $elapsed = 0;

    return [
        'wait' => max(0, $cooldown - $elapsed),
        'remaining' => max(0, $limit - $used),
    ];
}

function record_otp_resend(PDO $pdo, ?int $uid, string $purpose, string $token): void {
    $s = $pdo->prepare(
        'INSERT INTO otp_resends (user_id, session_token, purpose, ip_address) VALUES (?, ?, ?, ?)'
    );
    $s->execute([$uid, $token, $purpose, client_ip()]);
}

function cancel_otp(PDO $pdo, string $token, string $purpose): void {
    $pdo->prepare(
        'UPDATE otp_codes SET cancelled_at = NOW() WHERE session_token = ? AND purpose = ? AND used_at IS NULL'
    )->execute([$token, $purpose]);
}

function consume_otp(PDO $pdo, int $id): void {
    $pdo->prepare('UPDATE otp_codes SET used_at = NOW() WHERE id = ?')->execute([$id]);
}

/* ---------- sessions ---------- */
function complete_login(PDO $pdo, array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['last_activity'] = time();
    clear_otp_session();
    reset_login_failures($pdo, (int)$user['id']);
    log_event($pdo, 'LOGIN_SUCCESS', (string)$user['username'], (int)$user['id'], 'OTP verified');
}

function require_login(PDO $pdo): array {
    if (empty($_SESSION['user_id'])) redirect(LOGIN_PAGE);
    $s = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $s->execute([(int)$_SESSION['user_id']]);
    $u = $s->fetch(PDO::FETCH_ASSOC);
    if (!$u || empty($u['is_active'])) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        redirect(LOGIN_PAGE);
    }
    $_SESSION['username'] = $u['username'];
    $_SESSION['last_activity'] = time();
    return $u;
}

function require_admin(PDO $pdo): array {
    $me = require_login($pdo);
    if (empty($me['is_admin'])) {
        log_event($pdo, 'ADMIN_ACCESS_DENIED', $me['username'], (int)$me['id'], 'non-admin attempted admin dashboard');
        page_start('Access denied', 'logged_in', $me);
        echo '<section class="panel access-denied"><h1>Access denied</h1>';
        echo '<p>You do not have permission to view this page.</p>';
        echo '<p><a class="btn ghost" href="Dashboard.php">Back to dashboard</a></p></section>';
        page_end();
        exit;
    }
    return $me;
}

/* ---------- layout (Orgbit shell) ---------- */
function page_start(string $title, string $state = 'visitor', ?array $me = null, string $active = ''): void {
    $css = @filemtime(__DIR__ . '/app.css');
    $js = @filemtime(__DIR__ . '/app.js');
    $loggedIn = $state === 'logged_in';

    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . e(APP_NAME . ' – ' . $title) . '</title>'
       . '<meta name="csrf-token" content="' . e(csrf_token()) . '">'
       . '<link rel="preconnect" href="https://fonts.googleapis.com">'
       . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
       . '<link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700&display=swap" rel="stylesheet">'
       . '<link rel="stylesheet" href="app.css?v=' . (int)$css . '">'
       . '<script src="app.js?v=' . (int)$js . '" defer></script></head>'
       . '<body class="' . ($loggedIn ? 'app' : 'auth-page') . '" data-state="' . e($state) . '">';

    if ($loggedIn) {
        $nav = [
            ['Organizations.php', 'orgs', 'Organizations', 'members'],
            ['Events.php', 'events', 'Events', 'calendar'],
            ['Announcements.php', 'news', 'Announcements', 'megaphone'],
            ['Activities.php', 'activity', 'Activities', 'pulse'],
            ['profile.php', 'profile', 'Profile', 'user'],
        ];
        if (!empty($me['is_admin'])) $nav[] = ['admin.php', 'admin', 'Security', 'pulse'];

        echo '<header class="topbar">'
           . '<button class="iconbtn" id="sideToggle" aria-label="Toggle menu">☰</button>'
           . '<a class="logo" href="Dashboard.php"><span class="dot"></span>' . e(APP_NAME) . '</a>'
           . '<span class="tspace"></span>'
           . '<div class="menu"><button class="me" data-drop aria-label="Account">'
           . e(initial($me['username'] ?? '?')) . '</button>'
           . '<div class="drop"><p class="who"><b>' . e($me['username'] ?? '')
           . '</b><small>' . e($me['email'] ?? '') . '</small></p>'
           . '<a href="profile.php">Profile</a><a href="logout.php">Sign out</a></div></div>'
           . '</header>';

        echo '<aside class="side" id="side">'
           . '<a href="Dashboard.php"' . ($active === 'dashboard' ? ' class="on"' : '') . '><span class="ini">⌂</span>Dashboard</a>';
        foreach ($nav as $n) {
            echo '<a href="' . e($n[0]) . '"' . ($active === $n[1] ? ' class="on"' : '') . '>'
               . '<span class="ini">' . icon($n[3]) . '</span>' . e($n[2]) . '</a>';
        }
        echo '<h4>Session</h4>'
           . '<a href="logout.php"><span class="ini">' . icon('logout') . '</span>Sign out</a>'
           . '</aside>';

        echo '<dialog class="idle-dialog" id="idleDialog"><h2>Still there?</h2>'
           . '<p>You will be signed out in one minute because of inactivity.</p>'
           . '<div class="row"><button type="button" class="btn btn-light btn-sm" data-idle-stay>Stay signed in</button>'
           . '<a class="btn btn-dark btn-sm" href="logout.php">Log out now</a></div></dialog>';
    }

    echo '<main class="' . ($loggedIn ? 'content' : 'auth-main') . '">';
}

function page_end(): void {
    echo '</main>';
    echo '<footer class="site-footer">&copy; ' . date('Y') . ' ' . e(APP_NAME)
       . '. All rights reserved.</footer></body></html>';
}

/* Existing app pages use these two wrappers. */
function layout_start(array $me, string $title, string $active, string $sub = ''): void {
    page_start($title, 'logged_in', $me, $active);
    echo '<div class="pagebar"><div class="page-title"><h1 class="grad">' . e($title) . '</h1>'
       . ($sub !== '' ? '<p class="sub">' . e($sub) . '</p>' : '') . '</div></div>';
    echo flash_render();
}

function layout_end(): void { page_end(); }

function field_error(array $errors, string $field): string {
    return !empty($errors[$field]) ? '<p class="field-error">' . e($errors[$field]) . '</p>' : '';
}

function required_label(string $for, string $text, string $mode = 'required'): string {
    $mark = $mode === 'optional'
        ? '<span class="optional">optional</span>'
        : '<span class="required">*</span>';
    return '<label for="' . e($for) . '">' . e($text) . ' ' . $mark . '</label>';
}

/* ---------- legacy helpers used by organization/event pages ---------- */
function initial(string $name): string {
    return function_exists('mb_substr') ? mb_strtoupper(mb_substr($name, 0, 1)) : strtoupper(substr($name, 0, 1));
}

function org_initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $a = initial($parts[0] ?? '?');
    $b = isset($parts[1]) ? initial($parts[1]) : '';
    return $a . $b;
}

function time_ago(string $dt): string {
    $t = strtotime($dt);
    $d = time() - $t;
    if ($d < 60) return 'just now';
    if ($d < 3600) return floor($d / 60) . ' min ago';
    if ($d < 86400) return floor($d / 3600) . ' hr ago';
    if ($d < 604800) { $n = (int)floor($d / 86400); return $n . ' day' . ($n > 1 ? 's' : '') . ' ago'; }
    return date('M j, Y', $t);
}

function get_member(PDO $pdo, int $org, int $uid) {
    $s = $pdo->prepare(
        'SELECT m.*, o.name, o.description, o.code, o.owner_id
         FROM organization_members m JOIN organizations o ON o.id = m.org_id
         WHERE m.org_id = ? AND m.user_id = ?'
    );
    $s->execute([$org, $uid]);
    return $s->fetch(PDO::FETCH_ASSOC);
}

function can($m, string $perm): bool {
    if (!$m) return false;
    if ($m['role'] === 'owner') return true;
    return !empty($m['can_' . $perm]);
}

function is_owner($m): bool { return $m && $m['role'] === 'owner'; }

function role_label($m): string {
    if ($m['role'] === 'owner') return 'Owner';
    return (!empty($m['can_announce']) || !empty($m['can_events']) || !empty($m['can_members'])) ? 'Officer' : 'Member';
}

function role_pill($m): string {
    return '<span class="pill' . ($m['role'] === 'owner' ? ' owner' : '') . '">' . e(role_label($m)) . '</span>';
}

function log_activity(PDO $pdo, int $org, int $uid, string $text): void {
    $pdo->prepare('INSERT INTO activities (org_id, user_id, action, created_at) VALUES (?, ?, ?, ?)')
        ->execute([$org, $uid, mb_substr($text, 0, 255), date('Y-m-d H:i:s')]);
}

function make_code(PDO $pdo): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $code = '';
        for ($i = 0; $i < 6; $i++) $code .= $chars[random_int(0, strlen($chars) - 1)];
        $s = $pdo->prepare('SELECT 1 FROM organizations WHERE code = ?');
        $s->execute([$code]);
    } while ($s->fetchColumn());
    return $code;
}

function my_orgs(PDO $pdo, int $uid, int $limit = 0): array {
    $sql = "SELECT o.*, m.role, m.can_announce, m.can_events, m.can_members,
                   (SELECT COUNT(*) FROM organization_members x WHERE x.org_id = o.id) AS member_count
            FROM organization_members m JOIN organizations o ON o.id = m.org_id
            WHERE m.user_id = ? ORDER BY o.created_at DESC";
    if ($limit > 0) $sql .= ' LIMIT ' . (int)$limit;
    $s = $pdo->prepare($sql);
    $s->execute([$uid]);
    return $s->fetchAll(PDO::FETCH_ASSOC);
}

function upcoming_events(PDO $pdo, int $uid, int $limit = 5): array {
    $s = $pdo->prepare(
        "SELECT e.*, o.name AS org_name FROM events e
         JOIN organization_members m ON m.org_id = e.org_id AND m.user_id = ?
         JOIN organizations o ON o.id = e.org_id
         WHERE e.starts_at >= ? ORDER BY e.starts_at ASC LIMIT " . (int)$limit
    );
    $s->execute([$uid, date('Y-m-d H:i:s')]);
    return $s->fetchAll(PDO::FETCH_ASSOC);
}

function count_upcoming(PDO $pdo, int $uid): int {
    $s = $pdo->prepare(
        'SELECT COUNT(*) FROM events e JOIN organization_members m ON m.org_id = e.org_id AND m.user_id = ?
         WHERE e.starts_at >= ?'
    );
    $s->execute([$uid, date('Y-m-d H:i:s')]);
    return (int)$s->fetchColumn();
}

function events_in_month(PDO $pdo, int $uid, int $y, int $mo, int $orgId = 0): array {
    $start = sprintf('%04d-%02d-01 00:00:00', $y, $mo);
    $end = date('Y-m-d 00:00:00', strtotime('+1 month', strtotime($start)));
    $sql = "SELECT e.*, o.name AS org_name FROM events e
            JOIN organization_members m ON m.org_id = e.org_id AND m.user_id = ?
            JOIN organizations o ON o.id = e.org_id
            WHERE e.starts_at >= ? AND e.starts_at < ?";
    $args = [$uid, $start, $end];
    if ($orgId > 0) { $sql .= ' AND e.org_id = ?'; $args[] = $orgId; }
    $sql .= ' ORDER BY e.starts_at ASC';
    $s = $pdo->prepare($sql);
    $s->execute($args);
    return $s->fetchAll(PDO::FETCH_ASSOC);
}

function recent_announcements(PDO $pdo, int $uid, int $limit = 5, string $since = ''): array {
    $sql = "SELECT a.*, o.name AS org_name, u.username AS author
            FROM announcements a
            JOIN organization_members m ON m.org_id = a.org_id AND m.user_id = ?
            JOIN organizations o ON o.id = a.org_id
            LEFT JOIN users u ON u.id = a.author_id";
    $args = [$uid];
    if ($since !== '') { $sql .= ' WHERE a.created_at >= ?'; $args[] = $since; }
    $sql .= ' ORDER BY a.created_at DESC LIMIT ' . (int)$limit;
    $s = $pdo->prepare($sql);
    $s->execute($args);
    return $s->fetchAll(PDO::FETCH_ASSOC);
}

function recent_activities(PDO $pdo, int $uid, int $limit = 6, string $since = ''): array {
    $sql = "SELECT x.*, o.name AS org_name, u.username
            FROM activities x
            JOIN organization_members m ON m.org_id = x.org_id AND m.user_id = ?
            JOIN organizations o ON o.id = x.org_id
            LEFT JOIN users u ON u.id = x.user_id";
    $args = [$uid];
    if ($since !== '') { $sql .= ' WHERE x.created_at >= ?'; $args[] = $since; }
    $sql .= ' ORDER BY x.created_at DESC LIMIT ' . (int)$limit;
    $s = $pdo->prepare($sql);
    $s->execute($args);
    return $s->fetchAll(PDO::FETCH_ASSOC);
}

function save_image(array $f) {
    if (!isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('The image could not be uploaded (code ' . (int)$f['error'] . ').');
    if ($f['size'] > 5 * 1024 * 1024) throw new RuntimeException('Image is too large. The limit is 5 MB.');
    $info = @getimagesize($f['tmp_name']);
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    if (!$info || !isset($types[$info['mime']])) throw new RuntimeException('Only JPG, PNG, GIF or WEBP images are allowed.');
    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) throw new RuntimeException('Could not create the uploads folder.');
    $name = bin2hex(random_bytes(12)) . '.' . $types[$info['mime']];
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . $name)) throw new RuntimeException('Could not save the image.');
    return $name;
}

function delete_image(?string $name): void {
    if ($name && preg_match('/^[a-f0-9]{24}\.(jpg|png|gif|webp)$/', $name) && is_file(UPLOAD_DIR . $name)) @unlink(UPLOAD_DIR . $name);
}

function campus_mark(string $id): string {
    return <<<SVG
<svg class="cc-mark" viewBox="0 0 120 120" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Orgbit">
  <defs>
    <linearGradient id="ring-$id" x1="0" y1="0" x2="1" y2="1">
      <stop class="mark-ring-a" offset="0%"/><stop class="mark-ring-b" offset="42%"/><stop class="mark-ring-c" offset="100%"/>
    </linearGradient>
    <linearGradient id="cap-$id" x1="0" y1="0" x2="0" y2="1">
      <stop class="mark-cap-a" offset="0%"/><stop class="mark-cap-b" offset="100%"/>
    </linearGradient>
  </defs>
  <path class="mark-ring" d="M60 4 108 30 V 76 L60 116 12 76 V 30 Z" fill="url(#ring-$id)"/>
  <path class="mark-inner" d="M60 15 98 36 V 71 L60 104 22 71 V 36 Z"/>
  <path class="mark-cap" d="M60 34 92 47 60 60 28 47 Z" fill="url(#cap-$id)"/>
  <path class="mark-stroke" d="M39 52.5 V 66 c0 5.2 9.4 8.8 21 8.8 S 81 71.2 81 66 V 52.5" fill="none" stroke-width="5" stroke-linecap="round"/>
  <path class="mark-accent-stroke" d="M92 47 V 62" fill="none" stroke-width="3" stroke-linecap="round"/>
  <circle class="mark-accent-fill" cx="92" cy="66" r="4"/>
  <g class="mark-line" stroke-width="2.2" stroke-linecap="round" opacity="0.95"><path d="M45 83 L 60 92 L 75 83"/></g>
  <circle class="mark-accent-fill" cx="45" cy="83" r="4.4"/><circle class="mark-line-fill" cx="60" cy="92" r="5"/><circle class="mark-accent-fill" cx="75" cy="83" r="4.4"/>
</svg>
SVG;
}

/* Small badge glyphs used by the original artwork tiles. */
function badge_members(): string {
    return '<svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.2"/>'
         . '<path d="M3 19c0-3.2 2.7-5 6-5s6 1.8 6 5"/>'
         . '<path d="M16 6.2a3 3 0 0 1 0 5.6"/>'
         . '<path d="M17.5 14.4c2.1.6 3.5 2.1 3.5 4.6"/></svg>';
}
function badge_calendar(): string {
    return '<svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/>'
         . '<path d="M3.5 10h17"/><path d="M8 3v4M16 3v4"/><path d="M8 14h3"/></svg>';
}
function badge_chat(): string {
    return '<svg viewBox="0 0 24 24"><path d="M20 12.5c0 3.6-3.6 6.5-8 6.5-1 0-2-.15-2.9-.43'
         . 'L4 20l1.4-3.4C4.2 15.4 3.5 14 3.5 12.5 3.5 8.9 7.1 6 11.5 6S20 8.9 20 12.5Z"/></svg>';
}
function badge_cap(): string {
    return '<svg viewBox="0 0 24 24"><path d="M2.5 9 12 5l9.5 4L12 13 2.5 9Z"/>'
         . '<path d="M6.5 11v4.2c0 1.4 2.5 2.6 5.5 2.6s5.5-1.2 5.5-2.6V11"/></svg>';
}
function badge_network(): string {
    return '<svg viewBox="0 0 24 24"><circle cx="12" cy="5" r="2.4"/><circle cx="5" cy="17" r="2.4"/>'
         . '<circle cx="19" cy="17" r="2.4"/><path d="M10.6 7 6.4 14.8"/><path d="M13.4 7l4.2 7.8"/>'
         . '<path d="M7.4 17h9.2"/></svg>';
}

/* Split-screen artwork from the Orgbit design, built without inline styles. */
function auth_art_side(string $id = 'login'): string {
    $icons = [
        'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.9 1.9 0 0 0 3.4 0',
        'M7 3v4M17 3v4M4 9h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z',
        'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM8 12.5l2.8 2.8L16 9.5',
        'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21v-1a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v1M17 4a4 4 0 0 1 0 7M22 21v-1a6 6 0 0 0-4-5.6',
        'M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z',
        'M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.5A8 8 0 1 1 21 12z',
    ];
    $h = '<section class="art-side" aria-hidden="true">'
       . '<a class="logo" href="index.php" tabindex="-1"><span class="dot"></span>' . e(APP_NAME) . '</a>'
       . '<div class="art-stage"><div class="bigstar">' . orgbit_star('stage-' . $id) . '</div>';
    foreach ($icons as $i => $path) {
        $h .= '<div class="fi fi' . ($i + 1) . '" data-depth="' . (25 + $i * 6) . '">'
            . '<svg viewBox="0 0 24 24"><path d="' . $path . '"/></svg></div>';
    }
    return $h . '</div><div class="art-caption"><strong>Everything your<br><span>organization needs.</span></strong>'
        . '<p>Announcements, events and people in one shared space.</p></div></section>';
}

function auth_brand(string $id = 'brand'): string {
    return '<div class="brand"><div class="brand-mark">' . orgbit_star('brand-' . $id)
         . '</div><div class="wordmark">' . e(APP_NAME) . '</div></div>';
}

function password_toggle_button(string $targetId): string {
    return '<button type="button" class="password-toggle" data-toggle-password'
         . ' data-password-target="' . e($targetId) . '" aria-label="Show password"'
         . ' aria-pressed="false" title="Show password">'
         . '<svg class="eye-icon" viewBox="0 0 24 24" aria-hidden="true">'
         . '<g class="eye-open">'
         . '<path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12Z"/>'
         . '<circle cx="12" cy="12" r="2.8"/>'
         . '</g>'
         . '<g class="eye-off">'
         . '<path d="M10.6 6.1A11.6 11.6 0 0 1 12 6c6 0 10 6 10 6a17.8 17.8 0 0 1-3.1 3.9"/>'
         . '<path d="M6.3 8.1C3.7 9.8 2 12 2 12s4 6 10 6c1.6 0 3.1-.4 4.4-1.1"/>'
         . '<path d="M9.7 9.7a3.2 3.2 0 0 0 4.6 4.6"/>'
         . '<path d="M3 3 21 21"/>'
         . '</g>'
         . '</svg></button>';
}

function icon(string $n): string {
    static $p = [
        'home' => '<path d="M3 11 12 4l9 7"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'members' => '<circle cx="9" cy="8" r="3.2"/><path d="M3 19c0-3.2 2.7-5 6-5s6 1.8 6 5"/><path d="M16 6.2a3 3 0 0 1 0 5.6"/><path d="M17.5 14.4c2.1.6 3.5 2.1 3.5 4.6"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17"/><path d="M8 3v4M16 3v4"/><path d="M8 14h3"/>',
        'megaphone' => '<path d="M3 11v2a1 1 0 0 0 1 1h2l8 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M17.5 9a4 4 0 0 1 0 6"/>',
        'pulse' => '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
        'user' => '<circle cx="12" cy="8" r="3.6"/><path d="M5 20c0-3.6 3-6 7-6s7 2.4 7 6"/>',
        'logout' => '<path d="M9 4H5v16h4"/><path d="M16 8l4 4-4 4"/><path d="M20 12H9"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
}

function org_card(array $o): string {
    $h = '<a class="organization" href="Organization.php?id=' . (int)$o['id'] . '">';
    $h .= '<div class="org-banner b' . ((int)$o['id'] % 4) . '"><div class="org-logo">' . e(org_initials($o['name'])) . '</div></div>';
    $h .= '<div class="org-content"><h3>' . e($o['name']) . '</h3><p>' . e($o['description'] !== '' ? $o['description'] : 'No description yet.') . '</p>';
    $h .= '<div class="org-footer">' . role_pill($o) . '<span>' . (int)$o['member_count'] . ' member' . ((int)$o['member_count'] === 1 ? '' : 's') . '</span></div></div></a>';
    return $h;
}

function event_item(array $ev, bool $showOrg = false, string $actions = ''): string {
    $t = strtotime($ev['starts_at']);
    $when = date('D, g:i A', $t);
    if (!empty($ev['ends_at'])) {
        $te = strtotime($ev['ends_at']);
        $when .= ' to ' . (date('Y-m-d', $te) === date('Y-m-d', $t) ? date('g:i A', $te) : date('M j, g:i A', $te));
    }
    $meta = [$when];
    if ($showOrg && !empty($ev['org_name'])) $meta[] = $ev['org_name'];
    if (!empty($ev['location'])) $meta[] = $ev['location'];
    $h = '<div class="event"><div class="date-box"><strong>' . date('j', $t) . '</strong><small>' . date('M', $t) . '</small></div><div class="info">';
    $h .= '<h3>' . e($ev['title']) . ' <span class="pill ' . e($ev['type']) . '">' . ($ev['type'] === 'meeting' ? 'Meeting' : 'Event') . '</span></h3>';
    $h .= '<p>' . e(implode(' - ', $meta)) . '</p>';
    if (!empty($ev['meeting_link'])) $h .= '<p><a href="' . e($ev['meeting_link']) . '" target="_blank" rel="noopener noreferrer">Join meeting link</a></p>';
    if (!empty($ev['description'])) $h .= '<p class="desc">' . e($ev['description']) . '</p>';
    return $h . '</div>' . $actions . '</div>';
}

function parse_month($s): array {
    if (is_string($s) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $s, $m)) return [(int)$m[1], (int)$m[2]];
    return [(int)date('Y'), (int)date('n')];
}

function render_calendar(array $events, int $y, int $mo, string $base): string {
    $first = mktime(0, 0, 0, $mo, 1, $y);
    $days = (int)date('t', $first);
    $lead = (int)date('w', $first);
    $prev = date('Y-m', strtotime('-1 month', $first));
    $next = date('Y-m', strtotime('+1 month', $first));
    $by = [];
    foreach ($events as $ev) $by[(int)date('j', strtotime($ev['starts_at']))][] = $ev;
    $isThisMonth = (date('Y-n') === $y . '-' . $mo);
    $today = (int)date('j');
    $h = '<div class="cal-head"><a class="btn ghost sm" href="' . e($base . 'm=' . $prev) . '">Previous</a>'
       . '<h2>' . date('F Y', $first) . '</h2>'
       . '<a class="btn ghost sm" href="' . e($base . 'm=' . $next) . '">Next</a></div><div class="cal">';
    foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $d) $h .= '<div class="dow">' . $d . '</div>';
    for ($i = 0; $i < $lead; $i++) $h .= '<div class="day void"></div>';
    for ($d = 1; $d <= $days; $d++) {
        $h .= '<div class="day' . ($isThisMonth && $d === $today ? ' today' : '') . '"><div class="num">' . $d . '</div>';
        $list = $by[$d] ?? [];
        foreach (array_slice($list, 0, 3) as $ev) {
            $tip = $ev['title'] . ' - ' . date('g:i A', strtotime($ev['starts_at'])) . (!empty($ev['org_name']) ? ' - ' . $ev['org_name'] : '');
            $h .= '<span class="chip ' . e($ev['type']) . '" title="' . e($tip) . '">' . e(date('g:ia', strtotime($ev['starts_at']))) . ' ' . e($ev['title']) . '</span>';
        }
        if (count($list) > 3) $h .= '<span class="chip more">+' . (count($list) - 3) . ' more</span>';
        $h .= '</div>';
    }
    $trail = (7 - (($lead + $days) % 7)) % 7;
    for ($i = 0; $i < $trail; $i++) $h .= '<div class="day void"></div>';
    return $h . '</div>';
}

/* ---------- read-only admin dashboard snapshot ---------- */
function admin_snapshot(PDO $pdo, array $filters = []): array {
    $today = date('Y-m-d 00:00:00');

    $cards = [];
    $cardQueries = [
        'login_success' => ['LOGIN_SUCCESS', null],
        'login_failed' => ['LOGIN_FAILED', null],
        'otp_sent' => ['OTP_SENT', null],
        'otp_failed' => ['OTP_FAILED', null],
        'alert_emails' => ['ALERT_EMAIL_SENT', null],
    ];
    foreach ($cardQueries as $key => [$event, $extra]) {
        $s = $pdo->prepare('SELECT COUNT(*) FROM activity_log WHERE event_type = ? AND created_at >= ?');
        $s->execute([$event, $today]);
        $cards[$key] = (int)$s->fetchColumn();
    }
    $s = $pdo->prepare('SELECT COUNT(*) FROM users WHERE locked_until > NOW()');
    $s->execute();
    $cards['locked_accounts'] = (int)$s->fetchColumn();
    $s = $pdo->prepare('SELECT COUNT(*) FROM ip_blocks WHERE blocked_until > NOW()');
    $s->execute();
    $cards['blocked_ips'] = (int)$s->fetchColumn();

    /* Failed logins per hour for the last 24 hours. */
    $s = $pdo->prepare(
        "SELECT HOUR(created_at) AS h, COUNT(*) AS c FROM activity_log
         WHERE event_type = 'LOGIN_FAILED' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
         GROUP BY HOUR(created_at)"
    );
    $s->execute();
    $counts = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) $counts[(int)$row['h']] = (int)$row['c'];
    $max = !empty($counts) ? max($counts) : 0;
    $chart = [];
    for ($i = 23; $i >= 0; $i--) {
        $ts = strtotime('-' . $i . ' hours');
        $hour = (int)date('G', $ts);
        $count = $counts[$hour] ?? 0;
        $height = $max > 0 && $count > 0 ? max(1, (int)ceil($count / $max * 10)) : 0;
        $chart[] = ['label' => date('g A', $ts), 'count' => $count, 'height' => $height];
    }

    /* Top 5 failing IPs in the last 24 hours. */
    $s = $pdo->prepare(
        "SELECT ip_address, COUNT(*) AS failures, MAX(created_at) AS last_seen
         FROM activity_log
         WHERE event_type = 'LOGIN_FAILED' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
         GROUP BY ip_address ORDER BY failures DESC, last_seen DESC LIMIT 5"
    );
    $s->execute();
    $topIps = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $b = $pdo->prepare('SELECT blocked_until > NOW() FROM ip_blocks WHERE ip_address = ? ORDER BY id DESC LIMIT 1');
        $b->execute([$row['ip_address']]);
        $blocked = (bool)$b->fetchColumn();
        $topIps[] = [
            'ip' => $row['ip_address'],
            'failures' => (int)$row['failures'],
            'status' => $blocked ? 'Blocked' : 'Active',
        ];
    }

    $s = $pdo->prepare(
        'SELECT flag_type, ip_address, user_key, details, created_at
         FROM security_flags ORDER BY created_at DESC LIMIT 10'
    );
    $s->execute();
    $flags = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $flags[] = [
            'type' => $row['flag_type'],
            'key' => $row['ip_address'] !== '' ? $row['ip_address'] : $row['user_key'],
            'details' => $row['details'],
            'created' => $row['created_at'],
        ];
    }

    /* Latest 50 events with optional filters. All values are bound. */
    $where = [];
    $args = [];
    if (!empty($filters['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date'])) {
        $where[] = 'created_at >= ? AND created_at < DATE_ADD(?, INTERVAL 1 DAY)';
        $args[] = $filters['date'];
        $args[] = $filters['date'];
    }
    if (!empty($filters['type'])) { $where[] = 'event_type = ?'; $args[] = (string)$filters['type']; }
    if (!empty($filters['username'])) { $where[] = 'username_typed LIKE ?'; $args[] = '%' . (string)$filters['username'] . '%'; }
    if (!empty($filters['ip'])) { $where[] = 'ip_address LIKE ?'; $args[] = '%' . (string)$filters['ip'] . '%'; }
    $sql = 'SELECT id, event_type, username_typed, user_id, ip_address, details, created_at FROM activity_log';
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY id DESC LIMIT 50';
    $s = $pdo->prepare($sql);
    $s->execute($args);
    $events = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $events[] = [
            'created' => $row['created_at'],
            'type' => $row['event_type'],
            'username' => $row['username_typed'] ?? '',
            'ip' => $row['ip_address'],
            'details' => $row['details'] ?? '',
        ];
    }

    return ['cards' => $cards, 'chart' => $chart, 'top_ips' => $topIps, 'flags' => $flags, 'events' => $events];
}

function admin_event_types(): array {
    return [
        'REGISTERED', 'ACCOUNT_VERIFIED', 'LOGIN_SUCCESS', 'LOGIN_FAILED', 'OTP_SENT',
        'OTP_FAILED', 'LOCKOUT_TIER_1', 'LOCKOUT_TIER_2', 'LOCKOUT_TIER_3',
        'IP_BLOCKED', 'ALERT_EMAIL_SENT', 'RESET_REQUESTED', 'PASSWORD_CHANGED',
        'CAPTCHA_FAILED', 'CSRF_REJECTED', 'ADMIN_VIEWED_DASHBOARD', 'ADMIN_ACCESS_DENIED',
    ];
}
