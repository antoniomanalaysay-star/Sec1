<?php
/* Public landing page. Shares the application bootstrap (security headers, session, helpers). */
require_once __DIR__ . '/bootstrap.php';

// ---- Edit your content here ----
$brand = APP_NAME;
$nav = ['Features' => '#features', 'Impact' => '#results', 'Organizations' => '#organizations', 'FAQ' => '#faq'];
$orgs = ['Student Council', 'Robotics Club', 'Debate Society', 'Drama Guild', 'Youth Red Cross', 'Math Club', 'Yearbook Staff', 'Campus Choir'];
$roles = [
  ['President', 'Full control'], ['Officers', 'Post and assign'],
  ['Members', 'Join and submit'], ['Advisers', 'View and approve'],
];
$posts = [
  ['Announcement', 'General assembly', 'Friday, 3:00 PM'],
  ['Task due', 'Poster draft', 'Tomorrow'],
  ['Event', 'Demo day', 'Next Monday'],
];
$stats = [
  ['12', 'K+', 'Members organized'],
  ['800', '+', 'Active organizations'],
  ['45', 'K+', 'Events and meetings'],
  ['96', '%', 'Tasks done on time'],
];
// Display order is the podium: 3rd on the left, 1st in the middle, 2nd on the right.
$topOrgs = [
  ['name' => 'LCO',  'logo' => 'logos/lco.png',  'place' => '3rd', 'rank' => 3, 'members' => '85',  'events' => '18'],
  ['name' => 'LSG',  'logo' => 'logos/lsg.png',  'place' => '1st', 'rank' => 1, 'members' => '240', 'events' => '36'],
  ['name' => 'LITS', 'logo' => 'logos/lits.png', 'place' => '2nd', 'rank' => 2, 'members' => '120', 'events' => '24'],
];
$reviews = [
  ['Maya Torres', 'President, Robotics Club', 'Before, tasks lived in five group chats. Now every officer sees who owns what and when it is due.'],
  ['Mr. Daniel Reyes', 'Student Affairs Adviser', 'I approve events and check attendance across twelve clubs from one screen.'],
  ['Lena Santos', 'Secretary, Debate Society', 'Taking attendance takes ten seconds, and the report builds itself at the end of the term.'],
  ['Arjun Cruz', 'Member, Drama Guild', 'I finally know what my club needs from me. The task list is the first thing I open.'],
];
$faqs = [
  ['How do members join an organization?', 'Officers share a join code or link. Members enter it once and land in the organization with the Member role.'],
  ['Who can post announcements and assign tasks?', 'Presidents and officers. Members can comment and submit work, and advisers can view everything and approve events.'],
  ['Can one person belong to several clubs?', 'Yes. Switch between your organizations from one account, with a separate stream and task list for each.'],
  ['Can our school manage all its clubs together?', 'The Campus plan gives school staff one dashboard for every organization, with approvals and exports.'],
  ['Is student data kept private?', 'Only members of an organization can see its posts, files and attendance. Advisers see what their role allows.'],
];
$star = '<svg viewBox="0 0 100 100" aria-hidden="true"><defs><linearGradient id="g%1$s" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff"/><stop offset=".5" stop-color="#555"/><stop offset="1" stop-color="#d8d8d8"/></linearGradient></defs><path d="M50 0C54 30 70 46 100 50 70 54 54 70 50 100 46 70 30 54 0 50 30 46 46 30 50 0Z" fill="#0a0a0a" stroke="url(#g%1$s)" stroke-width="3"/></svg>';
// Join code from the hero form (replace with your real join logic)
$code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $_GET['code'] ?? ''));
$notice = '';
if (isset($_GET['code'])) {
  $notice = strlen($code) >= 6
    ? "Code $code received. Connect this to your join page."
    : 'Join codes have at least 6 letters or numbers.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($brand) ?> – Run your organization in one place</title>
  <meta name="description" content="Announcements, tasks, events and attendance for school organizations and clubs.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="app.css?v=<?php echo (int)@filemtime(__DIR__ . '/app.css'); ?>">
</head>
<body>

<?php if ($notice): ?>
  <div class="notice" role="status"><?= e($notice) ?><button id="closeNotice" aria-label="Dismiss">×</button></div>
<?php endif; ?>

<header class="nav" id="nav">
  <a class="logo" href="#top"><span class="dot"></span><?= e($brand) ?></a>
  <nav id="menu">
    <?php foreach ($nav as $label => $href): ?><a href="<?= $href ?>"><?= e($label) ?></a><?php endforeach; ?>
  </nav>
  <div class="nav-actions">
    <a href="login.php" class="link">Sign in</a>
    <a href="register.php" class="btn btn-light btn-sm">Sign up</a>
    <button class="burger" id="burger" aria-label="Menu" aria-expanded="false"><span></span><span></span></button>
  </div>
</header>

<main id="top">
  <section class="hero">
    <div class="stars">
      <div class="s s1"><?= sprintf($star, 'a') ?></div>
      <div class="s s2"><?= sprintf($star, 'b') ?></div>
      <div class="s s3"><?= sprintf($star, 'c') ?></div>
    </div>
    <span class="pill"><b>New</b> Attendance tracking is here</span>
    <h1 class="grad">Run your<br>organization in one place</h1>
    <p>Announcements, tasks, events and attendance for school organizations, clubs and student councils.</p>
    <div class="row">
      <a href="register.php" class="btn btn-light">Create your organization</a>
      <form class="join" method="get" action="#top">
        <input name="code" placeholder="Enter join code" maxlength="12" autocomplete="off" aria-label="Join code">
        <button class="btn btn-dark btn-sm" type="submit">Join</button>
      </form>
    </div>
  </section>

  <div class="marquee" aria-label="Organizations using <?= e($brand) ?>">
    <div class="track">
      <?php for ($i = 0; $i < 2; $i++) foreach ($orgs as $o): ?><span><?= e($o) ?></span><?php endforeach; ?>
    </div>
  </div>

  <section class="section" id="features">
    <span class="pill">Features</span>
    <h2 class="grad">Everything your<br>organization needs</h2>
    <p class="sub">Give officers, members and advisers a shared space with clear roles, so nothing gets lost in a group chat.</p>

    <div class="bento">
      <article class="card c-wide spot">
        <div class="chips">
          <?php foreach ($roles as $r): ?>
            <div class="chip"><small><?= e($r[0]) ?></small><span><?= e($r[1]) ?></span></div>
          <?php endforeach; ?>
        </div>
      </article>
      <article class="card c-tall spot">
        <div class="tablet">
          <small>Attendance · 94% this month</small>
          <svg viewBox="0 0 200 80" preserveAspectRatio="none"><polyline points="0,60 30,50 55,56 85,30 115,42 150,14 200,24" fill="none" stroke="#fff" stroke-width="2.5"/></svg>
          <em class="badge">+12%</em>
        </div>
      </article>
      <article class="card c-sq spot">
        <div class="connect"><span class="btn btn-dark btn-sm">Join with a code ➤</span>
        <strong class="google code">KX7·4PQ</strong><small>Share it. Members are in.</small></div>
      </article>
      <article class="card c-sq2 spot">
        <div class="notes">
          <?php foreach ($posts as $p): ?>
            <div class="note"><small><?= e($p[0]) ?></small><b><?= e($p[1]) ?></b><span><?= e($p[2]) ?></span></div>
          <?php endforeach; ?>
        </div>
      </article>
    </div>
  </section>

  <section class="section results" id="results">
    <div class="results-text">
      <span class="pill">Our impact</span>
      <h2 class="grad">Organizations that<br>stay organized</h2>
      <p class="sub">From a five-person club to a whole student government, teams get more done with less chasing.</p>
    </div>
    <div class="tiles">
      <?php foreach ($stats as $i => $s): ?>
        <div class="tile t<?= $i ?>"><strong><span data-count="<?= $s[0] ?>">0</span><?= $s[1] ?></strong><small><?= e($s[2]) ?></small></div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="section" id="organizations">
    <span class="pill">Top organizations</span>
    <h2 class="grad">Our most active<br>organizations</h2>
    <p class="sub">These three lead in activity, attendance and tasks finished on time.</p>
    <div class="orgs">
      <?php foreach ($topOrgs as $o): ?>
        <article class="org rank-<?= (int)$o['rank'] ?>">
          <span class="rank" aria-label="Ranked <?= e($o['place']) ?>"><?= e($o['place']) ?></span>
          <div class="emblem">
            <?php if (file_exists(__DIR__ . '/' . $o['logo'])): ?>
              <img src="<?= e($o['logo']) ?>" alt="<?= e($o['name']) ?> logo">
            <?php else: ?>
              <span><?= e($o['name']) ?></span>
            <?php endif; ?>
          </div>
          <h3><?= e($o['name']) ?></h3>
          <p><?= e(sprintf('Official organization on %s.', $brand)) ?></p>
          <div class="meta"><div><b><?= e($o['members']) ?></b><small>Members</small></div><div><b><?= e($o['events']) ?></b><small>Events this term</small></div></div>
          <a href="<?= $o['rank'] === 1 ? 'login.php' : '#' ?>" class="btn <?= $o['rank'] === 1 ? 'btn-dark' : 'btn-light' ?>">View organization</a>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="section">
    <span class="pill">Reviews</span>
    <h2 class="grad">What officers and<br>advisers say</h2>
    <div class="carousel" id="carousel">
      <?php foreach ($reviews as $r): ?>
        <figure class="review">
          <blockquote><?= e($r[2]) ?></blockquote>
          <figcaption><span class="avatar"><?= e($r[0][0]) ?></span><div><b><?= e($r[0]) ?></b><small><?= e($r[1]) ?></small></div></figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
    <div class="arrows"><button id="prev" aria-label="Previous">←</button><button id="next" aria-label="Next">→</button></div>
  </section>

  <section class="section faq" id="faq">
    <div>
      <span class="pill">FAQ</span>
      <h2 class="grad">Your questions<br>answered</h2>
      <p class="sub">Can't find what you need? Email support and we'll reply within a day.</p>
    </div>
    <div class="acc">
      <?php foreach ($faqs as $i => $f): ?>
        <div class="item<?= $i === 1 ? ' open' : '' ?>">
          <button aria-expanded="<?= $i === 1 ? 'true' : 'false' ?>"><?= e($f[0]) ?><i></i></button>
          <div class="body"><p><?= e($f[1]) ?></p></div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
</main>

<footer>
  <div class="foot">
    <div><a class="logo" href="#top"><span class="dot"></span><?= e($brand) ?></a><p>One shared space for school organizations and clubs.</p><a href="register.php" class="btn btn-light btn-sm">Create your organization</a></div>
    <div><b>Legal</b><a href="privacy.php">Privacy</a><a href="#">Terms</a></div>
    <div><b>Menu</b><?php foreach ($nav as $l => $h): ?><a href="<?= $h ?>"><?= e($l) ?></a><?php endforeach; ?></div>
    <div><b>Social</b><a href="#">Facebook</a><a href="#">Instagram</a><a href="#">YouTube</a></div>
  </div>
  <div class="giant" aria-hidden="true"><?= e($brand) ?></div>
  <p class="copy">© <?= date('Y') ?> <?= e($brand) ?>. All rights reserved.</p>
</footer>

<script src="app.js?v=<?php echo (int)@filemtime(__DIR__ . '/app.js'); ?>"></script>
</body>
</html>
