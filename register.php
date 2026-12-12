<?php
/* Registration: validates every field, then sends an activation OTP. */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/mailer.php';

$questions = [];
foreach ($pdo->query('SELECT code, question FROM auth_questions ORDER BY code') as $row) {
    $questions[$row['code']] = $row['question'];
}

$fields = [
    'id_number', 'first_name', 'middle_name', 'family_name', 'name_extension',
    'extension_other', 'birthdate', 'purok_street', 'barangay', 'municipality_city',
    'province', 'country', 'zip', 'email', 'username',
    'question1', 'answer1', 'question2', 'answer2', 'question3', 'answer3',
];
$values = [];
foreach ($fields as $f) $values[$f] = '';
$values['country'] = 'Philippines';
$values['consent'] = '';
$errors = [];

if (is_post()) {
    /* Honeypot: a filled hidden field is refused without any explanation. */
    if (trim((string)($_POST['website'] ?? '')) !== '') redirect('register.php');

    csrf_check();
    foreach ($fields as $f) $values[$f] = trim((string)($_POST[$f] ?? ''));
    $values['consent'] = (string)($_POST['consent'] ?? '');
    $age = calculate_age($values['birthdate']);

    if (!valid_id_number($values['id_number'])) {
        $errors['id_number'] = 'ID Number must be 000-00000 or 0000-00000 format.';
    } elseif (!id_available($pdo, $values['id_number'])) {
        $errors['id_number'] = 'That ID Number is already registered.';
    }

    foreach (['first_name' => 'First Name', 'middle_name' => 'Middle Name', 'family_name' => 'Family Name'] as $key => $label) {
        if ($key === 'middle_name' && $values[$key] === '') continue;
        if (!valid_name($values[$key], setting_int($pdo, 'name_max', 29))) {
            $errors[$key] = "$label must be 2-29 letters in Title Case, with single spaces, no all-capital words and no three identical letters in a row.";
        }
    }

    $extension = validate_extension($values['name_extension'], $values['extension_other'], setting_int($pdo, 'name_max', 29));
    if ($extension === null && ($values['name_extension'] !== '' || $values['extension_other'] !== '')) {
        $errors['name_extension'] = 'Choose Jr., Sr. or Other. If Other is chosen, type the exact extension (letters, periods and spaces only, at most 29 characters).';
    }

    if ($age === null) {
        $errors['birthdate'] = 'Birthdate must be a valid date.';
    } elseif ($age < setting_int($pdo, 'min_age', 18)) {
        $errors['birthdate'] = 'You must be at least 18 years old to register.';
    } elseif ($age > 120) {
        $errors['birthdate'] = 'Birthdate must be a real date within the last 120 years.';
    }

    foreach ([
        'purok_street' => 'Purok/Street', 'barangay' => 'Barangay',
        'municipality_city' => 'Municipality/City', 'province' => 'Province',
    ] as $key => $label) {
        if ($values[$key] === '' || mb_strlen($values[$key]) > 100) {
            $errors[$key] = "$label is required and must be at most 100 characters.";
        }
    }
    if (!valid_country($values['country'])) {
        $errors['country'] = 'Choose a Country from the list.';
    }
    if (!preg_match('/^\d{4,10}$/D', $values['zip'])) {
        $errors['zip'] = 'ZIP must contain 4 to 10 digits only.';
    }

    $email = normalize_email($values['email']);
    $values['email'] = $email;
    if (!valid_email($email)) {
        $errors['email'] = 'Enter a valid email address of at most 100 characters.';
    } elseif (!email_available($pdo, $email)) {
        $errors['email'] = 'That email address is already registered.';
    }

    if (!valid_username($values['username'])) {
        $errors['username'] = 'Username must be 6-20 letters only. Numbers are not allowed.';
    } elseif (!username_available($pdo, $values['username'])) {
        $errors['username'] = 'That username is already taken.';
    }

    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    if (!valid_password($password)) {
        $errors['password'] = 'Password must be 9-64 characters and include uppercase, lowercase, a number and a symbol.';
    }
    if ($password !== $confirm || $confirm === '') {
        $errors['confirm_password'] = 'Mismatch Password. Re-enter the same password.';
    }

    $securityCodes = [];
    for ($i = 1; $i <= 3; $i++) {
        $code = $values['question' . $i];
        if (!isset($questions[$code])) {
            $errors['question' . $i] = 'Choose a question from the list.';
        } elseif (in_array($code, $securityCodes, true)) {
            $errors['question' . $i] = 'Choose a question you have not already selected.';
        } else {
            $securityCodes[] = $code;
        }

        if (!valid_auth_answer($values['answer' . $i])) {
            $errors['answer' . $i] = 'Answer must be 2-50 letters and single spaces only.';
        }
    }

    if ($values['consent'] !== '1') {
        $errors['consent'] = 'You must agree to the Privacy Notice before registering.';
    }

    if (!captcha_verify((string)($_POST['captcha'] ?? ''))) {
        $errors['captcha'] = 'The CAPTCHA code is incorrect. Enter the characters shown in the image.';
        log_event($pdo, 'CAPTCHA_FAILED', $values['username'] !== '' ? $values['username'] : null, null, 'registration CAPTCHA incorrect');
    }

    if (!$errors) {
        try {
            $s = $pdo->prepare(
                'INSERT INTO users
                 (id_number, username, email, password_hash, first_name, middle_name, family_name,
                  name_extension, birthdate, age, purok_street, barangay, municipality_city,
                  province, country, zip, auth_q2_hash, auth_q5_hash, auth_q7_hash,
                  consent_at, is_admin, is_active, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 0, 0, NOW())'
            );
            $s->execute([
                $values['id_number'], $values['username'], $email,
                password_hash($password, PASSWORD_DEFAULT),
                normalize_name($values['first_name']),
                $values['middle_name'] !== '' ? normalize_name($values['middle_name']) : null,
                normalize_name($values['family_name']),
                $extension,
                $values['birthdate'], $age,
                $values['purok_street'], $values['barangay'], $values['municipality_city'],
                $values['province'], $values['country'], $values['zip'],
                auth_answer_hash($values['answer1']),
                auth_answer_hash($values['answer2']),
                auth_answer_hash($values['answer3']),
            ]);
            $uid = (int)$pdo->lastInsertId();
            save_user_secret($pdo, $uid, 'purok_street', $values['purok_street']);
            save_user_secret($pdo, $uid, 'auth_question_codes', json_encode([
                $values['question1'], $values['question2'], $values['question3'],
            ]));
            log_event($pdo, 'REGISTERED', $values['username'], $uid, 'id ' . $values['id_number'] . '; awaiting OTP activation');

            begin_otp_session($uid, $email, 'registration');
            $code = issue_otp($pdo, $uid, 'registration', (string)$_SESSION['pending_otp']['token']);
            send_otp_email($pdo, $email, $code, 'registration', $uid);
            redirect('otp.php');
        } catch (PDOException $ex) {
            error_log('Registration insert failed: ' . $ex->getMessage());
            $errors['id_number'] = 'Registration could not be completed. Check the ID Number and try again.';
        }
    }
}

