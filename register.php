
<?php

require_once 'config/database.php';

$error = "";
$success = "";

$full_name = "";
$email = "";
$phone_number = "";
$date_of_birth = "";
$gender = "";
$address = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";
    $phone_number = trim($_POST["phone_number"] ?? "");
    $date_of_birth = $_POST["date_of_birth"] ?? "";
    $gender = $_POST["gender"] ?? "";
    $address = trim($_POST["address"] ?? "");

    // Validate registration information
    if (
        empty($full_name) || empty($email) ||
        empty($password) || empty($phone_number) ||
        empty($date_of_birth) || empty($gender) ||
        empty($address)
    ) {
        $error = "Please complete all required fields.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";

    } elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";

    } elseif ($password !== $confirm_password) {
        $error = "Password and confirm password do not match.";

    } elseif (!preg_match('/^[0-9+\-\s()]{8,20}$/', $phone_number)) {
        $error = "Please enter a valid phone number.";

    } elseif (!in_array($gender, ["Male", "Female"], true)) {
        $error = "Please select a valid gender.";

    } else {

        $dob = DateTime::createFromFormat('!Y-m-d', $date_of_birth);
        $date_errors = DateTime::getLastErrors();

        $valid_dob = $dob &&
            $dob->format('Y-m-d') === $date_of_birth &&
            (!$date_errors ||
                ($date_errors['warning_count'] === 0 &&
                 $date_errors['error_count'] === 0));

        if (!$valid_dob || $date_of_birth > date('Y-m-d')) {

            $error = "Please enter a valid date of birth.";

        } else {

            try {

                // Start database transaction
                $conn->begin_transaction();

                // Hash the password
                $password_hash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Insert account into USER table
                $stmt = $conn->prepare(
                    "INSERT INTO `USER`
                    (full_name, email, password_hash, phone_number, role)
                    VALUES (?, ?, ?, ?, 'Patient')"
                );

                $stmt->bind_param(
                    "ssss",
                    $full_name,
                    $email,
                    $password_hash,
                    $phone_number
                );

                $stmt->execute();
                $user_id = $conn->insert_id;
                $stmt->close();

                // Insert patient profile into PATIENT table
                $stmt = $conn->prepare(
                    "INSERT INTO PATIENT
                    (user_id, date_of_birth, gender, address)
                    VALUES (?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "isss",
                    $user_id,
                    $date_of_birth,
                    $gender,
                    $address
                );

                $stmt->execute();
                $stmt->close();

                // Save both records
                $conn->commit();

                $success = "Registration successful! You can now login.";

                // Clear form values after successful registration
                $full_name = "";
                $email = "";
                $phone_number = "";
                $date_of_birth = "";
                $gender = "";
                $address = "";

            } catch (mysqli_sql_exception $e) {

                // Undo both inserts if an error occurs
                $conn->rollback();

                if ($e->getCode() == 1062) {
                    $error = "This email address is already registered.";
                } else {
                    $error = "Registration failed. Please try again.";
                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>MediTrack | Patient Registration</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #f3f6fc;
            color: #172b4d;
            min-height: 100vh;
        }

        .page-wrapper {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 35px;
        }

        .main-container {
            width: 100%;
            max-width: 1250px;
            min-height: 760px;
            display: grid;
            grid-template-columns: 0.85fr 1.15fr;
            background: #ffffff;
            border-radius: 25px;
            overflow: hidden;
            box-shadow: 0 20px 65px rgba(31, 55, 100, 0.10);
        }

        /* LEFT PANEL */

        .brand-panel {
            position: relative;
            overflow: hidden;
            padding: 55px 45px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            color: white;
            background: linear-gradient(
                145deg,
                #172f70,
                #244a9c 60%,
                #3476bd
            );
        }

        .brand-panel::before {
            content: "";
            position: absolute;
            width: 370px;
            height: 370px;
            border-radius: 50%;
            background: rgba(255,255,255,0.055);
            top: -130px;
            right: -120px;
        }

        .brand-panel::after {
            content: "";
            position: absolute;
            width: 280px;
            height: 280px;
            border-radius: 50%;
            background: rgba(255,255,255,0.05);
            bottom: -120px;
            left: -100px;
        }

        .brand-content,
        .brand-footer {
            position: relative;
            z-index: 1;
        }

        .brand-logo {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 22px;
            max-width: 100%;
        }

        .brand-logo img {
            display: block;
            width: 124px;
            height: 124px;
            flex: 0 0 124px;
            object-fit: contain;
            background: #ffffff;
            border: 1px solid rgba(255,255,255,0.35);
            border-radius: 19px;
            padding: 8px;
            box-shadow: 0 12px 28px rgba(8, 24, 62, 0.20);
        }

        .brand-logo-copy {
            min-width: 0;
            max-width: 250px;
        }

        .brand-logo-copy .brand-kicker {
            display: block;
            margin-bottom: 9px;
            color: #b9dcff;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
        }

        .brand-logo-copy h1 {
            margin: 0 0 8px;
            color: #ffffff;
            font-size: 23px;
            line-height: 1.15;
            font-weight: 800;
            letter-spacing: -0.7px;
        }

        .brand-logo-copy p {
            margin: 0;
            color: #dce9ff;
            font-size: 11px;
            line-height: 1.65;
        }

        .brand-logo-copy .brand-tagline {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            margin-top: 11px;
            color: #ffffff;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: .55px;
        }

        .brand-logo-copy .brand-tagline::before {
            content: "";
            display: inline-block;
            width: 19px;
            height: 2px;
            border-radius: 3px;
            background: #83d5ff;
        }

        .brand-heading {
            margin-top: 75px;
        }

        .eyebrow {
            display: inline-block;
            padding: 8px 13px;
            border-radius: 30px;
            background: rgba(255,255,255,0.13);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1.3px;
            text-transform: uppercase;
            margin-bottom: 22px;
        }

        .brand-heading h2 {
            font-size: 36px;
            line-height: 1.3;
            font-weight: 800;
            letter-spacing: -1.2px;
            margin-bottom: 18px;
        }

        .brand-heading p {
            color: #dce7ff;
            font-size: 13px;
            line-height: 1.9;
        }

        /* BENEFITS */

        .benefit-list {
            display: grid;
            gap: 15px;
            margin-top: 45px;
        }

        .benefit-item {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 15px;
            border-radius: 13px;
            background: rgba(255,255,255,0.10);
            border: 1px solid rgba(255,255,255,0.12);
        }

        .benefit-icon {
            width: 41px;
            height: 41px;
            flex-shrink: 0;
            border-radius: 11px;
            background: rgba(255,255,255,0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
        }

        .benefit-item h3 {
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .benefit-item p {
            font-size: 10px;
            color: #d6e3ff;
            line-height: 1.5;
        }

        .brand-footer {
            padding-top: 30px;
            color: #cbdafa;
            font-size: 10px;
        }

        /* RIGHT PANEL */

        .form-panel {
            padding: 48px 65px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            position: relative;
            isolation: isolate;
            overflow: hidden;
            background-color: #f8fbff;
            background-image:
                linear-gradient(90deg,
                    rgba(255,255,255,0.84) 0%,
                    rgba(255,255,255,0.70) 48%,
                    rgba(255,255,255,0.34) 100%),
                url('assets/images/meditrack_login_visual.png');
            background-size: cover;
            background-position: right center;
            background-repeat: no-repeat;
        }

        .form-heading {
            margin-bottom: 30px;
        }

        .form-heading .welcome-label {
            color: #3158a6;
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-bottom: 12px;
        }

        .form-heading h2 {
            font-size: 29px;
            font-weight: 800;
            color: #182b4d;
            letter-spacing: -0.8px;
            margin-bottom: 9px;
        }

        .form-heading p {
            color: #8290a5;
            font-size: 12px;
            line-height: 1.7;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 19px 17px;
        }

        .form-group {
            min-width: 0;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: #33435c;
            margin-bottom: 9px;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper input,
        .input-wrapper select {
            width: 100%;
            height: 46px;
            padding: 0 13px;
            border: 1px solid #e0e6ef;
            border-radius: 10px;
            background: #fbfcfe;
            font-family: inherit;
            font-size: 11px;
            color: #263955;
            outline: none;
            transition: 0.25s;
        }

        .input-wrapper input:focus,
        .input-wrapper select:focus {
            border-color: #3158a6;
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(49,88,166,0.08);
        }

        .input-wrapper input::placeholder {
            color: #a0aabc;
        }

        .password-input {
            padding-right: 45px !important;
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            cursor: pointer;
            font-size: 16px;
            color: #71819b;
        }

        /* PASSWORD STRENGTH */

        .password-strength {
            margin-top: 9px;
        }

        .strength-track {
            width: 100%;
            height: 5px;
            border-radius: 10px;
            background: #e9edf4;
            overflow: hidden;
        }

        .strength-fill {
            width: 0%;
            height: 100%;
            border-radius: 10px;
            transition: 0.3s;
            background: #d64545;
        }

        .strength-text {
            font-size: 9px;
            color: #8793a5;
            margin-top: 6px;
        }

        /* MESSAGES */

        .message {
            padding: 12px 14px;
            border-radius: 10px;
            font-size: 11px;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .error-message {
            color: #b42318;
            background: #fff1f0;
            border: 1px solid #ffd5d2;
        }

        .success-message {
            color: #137547;
            background: #ecfdf3;
            border: 1px solid #b7ebc9;
        }

        .success-message a {
            display: inline-block;
            margin-top: 7px;
            color: #137547;
            font-weight: 700;
            text-decoration: none;
        }

        /* REGISTER BUTTON */

        .register-button {
            width: 100%;
            height: 50px;
            margin-top: 25px;
            border: none;
            border-radius: 11px;
            background: linear-gradient(100deg, #1d397f, #315eb3);
            color: white;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.25s;
            box-shadow: 0 7px 17px rgba(36,74,156,0.19);
        }

        .register-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 23px rgba(36,74,156,0.25);
        }

        .register-button:disabled {
            opacity: 0.7;
            cursor: wait;
            transform: none;
        }

        .login-link {
            text-align: center;
            margin-top: 24px;
            color: #8290a5;
            font-size: 11px;
        }

        .login-link a {
            color: #315eb3;
            font-weight: 800;
            text-decoration: none;
            margin-left: 4px;
        }

        .login-link a:hover {
            text-decoration: underline;
        }

        .security-note {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            margin-top: 23px;
            color: #94a0b2;
            font-size: 9px;
        }

        /* RESPONSIVE */

        @media (max-width: 1000px) {

            .page-wrapper {
                padding: 20px;
            }

            .main-container {
                max-width: 650px;
                grid-template-columns: 1fr;
            }

            .brand-panel {
                padding: 35px;
            }

            .brand-heading {
                margin-top: 35px;
            }

            .brand-heading h2 {
                font-size: 30px;
            }

            .benefit-list {
                margin-top: 25px;
            }

            .form-panel {
                padding: 45px 40px;
            }
        }

        @media (max-width: 550px) {

            .brand-logo {
                gap: 14px;
                align-items: center;
            }

            .brand-logo img {
                width: 94px;
                height: 94px;
                flex-basis: 94px;
            }

            .brand-logo-copy h1 {
                font-size: 19px;
            }

            .brand-logo-copy p {
                font-size: 10px;
            }

            .page-wrapper {
                padding: 12px;
            }

            .brand-panel {
                padding: 28px 24px;
            }

            .brand-heading h2 {
                font-size: 26px;
            }

            .form-panel {
                padding: 35px 23px;
            }

            .form-grid {
                grid-template-columns: 1fr;
                gap: 17px;
            }

            .form-group.full-width {
                grid-column: auto;
            }

            .form-heading h2 {
                font-size: 25px;
            }
        }

    </style>

</head>

<body>

<div class="page-wrapper">

    <div class="main-container">

        <!-- LEFT BRANDING PANEL -->

        <section class="brand-panel">

            <div class="brand-content">

                <div class="brand-logo">

                    <img src="assets/images/meditrack_logo.png"
                         alt="MediTrack Logo">

                    <div class="brand-logo-copy">
                        <span class="brand-kicker">Smarter Healthcare</span>
                        <h1>Care, Connected.</h1>
                        <p>Technology that makes every clinic visit simpler and smoother.</p>
                        <span class="brand-tagline">ALL-IN-ONE CLINIC SYSTEM</span>
                    </div>

                </div>


                <div class="brand-heading">

                    <span class="eyebrow">
                        Patient Registration
                    </span>

                    <h2>Your Healthcare Journey Starts Here.</h2>

                    <p>
                        Create your MediTrack account and enjoy a
                        more convenient way to manage your clinic
                        appointments and monitor your queue progress.
                    </p>

                </div>


                <div class="benefit-list">

                    <div class="benefit-item">

                        <div class="benefit-icon">📅</div>

                        <div>
                            <h3>Easy Appointment Booking</h3>
                            <p>Manage your clinic appointments in one place.</p>
                        </div>

                    </div>


                    <div class="benefit-item">

                        <div class="benefit-icon">🕒</div>

                        <div>
                            <h3>Queue Progress Tracking</h3>
                            <p>Stay informed about your current queue status.</p>
                        </div>

                    </div>


                    <div class="benefit-item">

                        <div class="benefit-icon">🔔</div>

                        <div>
                            <h3>Important Notifications</h3>
                            <p>Receive updates about your appointments and queue.</p>
                        </div>

                    </div>

                </div>

            </div>


            <div class="brand-footer">
                © <?php echo date("Y"); ?> MediTrack. All rights reserved.
            </div>

        </section>


        <!-- RIGHT REGISTRATION PANEL -->

        <section class="form-panel">

            <div class="form-heading">

                <div class="welcome-label">
                    Create Your Account
                </div>

                <h2>Join MediTrack</h2>

                <p>
                    Fill in your information below to create
                    your patient account.
                </p>

            </div>


            <?php if (!empty($error)): ?>

                <div class="message error-message" role="alert">
                    ⚠ <?php echo htmlspecialchars($error); ?>
                </div>

            <?php endif; ?>


            <?php if (!empty($success)): ?>

                <div class="message success-message" role="status">

                    ✓ <?php echo htmlspecialchars($success); ?>

                    <br>

                    <a href="login.php">Go to Login →</a>

                </div>

            <?php endif; ?>


            <?php if (empty($success)): ?>

            <form action="" method="POST" id="registerForm">

                <div class="form-grid">


                    <!-- FULL NAME -->

                    <div class="form-group full-width">

                        <label for="full_name">Full Name</label>

                        <div class="input-wrapper">

                            <input
                                type="text"
                                id="full_name"
                                name="full_name"
                                placeholder="Enter your full name"
                                value="<?php echo htmlspecialchars($full_name); ?>"
                                maxlength="150"
                                autocomplete="name"
                                required
                            >

                        </div>

                    </div>


                    <!-- EMAIL -->

                    <div class="form-group">

                        <label for="email">Email Address</label>

                        <div class="input-wrapper">

                            <input
                                type="email"
                                id="email"
                                name="email"
                                placeholder="Enter your email"
                                value="<?php echo htmlspecialchars($email); ?>"
                                maxlength="255"
                                autocomplete="email"
                                required
                            >

                        </div>

                    </div>


                    <!-- PHONE -->

                    <div class="form-group">

                        <label for="phone_number">Phone Number</label>

                        <div class="input-wrapper">

                            <input
                                type="tel"
                                id="phone_number"
                                name="phone_number"
                                placeholder="e.g. 0123456789"
                                value="<?php echo htmlspecialchars($phone_number); ?>"
                                maxlength="20"
                                autocomplete="tel"
                                required
                            >

                        </div>

                    </div>


                    <!-- PASSWORD -->

                    <div class="form-group">

                        <label for="password">Password</label>

                        <div class="input-wrapper">

                            <input
                                type="password"
                                id="password"
                                name="password"
                                class="password-input"
                                placeholder="Create a password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >

                            <button
                                type="button"
                                class="toggle-password"
                                data-target="password"
                                aria-label="Show password"
                            >
                                👁
                            </button>

                        </div>

                        <div class="password-strength">

                            <div class="strength-track">
                                <div class="strength-fill" id="strengthFill"></div>
                            </div>

                            <p class="strength-text" id="strengthText">
                                Minimum 8 characters
                            </p>

                        </div>

                    </div>


                    <!-- CONFIRM PASSWORD -->

                    <div class="form-group">

                        <label for="confirm_password">Confirm Password</label>

                        <div class="input-wrapper">

                            <input
                                type="password"
                                id="confirm_password"
                                name="confirm_password"
                                class="password-input"
                                placeholder="Re-enter your password"
                                minlength="8"
                                autocomplete="new-password"
                                required
                            >

                            <button
                                type="button"
                                class="toggle-password"
                                data-target="confirm_password"
                                aria-label="Show confirm password"
                            >
                                👁
                            </button>

                        </div>

                    </div>


                    <!-- DATE OF BIRTH -->

                    <div class="form-group">

                        <label for="date_of_birth">Date of Birth</label>

                        <div class="input-wrapper">

                            <input
                                type="date"
                                id="date_of_birth"
                                name="date_of_birth"
                                max="<?php echo date('Y-m-d'); ?>"
                                value="<?php echo htmlspecialchars($date_of_birth); ?>"
                                required
                            >

                        </div>

                    </div>


                    <!-- GENDER -->

                    <div class="form-group">

                        <label for="gender">Gender</label>

                        <div class="input-wrapper">

                            <select id="gender" name="gender" required>

                                <option value="">Select Gender</option>

                                <option value="Male"
                                    <?php echo $gender === "Male" ? "selected" : ""; ?>>
                                    Male
                                </option>

                                <option value="Female"
                                    <?php echo $gender === "Female" ? "selected" : ""; ?>>
                                    Female
                                </option>

                            </select>

                        </div>

                    </div>


                    <!-- ADDRESS -->

                    <div class="form-group full-width">

                        <label for="address">Address</label>

                        <div class="input-wrapper">

                            <input
                                type="text"
                                id="address"
                                name="address"
                                placeholder="Enter your residential address"
                                value="<?php echo htmlspecialchars($address); ?>"
                                maxlength="255"
                                autocomplete="street-address"
                                required
                            >

                        </div>

                    </div>


                </div>


                <button type="submit" class="register-button" id="registerButton">
                    Create Patient Account →
                </button>

            </form>

            <?php endif; ?>


            <div class="login-link">

                Already have an account?

                <a href="login.php">Login here</a>

            </div>


            <div class="security-note">
                🔐 Your account is protected with secure password hashing.
            </div>

        </section>

    </div>

</div>


<script>

    // Show / Hide Password

    document.querySelectorAll(".toggle-password").forEach(function(button) {

        button.addEventListener("click", function() {

            const target = document.getElementById(this.dataset.target);

            if (target.type === "password") {

                target.type = "text";
                this.textContent = "🙈";
                this.setAttribute("aria-label", "Hide password");

            } else {

                target.type = "password";
                this.textContent = "👁";
                this.setAttribute("aria-label", "Show password");

            }

        });

    });


    // Password Strength Indicator

    const passwordInput = document.getElementById("password");
    const strengthFill = document.getElementById("strengthFill");
    const strengthText = document.getElementById("strengthText");

    passwordInput.addEventListener("input", function() {

        const password = this.value;
        let score = 0;

        if (password.length >= 8) score++;
        if (/[A-Z]/.test(password)) score++;
        if (/[a-z]/.test(password)) score++;
        if (/[0-9]/.test(password)) score++;
        if (/[^A-Za-z0-9]/.test(password)) score++;

        const levels = [
            { width: "0%", text: "Minimum 8 characters", color: "#d64545" },
            { width: "20%", text: "Very Weak", color: "#d64545" },
            { width: "40%", text: "Weak", color: "#e58b38" },
            { width: "60%", text: "Fair", color: "#e5b83b" },
            { width: "80%", text: "Strong", color: "#3b91b8" },
            { width: "100%", text: "Very Strong", color: "#21976b" }
        ];

        const level = password.length === 0
            ? levels[0]
            : levels[score];

        strengthFill.style.width = level.width;
        strengthFill.style.background = level.color;
        strengthText.textContent = level.text;

    });


    // Confirm Password Validation

    const confirmPassword = document.getElementById("confirm_password");

    confirmPassword.addEventListener("input", function() {

        if (this.value !== passwordInput.value) {
            this.setCustomValidity("Passwords do not match.");
        } else {
            this.setCustomValidity("");
        }

    });

    passwordInput.addEventListener("input", function() {

        if (confirmPassword.value !== "") {

            if (confirmPassword.value !== this.value) {
                confirmPassword.setCustomValidity("Passwords do not match.");
            } else {
                confirmPassword.setCustomValidity("");
            }

        }

    });


    // Loading Effect

    const registerForm = document.getElementById("registerForm");
    const registerButton = document.getElementById("registerButton");

    registerForm.addEventListener("submit", function(event) {

        if (!registerForm.checkValidity()) {
            return;
        }

        if (passwordInput.value !== confirmPassword.value) {

            event.preventDefault();
            confirmPassword.setCustomValidity("Passwords do not match.");
            confirmPassword.reportValidity();
            return;

        }

        registerButton.disabled = true;
        registerButton.textContent = "Creating Account...";

    });

</script>

</body>
</html>
