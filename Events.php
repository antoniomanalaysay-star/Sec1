<?php
require __DIR__ . '/inc.php';
$me  = require_login($pdo);
$uid = (int)$me['id'];

[$y, $mo] = parse_month($_GET['m'] ?? null);
$evs  = events_in_month($pdo, $uid, $y, $mo);
$orgs = my_orgs($pdo, $uid);
$manage = array_filter($orgs, function ($o) { return $o['role'] === 'owner' || !empty($o['can_events']); });

layout_start($me, 'Events', 'events', 'Every event and meeting from the classes you are in.');
?>

<?php if ($manage): ?>
<section class="panel mb22">
    <div class="section-header"><h2>Add an event or meeting</h2></div>
    <p class="muted small mb12">Pick the class to schedule it in.</p>
    <div class="row">
        <?php foreach ($manage as $o): ?>
            <a class="btn ghost sm" href="Organization.php?id=<?php echo (int)$o['id']; ?>&amp;tab=events#new"><?php echo e($o['name']); ?></a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php echo render_calendar($evs, $y, $mo, 'Events.php?'); ?>

<section class="panel">
    <div class="section-header"><h2>Scheduled in <?php echo e(date('F Y', mktime(0, 0, 0, $mo, 1, $y))); ?></h2></div>
    <?php if (!$evs): ?><p class="empty">Nothing scheduled this month.</p><?php endif; ?>
    <?php foreach ($evs as $ev) echo event_item($ev, true); ?>
</section>

<?php layout_end(); ?>