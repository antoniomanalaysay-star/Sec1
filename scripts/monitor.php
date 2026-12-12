<?php
/* Run with: php scripts/monitor.php
   Browser access intentionally returns 404. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    echo 'Page Not Found';
    exit;
}

require_once dirname(__DIR__) . '/bootstrap.php';

$today = date('Y-m-d');
$inserted = 0;
$duplicates = 0;

function add_flag(PDO $pdo, string $type, string $ip, string $userKey, ?int $userId, string $details, string $today, int &$inserted, int &$duplicates): void {
    $s = $pdo->prepare(
        'INSERT IGNORE INTO security_flags
         (flag_type, ip_address, user_key, user_id, details, flag_date)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $s->execute([$type, $ip, $userKey, $userId, $details, $today]);
    if ($s->rowCount() === 1) $inserted++; else $duplicates++;
}

echo 'Orgbit monitor - ' . date('Y-m-d H:i:s') . " PH time\n";
echo "Reading activity from the last 24 hours.\n\n";

/* 1. One IP with 17 or more failures in 24 hours. */
$threshold = setting_int($pdo, 'ip_block_failures', 17);
$s = $pdo->prepare(
    "SELECT ip_address, COUNT(*) AS failures FROM activity_log
     WHERE event_type = 'LOGIN_FAILED' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     GROUP BY ip_address HAVING failures >= ? ORDER BY failures DESC"
);
$s->execute([$threshold]);
$ipFlags = $s->fetchAll(PDO::FETCH_ASSOC);
echo 'IPs with ' . $threshold . '+ failures: ' . count($ipFlags) . "\n";
foreach ($ipFlags as $row) {
    echo '  - ' . $row['ip_address'] . ': ' . (int)$row['failures'] . " failures\n";
    add_flag($pdo, 'IP_HIGH_FAILURES', $row['ip_address'], '', null, (int)$row['failures'] . ' failed log-ins in 24h', $today, $inserted, $duplicates);
}

/* 2. One account with failures from 3 or more different IPs. */
$s = $pdo->prepare(
    "SELECT COALESCE(CAST(user_id AS CHAR), username_typed) AS user_key,
            COUNT(DISTINCT ip_address) AS ips, COUNT(*) AS failures
     FROM activity_log
     WHERE event_type = 'LOGIN_FAILED' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
       AND (user_id IS NOT NULL OR username_typed IS NOT NULL)
     GROUP BY user_key HAVING ips >= 3 ORDER BY ips DESC"
);
$s->execute();
$accountFlags = $s->fetchAll(PDO::FETCH_ASSOC);
echo "\nAccounts with 3+ source IPs: " . count($accountFlags) . "\n";
foreach ($accountFlags as $row) {
    echo '  - ' . $row['user_key'] . ': ' . (int)$row['ips'] . " IPs\n";
    add_flag($pdo, 'ACCOUNT_MULTI_IP', '', $row['user_key'], null, (int)$row['ips'] . ' IPs in 24h', $today, $inserted, $duplicates);
}

/* 3. Five or more OTP_FAILED events for one account within 10 minutes. */
$s = $pdo->prepare(
    "SELECT COALESCE(CAST(user_id AS CHAR), username_typed) AS user_key,
            ip_address, created_at
     FROM activity_log
     WHERE event_type = 'OTP_FAILED' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     ORDER BY created_at ASC"
);
$s->execute();
$otpRows = $s->fetchAll(PDO::FETCH_ASSOC);
$byUser = [];
foreach ($otpRows as $row) $byUser[$row['user_key']][] = $row;
$otpFlags = [];
foreach ($byUser as $key => $rows) {
    $count = count($rows);
    for ($i = 0; $i < $count; $i++) {
        $start = strtotime($rows[$i]['created_at']);
        $window = [];
        for ($j = $i; $j < $count; $j++) {
            if (strtotime($rows[$j]['created_at']) - $start > 600) break;
            $window[] = $rows[$j];
        }
        if (count($window) >= 5) { $otpFlags[$key] = $window; break; }
    }
}
echo "\nAccounts with 5+ OTP failures in 10 minutes: " . count($otpFlags) . "\n";
foreach ($otpFlags as $key => $rows) {
    echo '  - ' . $key . ': ' . count($rows) . " failures\n";
    add_flag($pdo, 'OTP_BRUTE_FORCE', '', $key, null, count($rows) . ' OTP failures in 10 minutes', $today, $inserted, $duplicates);
}

/* 4. Successful logins between 12 AM and 5 AM Philippine time. */
$s = $pdo->prepare(
    "SELECT COALESCE(CAST(user_id AS CHAR), username_typed) AS user_key,
            ip_address, created_at
     FROM activity_log
     WHERE event_type = 'LOGIN_SUCCESS'
       AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
       AND HOUR(created_at) BETWEEN 0 AND 4
     ORDER BY created_at DESC"
);
$s->execute();
$nightRows = $s->fetchAll(PDO::FETCH_ASSOC);
echo "\nSuccessful logins between 12 AM and 5 AM: " . count($nightRows) . "\n";
foreach ($nightRows as $row) {
    echo '  - ' . $row['user_key'] . ' at ' . $row['created_at'] . "\n";
    add_flag($pdo, 'NIGHT_LOGIN', $row['ip_address'], $row['user_key'], null, 'login at ' . $row['created_at'] . ' PH time', $today, $inserted, $duplicates);
}

echo "\nNew flags written: $inserted\n";
echo "Same-day duplicates skipped: $duplicates\n";
echo "Monitor finished.\n";
