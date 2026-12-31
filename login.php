
<?php
session_start();

require_once 'config/database.php';

// Initialise messages
$error = "";
$email = "";

// Redirect if user is already logged in
if (isset($_SESSION['user_id'], $_SESSION['role'])) {

    if ($_SESSION['role'] === 'Admin') {
        header("Location: admin/dashboard.php");
        exit;
    } elseif ($_SESSION['role'] === 'Clinic Staff') {
        header("Location: staff/dashboard.php");
        exit;
    } elseif ($_SESSION['role'] === 'Patient') {
        header("Location: patient/dashboard.php");
        exit;
    }
}

// Process login
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {

        $error = "Please enter your email and password.";

    } else {

        $sql = "SELECT user_id, full_name, email, password_hash,
                       role, account_status
                FROM `user`
                WHERE email = ?
                LIMIT 1";

        $stmt = $conn->prepare($sql);

        if ($stmt) {

            $stmt->bind_param("s", $email);
            $stmt->execute();

            $result = $stmt->get_result();

            if ($result && $result->num_rows === 1) {

                $user = $result->fetch_assoc();

                if (password_verify($password, $user['password_hash'])) {

                    if ($user['account_status'] === 'Active') {

                        session_regenerate_id(true);

                        $_SESSION['user_id'] = $user['user_id'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['role'] = $user['role'];

                        if ($user['role'] === 'Admin') {

                            header("Location: admin/dashboard.php");
                            exit;

                        } elseif ($user['role'] === 'Clinic Staff') {

                            header("Location: staff/dashboard.php");
                            exit;

                        } elseif ($user['role'] === 'Patient') {

                            header("Location: patient/dashboard.php");
                            exit;

                        } else {

                            session_unset();
                            session_destroy();

                            $error = "Invalid user role. Please contact the administrator.";
                        }

                    } else {

                        $error = "Your account is inactive. Please contact the administrator.";
                    }

                } else {

                    $error = "Invalid email or password. Please try again.";
                }

            } else {

                $error = "Invalid email or password. Please try again.";
            }

            $stmt->close();

        } else {

            $error = "Unable to process login. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>MediTrack | Login</title>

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
            min-height: 100vh;
            background-color: #f5f7fb;
            background-image: linear-gradient(135deg, #ffffff 0%, #f3f6fb 55%, #edf2f8 100%);
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            color: #172b4d;
        }

        .page-wrapper {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 45px;
        }

        .main-container {
            width: 100%;
            max-width: 1180px;
            min-height: 690px;
            display: grid;
            grid-template-columns: 1fr 0.9fr;
            background: #ffffff;
            border-radius: 25px;
            overflow: hidden;
            box-shadow: 0 20px 65px rgba(31, 55, 100, 0.10);
        }

        /* LEFT PANEL */

        .brand-panel {
            position: relative;
            overflow: hidden;
            padding: 55px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            background: linear-gradient(145deg, #172f70, #244a9c 60%, #3476bd);
            color: white;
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
            width: 150px;
            height: 150px;
            flex: 0 0 150px;
            object-fit: contain;
            background: #ffffff;
            border: 1px solid rgba(255,255,255,0.35);
            border-radius: 20px;
            padding: 7px;
            box-shadow: 0 12px 30px rgba(5, 20, 55, 0.20);
        }

        .brand-logo-copy {
            min-width: 0;
            max-width: 210px;
        }

        .brand-logo-copy .brand-kicker {
            display: inline-block;
            margin-bottom: 9px;
            color: #bfeaff;
            font-size: 9px;
            line-height: 1.4;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
        }

        .brand-logo-copy h1 {
            margin: 0 0 8px;
            color: #ffffff;
            font-size: 22px;
            line-height: 1.18;
            font-weight: 800;
            letter-spacing: -.7px;
        }

        .brand-logo-copy p {
            margin: 0;
            color: #dceaff;
            font-size: 11px;
            line-height: 1.65;
        }

        .brand-logo-copy .brand-mini-line {
            display: flex;
            align-items: center;
            gap: 7px;
            margin-top: 13px;
            color: #ffffff;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: .55px;
        }

        .brand-logo-copy .brand-mini-line::before {
            content: "";
            display: inline-block;
            width: 19px;
            height: 2px;
            border-radius: 3px;
            background: #72d5ff;
        }

        .brand-tagline {
            margin-top: 28px;
            max-width: 430px;
        }

        .brand-tagline .eyebrow {
            display: inline-block;
            padding: 8px 13px;
            border-radius: 30px;
            background: rgba(255,255,255,0.13);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1.3px;
            text-transform: uppercase;
            margin-bottom: 23px;
        }

        .brand-tagline h2 {
            font-size: 39px;
            line-height: 1.25;
            font-weight: 800;
            letter-spacing: -1.5px;
            margin-bottom: 18px;
        }

        .brand-tagline p {
            color: #dce7ff;
            font-size: 14px;
            line-height: 1.9;
            max-width: 400px;
        }

        /* FEATURE CARDS */

        .feature-list {
            display: grid;
            gap: 15px;
            margin-top: 43px;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px;
            border-radius: 13px;
            background: rgba(255,255,255,0.10);
            border: 1px solid rgba(255,255,255,0.12);
            backdrop-filter: blur(8px);
        }

        .feature-icon {
            width: 40px;
            height: 40px;
            flex-shrink: 0;
            border-radius: 11px;
            background: rgba(255,255,255,0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
        }

        .feature-text h3 {
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .feature-text p {
            font-size: 11px;
            color: #d6e3ff;
            line-height: 1.5;
        }

        .brand-footer {
            padding-top: 35px;
            color: #cbdafa;
            font-size: 11px;
        }

        /* RIGHT PANEL */.login-panel {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 60px 65px;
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

        .login-heading {
            margin-bottom: 35px;
        }

        .login-heading .welcome-label {
            color: #3158a6;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-bottom: 13px;
        }

        .login-heading h2 {
            font-size: 30px;
            font-weight: 800;
            color: #182b4d;
            letter-spacing: -0.8px;
            margin-bottom: 10px;
        }

        .login-heading p {
            color: #8290a5;
            font-size: 13px;
            line-height: 1.7;
        }

        .form-group {
            margin-bottom: 22px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: #33435c;
            margin-bottom: 10px;
        }

        .input-wrapper {
            position: relative;
        }

        .input-wrapper input {
            width: 100%;
            height: 51px;
            border: 1px solid #e0e6ef;
            border-radius: 11px;
            background: #fbfcfe;
            padding: 0 15px 0 44px;
            font-family: inherit;
            font-size: 13px;
            color: #263955;
            outline: none;
            transition: 0.25s;
        }

        .input-wrapper input:focus {
            border-color: #3158a6;
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(49,88,166,0.09);
        }

        .input-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #8796ad;
            font-size: 16px;
            pointer-events: none;
        }

        .toggle-password {
            position: absolute;
            right: 13px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            cursor: pointer;
            font-size: 17px;
            color: #71819b;
            padding: 5px;
        }

        .password-input {
            padding-right: 45px !important;
        }

        /* REMEMBER EMAIL */

        .form-options {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-top: -5px;
            margin-bottom: 25px;
        }

        .remember-label {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #718096;
            font-size: 11px;
            cursor: pointer;
        }

        .remember-label input {
            accent-color: #244a9c;
            width: 14px;
            height: 14px;
        }

        .forgot-password-link {
            color: #315eb3;
            font-size: 11px;
            font-weight: 800;
            text-decoration: none;
            transition: color .2s ease;
        }

        .forgot-password-link:hover {
            color: #1d397f;
            text-decoration: underline;
        }

        .forgot-password-link:focus-visible {
            outline: 2px solid #315eb3;
            outline-offset: 3px;
            border-radius: 3px;
        }

        /* BUTTON */

        .login-button {
            width: 100%;
            height: 52px;
            border: none;
            border-radius: 11px;
            background: linear-gradient(100deg, #1d397f, #315eb3);
            color: white;
            font-family: inherit;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.25s;
            box-shadow: 0 7px 17px rgba(36,74,156,0.19);
        }

        .login-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 23px rgba(36,74,156,0.25);
        }

        .login-button:disabled {
            opacity: 0.7;
            cursor: wait;
            transform: none;
        }

        /* MESSAGES */

        .message {
            padding: 13px 15px;
            border-radius: 10px;
            font-size: 12px;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .error-message {
            color: #b42318;
            background: #fff1f0;
            border: 1px solid #ffd5d2;
        }

        /* REGISTER */

        .register-section {
            text-align: center;
            margin-top: 29px;
            color: #8290a5;
            font-size: 12px;
        }

        .register-section a {
            color: #315eb3;
            text-decoration: none;
            font-weight: 800;
            margin-left: 4px;
        }

        .register-section a:hover {
            text-decoration: underline;
        }

        .security-note {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            margin-top: 30px;
            color: #94a0b2;
            font-size: 10px;
        }

        .date-display {
            text-align: center;
            margin-top: 17px;
            color: #a0aabc;
            font-size: 10px;
        }


        /* FEATURE DETAILS */
        .feature-item { align-items: flex-start; }
        .feature-text { flex: 1; min-width: 0; }
        .feature-details-btn {
            display: inline-flex; align-items: center; gap: 7px; margin-top: 9px;
            padding: 0; border: 0; background: transparent; color: #c9efff;
            font: 700 11px 'Inter', sans-serif; cursor: pointer; transition: .2s ease;
        }
        .feature-details-btn:hover { color: #fff; gap: 11px; }
        .feature-details-btn:focus-visible, .feature-modal-close:focus-visible {
            outline: 3px solid #77dcff; outline-offset: 3px;
        }
        .feature-modal {
            position: fixed; inset: 0; z-index: 9999; display: none;
            align-items: center; justify-content: center; padding: 20px;
            background: rgba(10, 25, 55, .62); backdrop-filter: blur(7px);
        }
        .feature-modal.is-open { display: flex; animation: featureFade .2s ease; }
        @keyframes featureFade { from { opacity: 0; } to { opacity: 1; } }
        .feature-modal-card {
            position: relative; width: min(560px, 100%); padding: 38px;
            border-radius: 22px; background: #fff;
            box-shadow: 0 25px 80px rgba(5,20,55,.28);
            animation: featureRise .22s ease;
        }
        @keyframes featureRise { from { transform: translateY(10px); } to { transform: translateY(0); } }
        .feature-modal-icon {
            display: flex; align-items: center; justify-content: center;
            width: 76px; height: 76px; margin-bottom: 22px;
            border-radius: 20px; background: linear-gradient(145deg,#e7f8f6,#eaf0ff);
            font-size: 36px;
        }
        .feature-modal-kicker {
            display: block; margin-bottom: 10px; color: #268b9b;
            font-size: 10px; font-weight: 800; letter-spacing: 1.5px; text-transform: uppercase;
        }
        .feature-modal-card h2 { margin: 0 42px 9px 0; color: #1c3157; font-size: 25px; line-height: 1.3; }
        .feature-modal-meaning { margin: 0 0 16px; color: #3476a0; font-size: 13px; font-weight: 700; }
        .feature-modal-description { margin: 0; color: #718096; font-size: 13px; line-height: 1.85; }
        .feature-modal-note {
            display: flex; gap: 10px; align-items: flex-start; margin-top: 22px;
            padding: 13px 14px; border-radius: 12px; background: #f1f8fb;
            color: #536b83; font-size: 11px; line-height: 1.65;
        }
        .feature-modal-note span { color: #168b9a; font-size: 16px; }
        .feature-modal-close {
            position: absolute; top: 17px; right: 17px; width: 35px; height: 35px;
            border: 0; border-radius: 50%; background: #f0f4f8;
            color: #52647c; font-size: 21px; cursor: pointer;
        }
        .feature-modal-close:hover { background: #e3edf5; color: #1d397f; }
        @media (max-width: 520px) {
            .feature-modal { padding: 12px; }
            .feature-modal-card { padding: 30px 24px 25px; }
            .feature-modal-card h2 { font-size: 22px; }
        }

        /* RESPONSIVE */

        @media (max-width: 950px) {

            .page-wrapper {
                padding: 25px;
            }

            .main-container {
                max-width: 600px;
                grid-template-columns: 1fr;
            }

            .brand-panel {
                padding: 35px;
            }

            .brand-logo {
                gap: 18px;
            }

            .brand-logo img {
                width: 135px;
                height: 135px;
                flex-basis: 135px;
            }

            .brand-logo-copy h1 {
                font-size: 20px;
            }

            .brand-tagline {
                margin-top: 35px;
            }

            .brand-tagline h2 {
                font-size: 30px;
            }

            .feature-list {
                grid-template-columns: 1fr;
                margin-top: 25px;
            }

            .brand-footer {
                padding-top: 25px;
            }

            .login-panel {
                padding: 45px 40px;
                background-position: 70% center;
            }
        }

        @media (max-width: 380px) {
            .brand-logo {
                align-items: flex-start;
                flex-direction: column;
            }

            .brand-logo-copy {
                max-width: 100%;
            }
        }

        @media (max-width: 480px) {

            .page-wrapper {
                padding: 12px;
            }

            .brand-panel {
                padding: 28px 24px;
            }

            .brand-logo {
                gap: 13px;
            }

            .brand-logo img {
                width: 112px;
                height: 112px;
                flex-basis: 112px;
                border-radius: 16px;
            }

            .brand-logo-copy .brand-kicker {
                font-size: 8px;
                letter-spacing: 1px;
            }

            .brand-logo-copy h1 {
                font-size: 17px;
            }

            .brand-logo-copy p {
                font-size: 10px;
            }

            .brand-logo-copy .brand-mini-line {
                margin-top: 8px;
                font-size: 8px;
            }

            .brand-tagline {
                margin-top: 22px;
            }

            .brand-tagline h2 {
                font-size: 27px;
            }

            .login-panel {
                padding: 38px 24px;
            }

            .login-heading h2 {
                font-size: 26px;
            }
        }
    
        /* -------------------------------------------------
           MEDTRACK LOGIN - PROFESSIONAL VISUAL REFINEMENT
           Visual-only overrides. Existing PHP/login logic
           and original image assets remain unchanged.
        -------------------------------------------------- */
        body {
            background: #f3f6fb;
            color: #1b2f50;
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
        }

        .page-wrapper {
            padding: 32px;
        }

        .main-container {
            max-width: 1240px;
            min-height: 700px;
            border: 1px solid rgba(210, 220, 235, .72);
            border-radius: 24px;
            box-shadow:
                0 28px 80px rgba(25, 47, 86, .11),
                0 5px 18px rgba(25, 47, 86, .045);
        }

        .brand-panel {
            padding: 48px;
            background: linear-gradient(148deg, #172f70 0%, #244a9c 58%, #3476bd 100%);
        }

        .brand-logo img {
            width: 132px;
            height: 132px;
            flex-basis: 132px;
            border-radius: 18px;
            box-shadow: 0 14px 32px rgba(5, 20, 55, .22);
        }

        .brand-logo-copy h1 {
            font-size: 21px;
        }

        .brand-tagline {
            margin-top: 25px;
        }

        .brand-tagline h2 {
            max-width: 440px;
            font-size: clamp(31px, 3vw, 38px);
            line-height: 1.2;
            letter-spacing: -1.35px;
        }

        .brand-tagline p {
            max-width: 410px;
            font-size: 13px;
            line-height: 1.85;
            color: rgba(232, 241, 255, .9);
        }

        .feature-list {
            gap: 12px;
            margin-top: 30px;
        }

        .feature-item {
            padding: 14px 15px;
            gap: 14px;
            border: 1px solid rgba(255,255,255,.17);
            border-radius: 14px;
            background: rgba(255,255,255,.105);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.045);
            transition: transform .22s ease, background .22s ease, border-color .22s ease;
        }

        .feature-item:hover {
            transform: translateY(-2px);
            background: rgba(255,255,255,.15);
            border-color: rgba(255,255,255,.28);
        }

        .feature-icon {
            width: 43px;
            height: 43px;
            border: 1px solid rgba(255,255,255,.12);
            background: rgba(255,255,255,.16);
        }

        .feature-text h3 {
            font-size: 12px;
            letter-spacing: -.1px;
        }

        .feature-text p {
            font-size: 10.5px;
            color: rgba(226, 237, 255, .9);
        }

        .feature-details-btn {
            margin-top: 8px;
            min-height: 24px;
            color: #d8f2ff;
            font-size: 10.5px;
            font-weight: 800;
            letter-spacing: .1px;
        }

        .feature-details-btn:hover {
            color: #ffffff;
        }

        .brand-footer {
            padding-top: 25px;
            color: rgba(225, 236, 255, .78);
        }

        .login-panel {
            padding: 58px 60px;
            background-color: #f8fbff;
            background-image:
                linear-gradient(90deg,
                    rgba(255,255,255,.88) 0%,
                    rgba(255,255,255,.76) 52%,
                    rgba(255,255,255,.48) 100%),
                url('assets/images/meditrack_login_visual.png');
            background-size: cover;
            background-position: center right;
        }

        .login-heading {
            margin-bottom: 30px;
        }

        .login-heading .welcome-label {
            margin-bottom: 11px;
            letter-spacing: 1.7px;
        }

        .login-heading h2 {
            font-size: 32px;
            letter-spacing: -1px;
        }

        .login-heading p {
            max-width: 390px;
            color: #75849a;
            line-height: 1.75;
        }

        .form-group {
            margin-bottom: 19px;
        }

        .form-group label {
            margin-bottom: 9px;
            color: #2d405d;
            font-size: 11.5px;
        }

        .input-wrapper input {
            height: 53px;
            border-color: #dce4ef;
            border-radius: 12px;
            background: rgba(255,255,255,.92);
            box-shadow: 0 2px 5px rgba(30,55,90,.025);
        }

        .input-wrapper input:hover {
            border-color: #bdcce0;
        }

        .login-button {
            height: 54px;
            border-radius: 12px;
            letter-spacing: .1px;
        }

        .register-section {
            margin-top: 25px;
        }

        .security-note {
            margin-top: 25px;
        }

        .feature-modal {
            padding: 24px;
        }

        .feature-modal-card {
            border: 1px solid #e7edf5;
            border-radius: 20px;
            box-shadow: 0 30px 90px rgba(10, 28, 62, .25);
        }

        .feature-modal-icon {
            box-shadow: inset 0 1px 0 rgba(255,255,255,.8);
        }

        @media (max-width: 950px) {
            .page-wrapper { padding: 24px; }
            .main-container { min-height: 0; }
            .brand-panel { padding: 38px; }
            .login-panel { padding: 44px 40px; }
        }

        @media (max-width: 600px) {
            .page-wrapper { padding: 12px; }
            .main-container { border-radius: 18px; }
            .brand-panel { padding: 28px 24px; }
            .brand-tagline h2 { font-size: 27px; }
            .login-panel { padding: 36px 24px; }
            .login-heading h2 { font-size: 27px; }
            .feature-modal-card { padding: 28px 22px 24px; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                scroll-behavior: auto !important;
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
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
                         alt="MediTrack - Clinic Appointment and Queue Tracking System">

                    <div class="brand-logo-copy">
                        <span class="brand-kicker">Smarter Healthcare</span>
                        <h1>Care, Connected.</h1>
                        <p>Technology that makes every clinic visit simpler and smoother.</p>
                        <div class="brand-mini-line">ALL-IN-ONE CLINIC SYSTEM</div>
                    </div>
                </div>

                <div class="brand-tagline">

                    <span class="eyebrow">Healthcare Management System</span>

                    <h2>Smarter Clinic Management, Better Patient Experience.</h2>

                    <p>
                        A centralized clinic management platform designed
                        to simplify appointments, improve queue management
                        and support a smoother clinic experience.
                    </p>

                </div>

                <div class="feature-list">

                    <div class="feature-item">
                        <div class="feature-icon">📅</div>
                        <div class="feature-text">
                            <h3>Appointment Management</h3>
                            <p>Book and manage clinic appointments conveniently.</p>
                             <button type="button" class="feature-details-btn" data-feature="appointment">View Details <span>→</span></button>
                        </div>
                    </div>

                    <div class="feature-item">
                        <div class="feature-icon">🕒</div>
                        <div class="feature-text">
                            <h3>Real-Time Queue Tracking</h3>
                            <p>Monitor patient queue progress and serving status.</p>
                             <button type="button" class="feature-details-btn" data-feature="queue">View Details <span>→</span></button>
                        </div>
                    </div>

                    <div class="feature-item">
                        <div class="feature-icon">🔔</div>
                        <div class="feature-text">
                            <h3>System Notifications</h3>
                            <p>Stay informed about appointment and queue updates.</p>
                             <button type="button" class="feature-details-btn" data-feature="notifications">View Details <span>→</span></button>
                        </div>
                    </div>

                </div>

            </div>

            <div class="brand-footer">
                © <?php echo date("Y"); ?> MediTrack. All rights reserved.
            </div>

        </section>


        <!-- RIGHT LOGIN PANEL -->

        <section class="login-panel">

            <div class="login-heading">

                <div class="welcome-label">Welcome to MediTrack</div>

                <h2>Welcome Back!</h2>

                <p>
                    Please sign in to access your account
                    and continue to your dashboard.
                </p>

            </div>


            <?php if (!empty($error)): ?>

                <div class="message error-message" role="alert">
                    ⚠ <?php echo htmlspecialchars($error); ?>
                </div>

            <?php endif; ?>


            <form action="" method="POST" id="loginForm">

                <div class="form-group">

                    <label for="email">Email Address</label>

                    <div class="input-wrapper">

                        <span class="input-icon">✉</span>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="Enter your email address"
                            value="<?php echo htmlspecialchars($email); ?>"
                            autocomplete="username"
                            required
                        >

                    </div>

                </div>


                <div class="form-group">

                    <label for="password">Password</label>

                    <div class="input-wrapper">

                        <span class="input-icon">🔒</span>

                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="password-input"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            id="togglePassword"
                            aria-label="Show password"
                            title="Show password"
                        >
                            👁
                        </button>

                    </div>

                </div>


                <div class="form-options">

                    <label class="remember-label">
                        <input type="checkbox" id="rememberEmail">
                        Remember my email
                    </label>

                    <a href="forgot_password.php" class="forgot-password-link">Forgot Password?</a>

                </div>


                <button type="submit" class="login-button" id="loginButton">
                    Login to Account →
                </button>

            </form>


            <div class="register-section">

                Don't have an account?

                <a href="register.php">Create an account</a>

            </div>


            <div class="security-note">
                🔐 Secure access with role-based authentication
            </div>

            <div class="date-display" id="currentDate"></div>

        </section>

    </div>

</div>


<div class="feature-modal" id="featureModal" aria-hidden="true">
    <div class="feature-modal-card" role="dialog" aria-modal="true" aria-labelledby="featureModalTitle">
        <button type="button" class="feature-modal-close" id="featureModalClose" aria-label="Close details">&times;</button>
        <div class="feature-modal-icon" id="featureModalIcon" aria-hidden="true">📅</div>
        <span class="feature-modal-kicker">MediTrack Features</span>
        <h2 id="featureModalTitle">Appointment Management</h2>
        <p class="feature-modal-meaning" id="featureModalMeaning"></p>
        <p class="feature-modal-description" id="featureModalDescription"></p>
        <div class="feature-modal-note"><span>✦</span><div id="featureModalNote"></div></div>
    </div>
</div>

<script>

    // Show / Hide Password

    const passwordInput = document.getElementById("password");
    const togglePassword = document.getElementById("togglePassword");

    togglePassword.addEventListener("click", function () {

        if (passwordInput.type === "password") {

            passwordInput.type = "text";
            togglePassword.textContent = "🙈";
            togglePassword.setAttribute("aria-label", "Hide password");

        } else {

            passwordInput.type = "password";
            togglePassword.textContent = "👁";
            togglePassword.setAttribute("aria-label", "Show password");

        }

    });


    // Remember Email

    const emailInput = document.getElementById("email");
    const rememberEmail = document.getElementById("rememberEmail");

    const savedEmail = localStorage.getItem("meditrack_saved_email");

    if (savedEmail) {
        emailInput.value = savedEmail;
        rememberEmail.checked = true;
    }

    rememberEmail.addEventListener("change", function () {

        if (this.checked) {
            localStorage.setItem("meditrack_saved_email", emailInput.value.trim());
        } else {
            localStorage.removeItem("meditrack_saved_email");
        }

    });

    emailInput.addEventListener("input", function () {

        if (rememberEmail.checked) {
            localStorage.setItem("meditrack_saved_email", this.value.trim());
        }

    });


    // Login Loading Effect

    const loginForm = document.getElementById("loginForm");
    const loginButton = document.getElementById("loginButton");

    loginForm.addEventListener("submit", function () {

        if (!loginForm.checkValidity()) {
            return;
        }

        loginButton.disabled = true;
        loginButton.textContent = "Signing in...";

    });


    // Current Date

    const dateElement = document.getElementById("currentDate");

    const today = new Date();

    dateElement.textContent = today.toLocaleDateString("en-MY", {
        weekday: "long",
        day: "numeric",
        month: "long",
        year: "numeric"
    });


    // View Details for the three MediTrack features
    const featureDetails = {
        appointment: {
            icon: "📅",
            title: "Appointment Management",
            meaning: "Manage clinic appointments with ease",
            description: "Patients can request clinic appointments by selecting an available date and time. Clinic staff can review incoming requests and update appointment statuses, helping the clinic organise daily visits more efficiently.",
            note: "Makes appointment requests and daily clinic scheduling easier to manage."
        },
        queue: {
            icon: "🕒",
            title: "Real-Time Queue Tracking",
            meaning: "Follow patient queue progress",
            description: "Patients can check their queue number and view the latest serving status, such as Waiting, Now Serving or Completed. Clinic staff can call the next patient and update the queue as the visit progresses.",
            note: "Helps patients understand their place in the queue and supports a more organised serving process."
        },
        notifications: {
            icon: "🔔",
            title: "System Notifications",
            meaning: "Stay updated with important clinic activity",
            description: "MediTrack displays notifications related to appointment and queue activity, allowing users to review important updates from their account. This helps patients and clinic staff stay informed about relevant changes.",
            note: "Keeps important appointment and queue updates together in one convenient place."
        }
    };

    const featureModal = document.getElementById("featureModal");
    const featureModalClose = document.getElementById("featureModalClose");
    let lastFeatureTrigger = null;

    document.querySelectorAll(".feature-details-btn").forEach(function(button) {
        button.addEventListener("click", function() {
            const feature = featureDetails[this.dataset.feature];
            if (!feature) return;
            lastFeatureTrigger = this;
            document.getElementById("featureModalIcon").textContent = feature.icon;
            document.getElementById("featureModalTitle").textContent = feature.title;
            document.getElementById("featureModalMeaning").textContent = feature.meaning;
            document.getElementById("featureModalDescription").textContent = feature.description;
            document.getElementById("featureModalNote").textContent = feature.note;
            featureModal.classList.add("is-open");
            featureModal.setAttribute("aria-hidden", "false");
            document.body.style.overflow = "hidden";
            featureModalClose.focus();
        });
    });

    function closeFeatureModal() {
        featureModal.classList.remove("is-open");
        featureModal.setAttribute("aria-hidden", "true");
        document.body.style.overflow = "";
        if (lastFeatureTrigger) lastFeatureTrigger.focus();
    }

    featureModalClose.addEventListener("click", closeFeatureModal);
    featureModal.addEventListener("click", function(event) {
        if (event.target === featureModal) closeFeatureModal();
    });
    document.addEventListener("keydown", function(event) {
        if (event.key === "Escape" && featureModal.classList.contains("is-open")) closeFeatureModal();
    });

</script>



</body>
</html>
