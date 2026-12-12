<?php
/* Admin-only, read-only security dashboard. */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/mailer.php';

$me = require_admin($pdo);
log_event($pdo, 'ADMIN_VIEWED_DASHBOARD', $me['username'], (int)$me['id'], 'dashboard viewed');

$filters = [
    'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date'] ?? '')) ? (string)$_GET['date'] : '',
    'type' => (string)($_GET['type'] ?? ''),
    'username' => trim((string)($_GET['username'] ?? '')),
    'ip' => trim((string)($_GET['ip'] ?? '')),
];
$snap = admin_snapshot($pdo, $filters);

$cards = [
    'login_success' => 'Successful log-ins today',
    'login_failed' => 'Failed log-ins today',
    'locked_accounts' => 'Locked accounts',
    'blocked_ips' => 'Blocked IPs',
    'otp_sent' => 'OTPs sent today',
    'otp_failed' => 'OTP failures today',
    'alert_emails' => 'Alert emails today',
];

page_start('Security Dashboard', 'logged_in', $me, 'admin');
?>
<div data-admin-refresh>
    <div class="pagebar">
        <div class="page-title"><h1 class="grad">Security Dashboard</h1><p class="sub">Read-only monitoring of Orgbit activity.</p></div>
    </div>
    <?php echo flash_render(); ?>

    <h2 class="sr-title">Today&rsquo;s summary</h2>
    <div class="admin-grid">
        <?php foreach ($cards as $key => $label): ?>
            <div class="admin-card"><p><?php echo e($label); ?></p><strong data-card="<?php echo e($key); ?>"><?php echo (int)$snap['cards'][$key]; ?></strong></div>
        <?php endforeach; ?>
    </div>

    <div class="admin-two">
        <section class="panel">
            <div class="section-header"><h2>Failed log-ins per hour (24 hours)</h2></div>
            <div class="chart" data-chart>
                <?php foreach ($snap['chart'] as $row): ?>
                    <div class="bar h<?php echo (int)$row['height']; ?>" title="<?php echo e($row['label'] . ': ' . $row['count'] . ' failed'); ?>"></div>
                <?php endforeach; ?>
            </div>
            <p class="field-note">Oldest hour on the left, current hour on the right.</p>
        </section>

        <section class="panel">
            <div class="section-header"><h2>Monitoring flags</h2></div>
            <?php if (!$snap['flags']): ?><p class="empty">No flags recorded.</p><?php endif; ?>
            <div class="table-wrap">
                <table class="data"><thead><tr><th>Flag</th><th>IP / account</th><th>Time</th></tr></thead>
                    <tbody data-flags>
                        <?php foreach ($snap['flags'] as $row): ?>
                            <tr><td><?php echo e($row['type']); ?></td><td><?php echo e($row['key']); ?></td><td><?php echo e($row['created']); ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <section class="panel mb22">
        <div class="section-header"><h2>Top 5 failing IPs</h2></div>
        <div class="table-wrap">
            <table class="data"><thead><tr><th>IP address</th><th>Failures (24h)</th><th>Status</th></tr></thead>
                <tbody data-top-ips>
                    <?php foreach ($snap['top_ips'] as $row): ?>
                        <tr><td><?php echo e($row['ip']); ?></td><td><?php echo (int)$row['failures']; ?></td><td><?php echo e($row['status']); ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$snap['top_ips']): ?><tr><td colspan="3" class="empty">No failed log-ins in the last 24 hours.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="section-header"><h2>Latest 50 events</h2><span class="muted small">Auto-refreshes every 60 seconds</span></div>
        <form method="get" action="admin.php" class="filter-bar">
            <input type="date" name="date" value="<?php echo e($filters['date']); ?>" aria-label="Filter by date">
            <select name="type" aria-label="Filter by event type">
                <option value="">All event types</option>
                <?php foreach (admin_event_types() as $type): ?>
                    <option value="<?php echo e($type); ?>"<?php echo $filters['type'] === $type ? ' selected' : ''; ?>><?php echo e($type); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="username" placeholder="Username typed" value="<?php echo e($filters['username']); ?>">
            <input type="text" name="ip" placeholder="IP address" value="<?php echo e($filters['ip']); ?>">
            <button type="submit" class="btn">Apply filters</button>
        </form>
        <div class="table-wrap">
            <table class="data"><thead><tr><th>Time</th><th>Event</th><th>Username</th><th>IP</th><th>Details</th></tr></thead>
                <tbody data-events>
                    <?php foreach ($snap['events'] as $row): ?>
                        <tr>
                            <td><?php echo e($row['created']); ?></td>
                            <td><?php echo e($row['type']); ?></td>
                            <td><?php echo e($row['username']); ?></td>
                            <td><?php echo e($row['ip']); ?></td>
                            <td><?php echo e($row['details']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$snap['events']): ?><tr><td colspan="5" class="empty">No events match these filters.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
<?php page_end(); ?>
