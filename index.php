<?php
/* Orgbit Stage 2: public landing page. */
require_once __DIR__ . '/config.php';
$signedIn = !empty($_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(APP_NAME) ?> - Run your organization in one place</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="app.css">
</head>
<body class="landing">
<header class="nav">
    <a class="logo" href="index.php"><span class="dot"></span><?= e(APP_NAME) ?></a>
    <nav>
        <a href="#features">Features</a>
        <a href="#how">How it works</a>
    </nav>
    <div class="nav-actions">
        <?php if ($signedIn): ?>
            <a class="btn btn-light btn-sm" href="dashboard.php">Go to dashboard</a>
        <?php else: ?>
            <a class="link" href="login.php">Sign in</a>
            <a class="btn btn-light btn-sm" href="register.php">Sign up</a>
        <?php endif; ?>
    </div>
</header>

<main>
    <section class="hero">
        <div class="stars">
            <div class="s s1"><?= orgbit_star_landing('a') ?></div>
            <div class="s s2"><?= orgbit_star_landing('b') ?></div>
            <div class="s s3"><?= orgbit_star_landing('c') ?></div>
        </div>
        <span class="pill"><b>Stage 2</b> Halfway build</span>
        <h1 class="grad">Run your<br>organization in one place</h1>
        <p>Announcements, events, comments and members for school organizations and clubs.</p>
        <div class="row">
            <a href="register.php" class="btn btn-light">Create your account</a>
            <a href="login.php" class="btn btn-dark">Sign in</a>
        </div>
        <p class="demo-line">Demo: <b>admin@orgbit.test</b> / <b>Admin123!</b></p>
    </section>

    <section class="section" id="features">
        <span class="pill">Features</span>
        <h2 class="grad">Halfway to the<br>finished system</h2>
        <p class="sub">This build already adds the security and collaboration basics that were missing from the prototype.</p>
        <div class="bento">
            <article class="card feature-card">
                <span class="feature-num">01</span>
                <h3>Organizations &amp; roles</h3>
                <p>Create or join with a code, then give officers permission to post announcements, manage events or handle members.</p>
            </article>
            <article class="card feature-card">
                <span class="feature-num">02</span>
                <h3>Richer updates</h3>
                <p>Announcements support images and comments, and every event lands on a month calendar with meeting links.</p>
            </article>
            <article class="card feature-card">
                <span class="feature-num">03</span>
                <h3>Security basics</h3>
                <p>CSRF tokens, CAPTCHA, login lockouts, hashed security questions and an activity log for administrators.</p>
            </article>
        </div>
    </section>

    <section class="section how" id="how">
        <div>
            <span class="pill">How it works</span>
            <h2 class="grad">Three steps</h2>
            <p class="sub">The same flow as the final stage, with a few features still to be added.</p>
        </div>
        <ol class="steps">
            <li><b>Create an account.</b> Choose two security questions for password recovery.</li>
            <li><b>Create or join an organization.</b> Owners share a six-character join code.</li>
            <li><b>Work together.</b> Post updates, comment, and schedule events or meetings.</li>
        </ol>
    </section>

    <section class="section cta">
        <h2 class="grad">Ready to get organized?</h2>
        <p class="sub">Create an account and make your first organization.</p>
        <a href="register.php" class="btn btn-light">Get started</a>
    </section>
</main>

<footer class="landing-footer">
    <span><?= e(APP_NAME) ?> - <?= e(APP_STAGE) ?> for a school project.</span>
    <a href="login.php">Sign in</a>
</footer>
</body>
</html>
<?php
/* Small landing-only star mark (kept here to keep the index self-contained). */
function orgbit_star_landing(string $id): string
{
    $g = 'g' . preg_replace('/[^A-Za-z0-9]/', '', $id);
    return '<svg viewBox="0 0 100 100" aria-hidden="true"><defs><linearGradient id="' . $g . '" x1="0" y1="0" x2="1" y2="1">'
        . '<stop offset="0" stop-color="#fff"/><stop offset=".5" stop-color="#555"/><stop offset="1" stop-color="#d8d8d8"/>'
        . '</linearGradient></defs><path d="M50 0C54 30 70 46 100 50 70 54 54 70 50 100 46 70 30 54 0 50 30 46 46 30 50 0Z"'
        . ' fill="#0a0a0a" stroke="url(#' . $g . ')" stroke-width="3"/></svg>';
}
?>
