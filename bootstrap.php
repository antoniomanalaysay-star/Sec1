<?php
/* Orgbit bootstrap: secrets, errors, headers, session, database. */

/* Secrets live beside the XAMPP root. Support both normal and symlinked htdocs. */
$secureRoot = dirname(__DIR__, 2);
if (!is_file($secureRoot . '/campusconnect_secure/config.php')) {
    $secureRoot = dirname(__DIR__, 3);
}
define('SECURE_ROOT', $secureRoot);
$secrets = require SECURE_ROOT . '/campusconnect_secure/config.php';

/* No PHP or SQL errors to visitors; log them outside the web root. */
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', $secrets['error_log']);

/* Security headers on every page. */
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer-when-downgrade');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; script-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'");

/* Hardened session cookie. */
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

/* Six-minute idle timeout, enforced by the server. */
$idle = 360;
if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > $idle) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    session_start();
    $_SESSION['flash_error'] = 'Your session expired after 6 minutes of inactivity.';
    if (basename($_SERVER['PHP_SELF']) !== 'login.php') {
        header('Location: login.php');
        exit;
    }
}
$_SESSION['last_activity'] = time();

/* Database. */
$db = $secrets['db'];
$dsn = "mysql:host={$db['host']};dbname={$db['dbname']};charset={$db['charset']}";
$pdo = new PDO($dsn, $db['user'], $db['pass'], [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
]);
date_default_timezone_set('Asia/Manila');

/* Public brand (kept separate from the legacy secret label). */
define('APP_NAME', 'Orgbit');
define('LOGIN_PAGE', 'login.php');
define('OTP_PAGE', 'otp.php');
define('SECRETS', $secrets);

require_once __DIR__ . '/functions.php';
