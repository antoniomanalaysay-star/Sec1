<?php
/* Privacy Notice required by the registration consent checkbox. */
require_once __DIR__ . '/bootstrap.php';

page_start('Privacy Notice', 'visitor');
?>
<div class="auth-shell privacy-shell">
    <?php echo auth_art_side('privacy'); ?>

    <section class="form-side privacy-side">
        <?php echo auth_brand('privacy'); ?>
        <h1>Privacy Notice</h1>
        <p class="subtitle">Last updated <?php echo e(date('F j, Y')); ?></p>

        <div class="form-section">
            <h3>What we collect</h3>
            <p class="privacy-copy">We collect your ID number, full name, birthdate, address, email address, username, hashed password, lowercased-and-hashed answers to Q2, Q5 and Q7, and the time you consented to this notice. One address field is encrypted with AES-256 using a random IV.</p>
        </div>

        <div class="form-section">
            <h3>Why we collect it</h3>
            <p class="privacy-copy">Your details create and protect your account. Security questions support password recovery. Hashed passwords and one-time codes allow secure sign-in without storing readable secrets.</p>
        </div>

        <div class="form-section">
            <h3>Activity logs</h3>
            <p class="privacy-copy">We record event type, entered username, user ID, IP address, browser user-agent, brief details and timestamp. These records are read-only and are used to detect abuse and investigate security incidents.</p>
        </div>

        <div class="form-section">
            <h3>Email</h3>
            <p class="privacy-copy">We email one-time codes and security alerts. Codes expire in 3 minutes. Alert emails never contain your password.</p>
        </div>

        <div class="form-section">
            <h3>Your choices</h3>
            <p class="privacy-copy">Registration requires your consent. You may ask the administrator about your records. Passing fake CAPTCHA, hidden field or CSRF checks will not create an account.</p>
        </div>

        <p class="switch"><a href="register.php">Back to registration</a></p>
    </section>
</div>
<?php page_end(); ?>
