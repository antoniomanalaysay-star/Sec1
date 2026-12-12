<?php
/* Step 2: verify the 6-digit code. Cannot be opened by typing the URL. */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/mailer.php';

if (!has_pending_otp()) redirect(LOGIN_PAGE);

$pending = $_SESSION['pending_otp'];
$uid = $pending['user_id'] !== null ? (int)$pending['user_id'] : null;
$email = (string)$pending['email'];
$purpose = (string)$pending['purpose'];
$token = (string)$pending['token'];

$user = null;
if ($uid !== null) {
    $s = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $s->execute([$uid]);
    $user = $s->fetch(PDO::FETCH_ASSOC) ?: null;
}

$labels = [
    'registration' => 'activate your account',
    'login' => 'complete your log-in',
    'reset' => 'reset your password',
];
$label = $labels[$purpose] ?? 'continue';
$maxAttempts = setting_int($pdo, 'otp_max_attempts', 3);
$error = '';
$cancelled = !empty($_SESSION['otp_cancelled']);
if ($cancelled && !is_post()) {
    $error = 'This code was cancelled. Request a new one.';
}

if (is_post()) {
    if (trim((string)($_POST['website'] ?? '')) !== '') redirect('otp.php');
    csrf_check();

    if (($_POST['action'] ?? '') === 'resend') {
        $status = otp_resend_status($pdo, $token, $purpose);
        if ($status['wait'] > 0) {
            $error = 'Please wait ' . $status['wait'] . ' seconds before requesting another code.';
        } elseif ($status['remaining'] <= 0) {
            $error = 'You have used the maximum of 3 resends for this 15-minute period.';
        } else {
            $code = issue_otp($pdo, $uid, $purpose, $token);
            record_otp_resend($pdo, $uid, $purpose, $token);
            if ($user) {
                send_otp_email($pdo, $user['email'], $code, $purpose, $uid);
            } else {
                log_event($pdo, 'OTP_SENT', null, null, 'purpose: ' . $purpose . '; delivery: no account (not sent)');
            }
            unset($_SESSION['otp_cancelled']);
            $cancelled = false;
            $_SESSION['otp_notice'] = 'A new code was issued.';
            redirect('otp.php');
        }
    } else {
        if ($cancelled) {
            $error = 'This code was cancelled. Request a new one.';
        } else {
            $code = preg_replace('/\D/', '', (string)($_POST['otp'] ?? ''));
            $row = current_otp($pdo, $token, $purpose);

            if (!$row || !empty($row['used_at']) || !empty($row['cancelled_at']) || (int)$row['seconds_left'] <= 0) {
                $error = 'This code is no longer valid. Request a new one.';
            } elseif (strlen($code) !== 6) {
                $error = 'Enter the 6-digit code from your email.';
            } elseif (password_verify($code, $row['code_hash'])) {
                consume_otp($pdo, (int)$row['id']);

                if ($purpose === 'registration' && $user) {
                    $pdo->prepare('UPDATE users SET is_active = 1 WHERE id = ?')->execute([$uid]);
                    log_event($pdo, 'ACCOUNT_VERIFIED', $user['username'], $uid, 'registration OTP verified');
                    clear_otp_session();
                    flash('success', 'Account created! Please log in.');
                    redirect(LOGIN_PAGE);
                }

                if ($purpose === 'login' && $user) {
                    complete_login($pdo, $user);
                    redirect('Dashboard.php');
                }

                if ($purpose === 'reset' && $user) {
                    $_SESSION['reset_user_id'] = $uid;
                    $_SESSION['reset_token'] = $token;
                    unset($_SESSION['pending_otp'], $_SESSION['otp_token'], $_SESSION['otp_cancelled']);
                    redirect('change_password.php');
                }

                /* Unknown reset account: behave the same as an invalid code. */
                $error = 'This code is no longer valid. Request a new one.';
            } else {
                $attempts = (int)$row['attempts'] + 1;
                $pdo->prepare('UPDATE otp_codes SET attempts = ? WHERE id = ?')->execute([$attempts, (int)$row['id']]);
                log_event($pdo, 'OTP_FAILED', $user['username'] ?? null, $uid, "$purpose code; attempt $attempts of $maxAttempts");

                if ($attempts >= $maxAttempts) {
                    cancel_otp($pdo, $token, $purpose);
                    $_SESSION['otp_cancelled'] = true;
                    $cancelled = true;
                    $error = 'That code was wrong. The code has been cancelled. Request a new one.';
                } else {
                    $error = 'Wrong code. Attempt ' . $attempts . ' of ' . $maxAttempts . ' before this code is cancelled.';
                }
            }
        }
    }
}

$row = current_otp($pdo, $token, $purpose);
$expiry = (!$cancelled && $row && empty($row['used_at']) && empty($row['cancelled_at']))
    ? max(0, (int)$row['seconds_left']) : 0;
$resend = otp_resend_status($pdo, $token, $purpose);
$notice = '';
if (!empty($_SESSION['otp_notice'])) { $notice = $_SESSION['otp_notice']; unset($_SESSION['otp_notice']); }

page_start('Verify code', 'visitor');
?>
<div class="auth-shell otp-shell">
    <?php echo auth_art_side('otp'); ?>

    <section class="form-side otp-side">
        <?php echo auth_brand('otp'); ?>
        <h1>Verification code</h1>
        <p class="subtitle">Use this code to <?php echo e($label); ?>.</p>

        <?php if ($error !== ''): ?><div class="flash error"><?php echo e($error); ?></div><?php endif; ?>
        <?php if ($notice !== ''): ?><div class="flash success"><?php echo e($notice); ?></div><?php endif; ?>
        <?php echo flash_render(); ?>

        <?php if ($expiry > 0): ?>
            <div class="lock-timer" data-expiry-countdown="<?php echo $expiry; ?>">
                Code expires in <span data-expiry-value><?php echo (int)ceil($expiry / 60); ?>:00</span>.
            </div>
        <?php endif; ?>

        <?php if (!$cancelled): ?>
            <form method="post" action="otp.php">
                <?php echo csrf_field(); ?>
                <div class="hp-field" aria-hidden="true">
                    <label for="website">Website</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                </div>
                <?php echo required_label('otp', '6-digit code'); ?>
                <input class="otp-input" type="text" id="otp" name="otp" inputmode="numeric"
                       pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required>
                <button type="submit" class="btn">Verify code</button>
            </form>
        <?php endif; ?>

        <form method="post" action="otp.php" class="mt16">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="resend">
            <?php if ($resend['remaining'] <= 0): ?>
                <button type="submit" class="btn ghost" disabled>Resend code</button>
            <?php elseif ($resend['wait'] > 0): ?>
                <button type="submit" class="btn ghost" data-countdown="<?php echo (int)$resend['wait']; ?>" data-done-text="You can request a new code." data-lock-disable>Resend code</button>
            <?php else: ?>
                <button type="submit" class="btn ghost">Resend code</button>
            <?php endif; ?>
            <span class="field-note"><?php echo (int)$resend['remaining']; ?> resend(s) left in 15 minutes.</span>
        </form>

        <p class="switch"><a href="logout.php">Cancel and return to log-in</a></p>
    </section>
</div>
<?php page_end(); ?>
