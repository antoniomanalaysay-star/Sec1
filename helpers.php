<?php
/* Shared helpers for the CampusConnect prototype. */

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
        http_response_code(400);
        die('Invalid form request. Go back, refresh the page and try again.');
    }
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function initial(string $name): string
{
    return strtoupper(substr(trim($name), 0, 1));
}

function org_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $first = initial($parts[0] ?? '?');
    $second = isset($parts[1]) ? initial($parts[1]) : '';
    return $first . $second;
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

function valid_username(string $value): bool
{
    return (bool)preg_match('/^[A-Za-z]{6,20}$/D', $value);
}

function valid_email(string $value): bool
{
    return filter_var($value, FILTER_VALIDATE_EMAIL) !== false && mb_strlen($value) <= 100;
}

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

function is_owner($member): bool
{
    return $member && $member['role'] === 'owner';
}

function log_activity(PDO $pdo, int $orgId, int $userId, string $action): void
{
    $stmt = $pdo->prepare('INSERT INTO activities (org_id, user_id, action, created_at) VALUES (?, ?, ?, ?)');
    $stmt->execute([$orgId, $userId, mb_substr($action, 0, 255), date('Y-m-d H:i:s')]);
}

function require_login(PDO $pdo): array
{
    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
    }
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user) {
        session_destroy();
        redirect('login.php');
    }
    return $user;
}

function page_start(string $title, string $active = '', ?array $me = null): void
{
    $brand = APP_NAME;
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title . ' | ' . $brand) . '</title>';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com">';
    echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    echo '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">';
    echo '<link rel="stylesheet" href="style.css?v=' . (int)@filemtime(__DIR__ . '/style.css') . '">';
    echo '<script src="app.js?v=' . (int)@filemtime(__DIR__ . '/app.js') . '" defer></script>';
    echo '</head><body>';

    if ($me) {
        $nav = [
            'dashboard.php'     => ['Dashboard', 'dashboard'],
            'organizations.php' => ['Organizations', 'organizations'],
            'announcements.php' => ['Announcements', 'announcements'],
            'events.php'        => ['Events', 'events'],
        ];
        echo '<header class="topbar"><a class="brand" href="dashboard.php">'
            . '<span class="brand-mark">' . e(initial($brand)) . '</span>' . e($brand) . '</a>';
        echo '<button class="nav-toggle" id="navToggle" aria-label="Toggle menu">&#9776;</button>';
        echo '<nav class="main-nav" id="mainNav">';
        foreach ($nav as $href => $item) {
            echo '<a href="' . e($href) . '"' . ($active === $item[1] ? ' class="on"' : '') . '>' . e($item[0]) . '</a>';
        }
        echo '<a href="profile.php" class="nav-user" title="Profile">' . e(initial($me['username'])) . '</a>';
        echo '<a href="logout.php" class="nav-out">Sign out</a>';
        echo '</nav></header>';
    }
    echo '<main class="page">';
}

function page_end(): void
{
    echo '</main>';
    echo '<footer class="footer">&copy; ' . date('Y') . ' ' . e(APP_NAME) . ' - Stage 1 prototype</footer>';
    echo '</body></html>';
}
