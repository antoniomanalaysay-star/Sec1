<?php
/* ============================================================
   Orgbit - Stage 2 (Halfway build)
   Safe configuration template. Copy this file to config.php
   and replace the fake values with your local database details.
   Never commit the real config.php.
   ============================================================ */

define('APP_NAME', 'Orgbit');
define('APP_STAGE', 'Stage 2 - halfway');
define('DB_HOST', 'localhost');
define('DB_NAME', 'campusconnect_stage2');
define('DB_USER', 'your_database_user');
define('DB_PASS', 'your_database_password');

define('UPLOAD_DIR', __DIR__ . '/uploads/announcements/');
define('UPLOAD_URL', 'uploads/announcements/');
define('IDLE_TIMEOUT', 1800);
define('LOGIN_MAX_TIER', 3);

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
date_default_timezone_set('Asia/Manila');

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer-when-downgrade');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed. Import database.sql, then check config.php.');
}

/* Halfway build: a 30-minute idle timeout in the browser session. */
if (!empty($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > IDLE_TIMEOUT) {
    $expired = true;
    $_SESSION = [];
    session_destroy();
    session_start();
    $_SESSION['flash'][] = ['type' => 'error', 'message' => 'Your session expired after 30 minutes of inactivity.'];
}
$_SESSION['last_activity'] = time();

require_once __DIR__ . '/helpers.php';
