<?php
/* Refreshes the server-side idle timer when the warning dialog is dismissed. */
require_once __DIR__ . '/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    exit;
}
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!hash_equals($_SESSION['csrf'] ?? '', $token)) {
    http_response_code(400);
    echo json_encode(['ok' => false]);
    exit;
}
$_SESSION['last_activity'] = time();
echo json_encode(['ok' => true]);
