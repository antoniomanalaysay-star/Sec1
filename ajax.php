<?php
/* Small JSON endpoints for live username and password checks. */
require_once __DIR__ . '/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

$action = (string)($_GET['action'] ?? $_POST['action'] ?? '');

if ($action === 'username') {
    $value = trim((string)($_GET['value'] ?? ''));
    if (!valid_username($value)) {
        echo json_encode(['available' => false, 'reason' => 'Use 6-20 letters only, no numbers.']);
        exit;
    }
    echo json_encode(['available' => username_available($pdo, $value)]);
    exit;
}

if ($action === 'password') {
    if (!is_post() || !hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        echo json_encode(['strength' => 'Weak']);
        exit;
    }
    echo json_encode(['strength' => password_strength((string)($_POST['value'] ?? ''))]);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Unknown action']);
