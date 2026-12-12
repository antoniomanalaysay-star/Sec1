<?php
/* All email goes through PHPMailer over Gmail SMTP. */
require_once __DIR__ . '/bootstrap.php';
require_once SECURE_ROOT . '/campusconnect_secure/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function mailer_instance(): PHPMailer {
    $cfg = SECRETS['smtp'];
    $m = new PHPMailer(true);
    $m->isSMTP();
    $m->Host = $cfg['host'];
    $m->SMTPAuth = true;
    $m->Username = $cfg['username'];
    $m->Password = $cfg['password'];
    $m->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $m->Port = (int)$cfg['port'];
    /* Gmail still takes a moment, but a dead connection cannot hang the page. */
    $m->Timeout = 8;
    $m->SMTPKeepAlive = false;
    $m->CharSet = 'UTF-8';
    $m->setFrom($cfg['from_email'], $cfg['from_name']);
    $m->isHTML(false);
    return $m;
}

function reset_link(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme . '://' . $host . $dir . '/forgot.php';
}

function send_otp_email(PDO $pdo, string $email, string $code, string $purpose, ?int $uid = null): bool {
    $labels = [
        'registration' => 'account registration',
        'login' => 'log-in verification',
        'reset' => 'password reset',
    ];
    $label = $labels[$purpose] ?? $purpose;
    $minutes = (int)ceil(setting_int($pdo, 'otp_expiry_seconds', 180) / 60);

    $body = APP_NAME . " verification\r\n\r\n"
        . "Purpose: $label\r\n"
        . "Your 6-digit code is: $code\r\n"
        . "This code expires in $minutes minutes and can be used only once.\r\n\r\n"
        . "If you did not request this code, you can ignore this message.\r\n"
        . "We will never ask for your password by email.\r\n";

    $ok = false;
    try {
        $m = mailer_instance();
        $m->addAddress($email);
        $m->Subject = APP_NAME . ' ' . $label . ' code';
        $m->Body = $body;
        $ok = $m->send();
    } catch (Exception $ex) {
        error_log('OTP mail failed: ' . $ex->getMessage());
    }

    log_event(
        $pdo,
        'OTP_SENT',
        null,
        $uid,
        'purpose: ' . $purpose . '; delivery: ' . ($ok ? 'sent' : 'failed')
    );
    return $ok;
}

function send_alert_email(PDO $pdo, array $user, string $subject, string $body): bool {
    $ok = false;
    try {
        $m = mailer_instance();
        $m->addAddress($user['email']);
        $m->Subject = subject($subject);
        $m->Body = $body;
        $ok = $m->send();
    } catch (Exception $ex) {
        error_log('Alert mail failed: ' . $ex->getMessage());
    }
    log_event(
        $pdo,
        'ALERT_EMAIL_SENT',
        $user['username'] ?? null,
        (int)($user['id'] ?? 0) ?: null,
        $subject . '; delivery: ' . ($ok ? 'sent' : 'failed')
    );
    return $ok;
}

/* Avoid a name clash with PHP's built-in subject handling in future versions. */
function subject(string $s): string { return $s; }

function send_tier_alert(PDO $pdo, array $user, int $tier, int $attempts, string $kind = 'login'): bool {
    $body = APP_NAME . " security alert\r\n\r\n"
        . "Failed attempts: $attempts (lockout tier $tier)\r\n"
        . "Check type: $kind\r\n"
        . "Date and time: " . ph_time() . "\r\n"
        . "IP address: " . client_ip() . "\r\n"
        . "Browser: " . browser_label() . "\r\n"
        . "User agent: " . user_agent() . "\r\n\r\n"
        . "If this was not you, reset your password here: " . reset_link() . "\r\n"
        . "This email never contains your password.\r\n";
    return send_alert_email($pdo, $user, APP_NAME . ' security alert - tier ' . $tier, $body);
}

function send_password_changed_email(PDO $pdo, array $user): bool {
    $body = APP_NAME . " security alert\r\n\r\n"
        . "Your password was changed successfully.\r\n"
        . "Failed attempts recorded at this time: 0\r\n"
        . "Date and time: " . ph_time() . "\r\n"
        . "IP address: " . client_ip() . "\r\n"
        . "Browser: " . browser_label() . "\r\n"
        . "User agent: " . user_agent() . "\r\n\r\n"
        . "If this was not you, reset your password here: " . reset_link() . "\r\n"
        . "This email never contains your password.\r\n";
    return send_alert_email($pdo, $user, APP_NAME . ' password changed', $body);
}
