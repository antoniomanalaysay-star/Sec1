<?php
/* Stage 2 admin security overview: counters and the latest activity log. */
require_once __DIR__ . '/config.php';
$me = require_admin($pdo);
log_event($pdo, 'ADMIN_VIEWED_DASHBOARD', $me['username'], (int)$me['id'], 'admin page viewed');

$snap = admin_snapshot($pdo);
$filter = (string)($_GET['type'] ?? '');
$events = $snap['events'];
if ($filter !== '') {
    $events = array_values(array_filter($events, function ($event) use ($filter) {
        return $event['event_type'] === $filter;
    }));
}

$cards = [
    'users' => 'Registered users',
    'organizations' => 'Organizations',
    'announcements' => 'Announcements',
    'login_success' => 'Successful logins today',
    'login_failed' => 'Failed logins today',
    'locked_accounts' => 'Locked accounts',
];

layout_start($me, 'Security', 'admin', 'Halfway security dashboard: lockouts, CAPTCHA failures and recent events.');
?>
<div class="admin-grid">
    <?php foreach ($cards as $key => $label): ?>
        <div class="admin-card"><p><?= e($label) ?></p><strong><?= (int)$snap['cards'][$key] ?></strong></div>
    <?php endforeach; ?>
</div>

<section class="panel">
    <div class="section-header"><h2>Top failing IPs (24 hours)</h2></div>
    <?php if (!$snap['top_ips']): ?><p class="empty">No failed logins in the last 24 hours.</p><?php endif; ?>
    <?php if ($snap['top_ips']): ?>
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>IP address</th><th>Failures</th></tr></thead>
                <tbody>
                    <?php foreach ($snap['top_ips'] as $row): ?>
                        <tr><td><?= e($row['ip_address']) ?></td><td><?= (int)$row['failures'] ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="section-header"><h2>Recent activity log</h2><span class="muted small">Latest 40 events</span></div>
    <form method="get" action="admin.php" class="filter-bar">
        <select name="type" aria-label="Filter by event type">
            <option value="">All event types</option>
            <?php foreach (log_event_types() as $type): ?>
                <option value="<?= e($type) ?>"<?= $filter === $type ? ' selected' : '' ?>><?= e($type) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn" type="submit">Apply filter</button>
        <?php if ($filter !== ''): ?><a class="btn ghost" href="admin.php">Clear</a><?php endif; ?>
    </form>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>Time</th><th>Event</th><th>Username</th><th>IP</th><th>Details</th></tr></thead>
            <tbody>
                <?php foreach ($events as $event): ?>
                    <tr>
                        <td><?= e($event['created_at']) ?></td>
                        <td><?= e($event['event_type']) ?></td>
                        <td><?= e($event['username_typed'] ?? '') ?></td>
                        <td><?= e($event['ip_address']) ?></td>
                        <td><?= e($event['details'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$events): ?><tr><td colspan="5" class="empty">No events match this filter.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php layout_end(); ?>