$stepLabels = [
    1 => 'Account',
    2 => 'Full name',
    3 => 'Birthdate & address',
    4 => 'Security questions',
    5 => 'Final check',
];
$toastLabels = [
    'id_number' => 'ID Number', 'username' => 'Username', 'email' => 'Email',
    'password' => 'Password', 'confirm_password' => 'Re-enter Password',
    'first_name' => 'First Name', 'middle_name' => 'Middle Name', 'family_name' => 'Family Name',
    'name_extension' => 'Name Extension', 'birthdate' => 'Birthdate',
    'purok_street' => 'Purok/Street', 'barangay' => 'Barangay',
    'municipality_city' => 'Municipality/City', 'province' => 'Province',
    'country' => 'Country', 'zip' => 'ZIP',
    'question1' => 'First security question', 'answer1' => 'First security answer',
    'question2' => 'Second security question', 'answer2' => 'Second security answer',
    'question3' => 'Third security question', 'answer3' => 'Third security answer',
    'captcha' => 'CAPTCHA', 'consent' => 'Privacy Notice',
];
$stepFields = [
    1 => ['id_number', 'username', 'email', 'password', 'confirm_password'],
    2 => ['first_name', 'middle_name', 'family_name', 'name_extension', 'extension_other'],
    3 => ['birthdate', 'purok_street', 'barangay', 'municipality_city', 'province', 'country', 'zip'],
    4 => ['question1', 'answer1', 'question2', 'answer2', 'question3', 'answer3'],
    5 => ['captcha', 'consent'],
];
$initialStep = 1;
foreach ($stepFields as $n => $keys) {
    if (array_intersect(array_keys($errors), $keys)) { $initialStep = $n; break; }
}

