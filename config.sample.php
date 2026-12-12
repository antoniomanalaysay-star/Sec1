<?php
/* ============================================================
   Orgbit - Final Stage
   Safe configuration template. This file is NOT loaded from the
   project folder. Copy it to campusconnect_secure/config.php
   beside the folder that contains htdocs (outside the web root),
   then replace every fake value below.

   Example on macOS/XAMPP:
     /Applications/XAMPP/campusconnect_secure/config.php
   ============================================================ */

return [
    'app_name' => 'Orgbit',

    'db' => [
        'host'    => 'localhost',
        'dbname'  => 'campusconnect',
        'user'    => 'your_database_user',
        'pass'    => 'your_database_password',
        'charset' => 'utf8mb4',
    ],

    'smtp' => [
        'host'       => 'smtp.example.com',
        'port'       => 587,
        'username'   => 'your_smtp_username',
        'password'   => 'your_smtp_app_password',
        'from_email' => 'no-reply@example.com',
        'from_name'  => 'Orgbit Security',
    ],

    /* 32-byte base64 key for AES-256-CBC (random IV per value). */
    'aes_key' => 'REPLACE_WITH_RANDOM_32_BYTE_BASE64_KEY',

    /* Error log is kept outside the web root. */
    'error_log' => __DIR__ . '/php-error.log',
];
