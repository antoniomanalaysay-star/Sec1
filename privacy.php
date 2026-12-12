<?php
/* Stage 2 privacy notice used by the registration consent checkbox. */
require_once __DIR__ . '/config.php';
page_start('Privacy Notice');
?>
<div class="auth-wrap">
    <div class="auth-art" aria-hidden="true">
        <div class="auth-star s-a"><?= orgbit_star('privacy-a') ?></div>
        <div class="auth-star s-b"><?= orgbit_star('privacy-b') ?></div>
    </div>

    <section class="auth-card wide">
        <div class="auth-brand">
            <div class="brand-mark"><?= orgbit_star('privacy-brand') ?></div>
            <span><?= e(APP_NAME) ?></span>
        </div>
        <h1>Privacy Notice</h1>
        <p class="subtitle">Last updated <?= e(date('F j, Y')) ?></p>

        <div class="privacy-block">
            <h3>What we collect</h3>
            <p>Username, email address, a hashed password, two security questions and hashed answers, plus the time you agreed to this notice.</p>
        </div>
        <div class="privacy-block">
            <h3>Why we collect it</h3>
            <p>Your details create and protect your account. The security questions are used to recover the account when you forget your password.</p>
        </div>
        <div class="privacy-block">
            <h3>Activity logs</h3>
            <p>We record event type, entered username, user ID, IP address, browser user-agent, details and timestamp. Administrators use the log to investigate abuse.</p>
        </div>
        <div class="privacy-block">
            <h3>What the final stage adds</h3>
            <p>Email verification codes, encrypted profile fields, IP blocking and a read-only security dashboard are added in the final version.</p>
        </div>
        <p class="switch"><a href="register.php">Back to registration</a></p>
    </section>
</div>
<?php page_end(); ?>
