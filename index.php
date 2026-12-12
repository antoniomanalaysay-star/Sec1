<?php
/* CampusConnect prototype: public landing page. */
require_once __DIR__ . '/config.php';

$signedIn = !empty($_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(APP_NAME) ?> - One place for your school organizations</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="landing">
<header class="landing-nav">
    <a class="brand" href="index.php"><span class="brand-mark">C</span><?= e(APP_NAME) ?></a>
    <nav>
        <a href="#features">Features</a>
        <a href="#how">How it works</a>
        <?php if ($signedIn): ?>
            <a href="dashboard.php" class="btn btn-sm">Go to dashboard</a>
        <?php else: ?>
            <a href="login.php">Sign in</a>
            <a href="register.php" class="btn btn-sm">Create account</a>
        <?php endif; ?>
    </nav>
</header>

<section class="hero">
    <span class="eyebrow">Stage 1 - working prototype</span>
    <h1>Run your student organization without the group-chat chaos.</h1>
    <p>CampusConnect gives officers and members one shared space for announcements, events and the member list.</p>
    <div class="hero-actions">
        <a href="register.php" class="btn">Create your account</a>
        <a href="login.php" class="btn btn-ghost">Sign in</a>
    </div>
    <div class="hero-note">Demo login: <b>admin@campusconnect.test</b> / <b>Campus123!</b></div>
</section>

<section class="features" id="features">
    <h2>Everything the prototype can do</h2>
    <div class="feature-grid">
        <article class="feature">
            <div class="feature-icon">01</div>
            <h3>Organizations</h3>
            <p>Create a student organization, get a join code, and let members join in seconds.</p>
        </article>
        <article class="feature">
            <div class="feature-icon">02</div>
            <h3>Announcements</h3>
            <p>Officers post updates that every member can see in one organized feed.</p>
        </article>
        <article class="feature">
            <div class="feature-icon">03</div>
            <h3>Events</h3>
            <p>Schedule events and meetings with a date, time and place everyone can check.</p>
        </article>
    </div>
</section>

<section class="how" id="how">
    <div>
        <h2>How it works</h2>
        <p class="muted">Three simple steps, exactly like the finished system but with fewer features.</p>
    </div>
    <ol class="steps">
        <li><b>Create an account.</b> Sign up with a username, email and password.</li>
        <li><b>Create or join an organization.</b> Owners share a six-character join code.</li>
        <li><b>Post and plan.</b> Publish announcements and schedule the next event.</li>
    </ol>
</section>

<footer class="landing-footer">
    <span><?= e(APP_NAME) ?> - Stage 1 prototype for a school project.</span>
    <a href="login.php">Sign in</a>
</footer>
</body>
</html>
