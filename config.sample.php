<?php
/* ============================================================
   CampusConnect - Stage 1 (Prototype)
   Safe configuration template. Copy this file to config.php
   and replace the fake values with your local database details.
   Never commit the real config.php.
   ============================================================ */

define('APP_NAME', 'CampusConnect');
define('DB_HOST', 'localhost');
define('DB_NAME', 'campusconnect_stage1');
define('DB_USER', 'your_database_user');
define('DB_PASS', 'your_database_password');

session_start();
date_default_timezone_set('Asia/Manila');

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
    die('Database connection failed. Import database.sql first, then check config.php.');
}

require_once __DIR__ . '/helpers.php';