/* Question 2 appears after answer 1; question 3 appears after answer 2. */
$seqVisible = [
    1 => true,
    2 => $values['answer1'] !== '',
    3 => $values['answer1'] !== '' && $values['answer2'] !== '',
];
$questionOptions = function (int $index) use ($questions, $values): string {
    $html = '<option value="">Choose a question</option>';
    $earlier = [];
    for ($j = 1; $j < $index; $j++) $earlier[] = $values['question' . $j];
    foreach ($questions as $code => $text) {
        $selected = $values['question' . $index] === $code ? ' selected' : '';
        $disabled = in_array($code, $earlier, true) ? ' disabled' : '';
        $html .= '<option value="' . e($code) . '"' . $selected . $disabled . '>'
               . e($text) . '</option>';
    }
    return $html;
};
$ordinal = ['', 'First', 'Second', 'Third'];

page_start('Register', 'register');
?>
<div class="auth-shell register-shell">
    <div class="reg-toasts" data-reg-toasts aria-live="polite">
        <?php foreach ($errors as $field => $message): ?>
            <div class="reg-toast" role="alert">
                <span class="reg-toast-mark" aria-hidden="true">!</span>
                <div class="reg-toast-body">
                    <strong><?php echo e($toastLabels[$field] ?? 'Check this field'); ?></strong>
                    <span><?php echo e($message); ?></span>
                </div>
                <button type="button" class="reg-toast-close" aria-label="Dismiss notification">&times;</button>
            </div>
        <?php endforeach; ?>
    </div>

    <?php echo auth_art_side('register'); ?>

    <section class="form-side register-side">
        <?php echo auth_brand('register'); ?>
        <h1>Create your account</h1>
        <p class="subtitle">Fields marked <span class="required">*</span> are required. Optional fields are marked <span class="optional">optional</span>.</p>

        <form method="post" action="register.php" class="register-form"
              data-reg-wizard data-reg-start-step="<?php echo $initialStep; ?>">
        <?php echo csrf_field(); ?>
        <div class="hp-field" aria-hidden="true">
            <label for="website">Website</label>
            <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>

        <ol class="reg-steps" aria-label="Registration progress">
            <?php foreach ($stepLabels as $n => $label): ?>
                <li class="reg-step" data-reg-marker="<?php echo $n; ?>">
                    <button type="button" class="reg-step-button" data-reg-goto="<?php echo $n; ?>"
                            aria-label="Step <?php echo $n; ?>: <?php echo e($label); ?>">
                        <span class="reg-step-star"><?php echo orgbit_star('reg-step-' . $n); ?></span>
                        <span class="reg-step-label"><?php echo e($label); ?></span>
                    </button>
                </li>
            <?php endforeach; ?>
        </ol>

        <div class="reg-block" data-reg-step="1">
            <h3>Account and verification</h3>
            <div class="reg-grid cols-3">
                <div class="reg-field">
                    <?php echo required_label('id_number', 'ID Number'); ?>
                    <input type="text" id="id_number" name="id_number" placeholder="0000-00000" maxlength="10"
                           pattern="[0-9]{3,4}-[0-9]{5}" title="Use 000-00000 or 0000-00000"
                           value="<?php echo e($values['id_number']); ?>" required>
                    <?php echo field_error($errors, 'id_number'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('username', 'Username'); ?>
                    <input type="text" id="username" name="username" maxlength="20" autocomplete="username"
                           pattern="[A-Za-z]{6,20}" title="6-20 letters only, no numbers"
                           data-username-check value="<?php echo e($values['username']); ?>" required>
                    <p class="field-note" data-username-status></p>
                    <?php echo field_error($errors, 'username'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('email', 'Email'); ?>
                    <input type="email" id="email" name="email" maxlength="100" autocomplete="email"
                           value="<?php echo e($values['email']); ?>" required>
                    <?php echo field_error($errors, 'email'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('password', 'Password'); ?>
                    <div class="password-wrap">
                        <input type="password" id="password" name="password" maxlength="64" autocomplete="new-password"
                               data-password-meter required>
                        <?php echo password_toggle_button('password'); ?>
                    </div>
                    <div class="meter"><div class="meter-bar" data-meter-bar></div></div>
                    <p class="meter-text">Strength: <span data-meter-text>Weak</span></p>
                    <p class="field-note">Use uppercase, lowercase, a number and a symbol.</p>
                    <?php echo field_error($errors, 'password'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('confirm_password', 'Re-enter Password'); ?>
                    <div class="password-wrap">
                        <input type="password" id="confirm_password" name="confirm_password" maxlength="64"
                               autocomplete="new-password" data-confirm-password required>
                        <?php echo password_toggle_button('confirm_password'); ?>
                    </div>
                    <p class="field-note" data-confirm-note></p>
                    <?php echo field_error($errors, 'confirm_password'); ?>
                </div>

            </div>
        </div>

        <div class="reg-block" data-reg-step="2">
            <h3>Full name</h3>
            <div class="reg-grid cols-4">
                <div class="reg-field">
                    <?php echo required_label('first_name', 'First Name'); ?>
                    <input type="text" id="first_name" name="first_name" maxlength="29"
                           value="<?php echo e($values['first_name']); ?>" required>
                    <?php echo field_error($errors, 'first_name'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('middle_name', 'Middle Name', 'optional'); ?>
                    <input type="text" id="middle_name" name="middle_name" maxlength="29"
                           value="<?php echo e($values['middle_name']); ?>">
                    <?php echo field_error($errors, 'middle_name'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('family_name', 'Family Name'); ?>
                    <input type="text" id="family_name" name="family_name" maxlength="29"
                           value="<?php echo e($values['family_name']); ?>" required>
                    <?php echo field_error($errors, 'family_name'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('name_extension', 'Name Extension', 'optional'); ?>
                    <select id="name_extension" name="name_extension">
                        <option value="">No extension</option>
                        <option value="Jr."<?php echo $values['name_extension'] === 'Jr.' ? ' selected' : ''; ?>>Jr.</option>
                        <option value="Sr."<?php echo $values['name_extension'] === 'Sr.' ? ' selected' : ''; ?>>Sr.</option>
                        <option value="Other"<?php echo $values['name_extension'] === 'Other' ? ' selected' : ''; ?>>Other</option>
                    </select>
                    <div class="extension-other-field" data-extension-other<?php echo $values['name_extension'] === 'Other' ? '' : ' hidden'; ?>>
                        <?php echo required_label('extension_other', 'If Other, type it', 'optional'); ?>
                        <input type="text" id="extension_other" name="extension_other" maxlength="29"
                               value="<?php echo e($values['extension_other']); ?>">
                    </div>
                    <?php echo field_error($errors, 'name_extension'); ?>
                </div>
            </div>
        </div>

        <div class="reg-block" data-reg-step="3">
            <h3>Birthdate and address</h3>
            <div class="reg-grid cols-4">
                <div class="reg-field">
                    <?php echo required_label('birthdate', 'Birthdate'); ?>
                    <input type="date" id="birthdate" name="birthdate" data-birthdate
                           value="<?php echo e($values['birthdate']); ?>" required>
                    <?php echo field_error($errors, 'birthdate'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('age', 'Age'); ?>
                    <input type="text" id="age" name="age" data-age value="<?php echo e($age ?? ''); ?>" readonly>
                </div>

                <div class="reg-field">
                    <?php echo required_label('purok_street', 'Purok/Street'); ?>
                    <input type="text" id="purok_street" name="purok_street" maxlength="100"
                           value="<?php echo e($values['purok_street']); ?>" required>
                    <?php echo field_error($errors, 'purok_street'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('barangay', 'Barangay'); ?>
                    <input type="text" id="barangay" name="barangay" maxlength="100"
                           value="<?php echo e($values['barangay']); ?>" required>
                    <?php echo field_error($errors, 'barangay'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('municipality_city', 'Municipality/City'); ?>
                    <input type="text" id="municipality_city" name="municipality_city" maxlength="100"
                           value="<?php echo e($values['municipality_city']); ?>" required>
                    <?php echo field_error($errors, 'municipality_city'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('province', 'Province'); ?>
                    <input type="text" id="province" name="province" maxlength="100"
                           value="<?php echo e($values['province']); ?>" required>
                    <?php echo field_error($errors, 'province'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('country', 'Country'); ?>
                    <select id="country" name="country" required>
                        <?php foreach (country_options() as $country): ?>
                            <option value="<?php echo e($country); ?>"<?php echo $values['country'] === $country ? ' selected' : ''; ?>><?php echo e($country); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php echo field_error($errors, 'country'); ?>
                </div>

                <div class="reg-field">
                    <?php echo required_label('zip', 'ZIP'); ?>
                    <input type="text" id="zip" name="zip" maxlength="10" inputmode="numeric"
                           pattern="[0-9]{4,10}" title="4 to 10 digits only"
                           value="<?php echo e($values['zip']); ?>" required>
                    <?php echo field_error($errors, 'zip'); ?>
                </div>
            </div>
        </div>

        <div class="reg-block" data-reg-step="4">
            <h3>Security questions</h3>
            <p class="field-note">Choose a question, answer it, then the next question will appear.</p>
            <div class="reg-question-grid" data-seq-group>
                <?php for ($i = 1; $i <= 3; $i++): ?>
                    <?php $shown = $seqVisible[$i]; ?>
                    <div class="reg-question-block reg-field" data-seq-block="<?php echo $i; ?>"<?php echo $shown ? '' : ' hidden'; ?>>
                        <div class="reg-question-field">
                            <?php echo required_label('question' . $i, $ordinal[$i] . ' question'); ?>
                            <select id="question<?php echo $i; ?>" name="question<?php echo $i; ?>"
                                    data-seq-select="<?php echo $i; ?>"<?php echo $shown ? '' : ' disabled'; ?> required>
                                <?php echo $questionOptions($i); ?>
                            </select>
                            <?php echo field_error($errors, 'question' . $i); ?>
                        </div>
                        <div class="reg-question-field">
                            <?php echo required_label('answer' . $i, $ordinal[$i] . ' answer'); ?>
                            <input type="text" id="answer<?php echo $i; ?>" name="answer<?php echo $i; ?>"
                                   maxlength="50" data-seq-answer="<?php echo $i; ?>"
                                   value="<?php echo e($values['answer' . $i]); ?>"<?php echo $shown ? '' : ' disabled'; ?> required>
                            <?php echo field_error($errors, 'answer' . $i); ?>
                        </div>
                        <?php if ($i < 3): ?>
                            <p class="field-note" data-seq-hint<?php echo $seqVisible[$i + 1] ? ' hidden' : ''; ?>>
                                Type your answer to reveal the next question.
                            </p>
                        <?php endif; ?>
                    </div>
                <?php endfor; ?>
            </div>
        </div>

        <div class="reg-block captcha-block" data-reg-step="5">
            <h3>Final check</h3>
            <div class="reg-field">
                <?php echo required_label('captcha', 'CAPTCHA'); ?>
                <div class="captcha-row">
                    <input type="text" id="captcha" name="captcha" data-captcha-input maxlength="6"
                           autocomplete="off" placeholder="Enter the 6 characters" required>
                    <img class="captcha-img" data-captcha-image src="captcha.php" alt="CAPTCHA code"
                         data-captcha-refresh title="Click for a new code">
                    <button type="button" class="captcha-refresh" data-captcha-refresh>New code</button>
                </div>
                <?php echo field_error($errors, 'captcha'); ?>
            </div>

            <div class="check-row">
                <input type="checkbox" id="consent" name="consent" value="1"<?php echo $values['consent'] === '1' ? ' checked' : ''; ?> required>
                <label for="consent">I have read and agree to the <a href="privacy.php" target="_blank" rel="noopener noreferrer">Privacy Notice</a>.</label>
            </div>
            <?php echo field_error($errors, 'consent'); ?>
        </div>

        <div class="reg-nav">
            <button type="button" class="btn ghost" data-reg-prev hidden>Back</button>
            <span class="reg-step-count" data-reg-count>Step 1 of 5</span>
            <button type="button" class="btn" data-reg-next hidden>Next</button>
            <button type="submit" class="btn" data-reg-submit>Create account</button>
        </div>
        </form>

        <p class="switch">Already registered? <a href="login.php">Log in</a></p>
    </section>
</div>
<?php page_end(); ?>
