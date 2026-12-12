<?php
/* Stage 2 events page: month calendar and event list. */
require_once __DIR__ . '/config.php';
$me = require_login($pdo);
$userId = (int)$me['id'];

[$year, $month] = parse_month($_GET['m'] ?? null);
$events = events_in_month($pdo, $userId, $year, $month);
$orgs = my_orgs($pdo, $userId);
$manage = array_filter($orgs, function ($org) {
    return $org['role'] === 'owner' || !empty($org['can_events']);
});

layout_start($me, 'Events', 'events', 'Every event and meeting from the organizations you belong to.');
?>
<?php if ($manage): ?>
    <section class="panel mb22">
        <div class="section-header"><h2>Add an event or meeting</h2></div>
        <p class="muted small mb12">Pick the organization to schedule it in.</p>
        <div class="row">
            <?php foreach ($manage as $org): ?>
                <a class="btn ghost sm" href="organization.php?id=<?= (int)$org['id'] ?>&amp;tab=events#new"><?= e($org['name']) ?></a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?= render_calendar($events, $year, $month, 'events.php?') ?>

<section class="panel">
    <div class="section-header"><h2>Scheduled in <?= e(date('F Y', mktime(0, 0, 0, $month, 1, $year))) ?></h2></div>
    <?php if (!$events): ?><p class="empty">Nothing scheduled this month.</p><?php endif; ?>
    <?php foreach ($events as $event) echo event_item($event, true); ?>
</section>
<?php layout_end(); ?>
