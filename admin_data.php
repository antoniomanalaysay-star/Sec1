<?php
/* Admin-only JSON endpoint used by the dashboard auto-refresh. */
require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

$s = $pdo->prepare('SELECT is_admin, username FROM users WHERE id = ?');
$s->execute([(int)$_SESSION['user_id']]);
$me = $s->fetch(PDO::FETCH_ASSOC);
if (!$me || empty($me['is_admin'])) {
    log_event($pdo, 'ADMIN_ACCESS_DENIED', $me['username'] ?? null, (int)$_SESSION['user_id'], 'JSON endpoint denied');
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

log_event($pdo, 'ADMIN_VIEWED_DASHBOARD', $me['username'], (int)$_SESSION['user_id'], 'JSON refresh');

$filters = [
    'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date'] ?? '')) ? (string)$_GET['date'] : '',
    'type' => (string)($_GET['type'] ?? ''),
    'username' => trim((string)($_GET['username'] ?? '')),
    'ip' => trim((string)($_GET['ip'] ?? '')),
];

echo json_encode(admin_snapshot($pdo, $filters), JSON_UNESCAPED_SLASHES);
