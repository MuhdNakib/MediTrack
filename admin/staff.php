
<?php
session_start();

require_once '../config/database.php';

// Check login session
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// Allow Admin only
if ($_SESSION['role'] !== 'Admin') {
    header("Location: ../login.php");
    exit;
}

$error = "";
$success = "";

// Handle form submissions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST['action'] ?? '';

    // ADD STAFF
    if ($action === 'add') {

        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone_number = trim($_POST['phone_number'] ?? '');
        $password = $_POST['password'] ?? '';

        if (
            empty($full_name) ||
            empty($email) ||
            empty($phone_number) ||
            empty($password)
        ) {
            $error = "Please complete all fields.";

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";

        } elseif (strlen($password) < 8) {
            $error = "Password must contain at least 8 characters.";

        } else {

            // Check duplicate email
            $check = $conn->prepare(
                "SELECT user_id FROM user WHERE email = ?"
            );

            $check->bind_param("s", $email);
            $check->execute();

            $result = $check->get_result();

            if ($result->num_rows > 0) {

                $error = "This email is already registered.";

            } else {

                $password_hash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $role = "Clinic Staff";
                $status = "Active";

                $stmt = $conn->prepare(
                    "INSERT INTO user
                    (full_name, email, password_hash,
                     phone_number, role, account_status)
                    VALUES (?, ?, ?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "ssssss",
                    $full_name,
                    $email,
                    $password_hash,
                    $phone_number,
                    $role,
                    $status
                );

                if ($stmt->execute()) {
                    $success = "Clinic Staff account created successfully.";
                } else {
                    $error = "Unable to create Clinic Staff account.";
                }

                $stmt->close();
            }

            $check->close();
        }
    }

    // EDIT STAFF
    elseif ($action === 'edit') {

        $user_id = filter_input(
            INPUT_POST,
            'user_id',
            FILTER_VALIDATE_INT
        );

        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone_number = trim($_POST['phone_number'] ?? '');

        if (!$user_id || empty($full_name) ||
            empty($email) || empty($phone_number)) {

            $error = "Please complete all fields.";

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $error = "Please enter a valid email address.";

        } else {

            // Check duplicate email excluding current staff
            $check = $conn->prepare(
                "SELECT user_id FROM user
                 WHERE email = ?
                 AND user_id != ?"
            );

            $check->bind_param("si", $email, $user_id);
            $check->execute();

            $result = $check->get_result();

            if ($result->num_rows > 0) {

                $error = "This email is already used by another account.";

            } else {

                // Update only Clinic Staff account
                $stmt = $conn->prepare(
                    "UPDATE user
                     SET full_name = ?,
                         email = ?,
                         phone_number = ?
                     WHERE user_id = ?
                     AND role = 'Clinic Staff'"
                );

                $stmt->bind_param(
                    "sssi",
                    $full_name,
                    $email,
                    $phone_number,
                    $user_id
                );

                if ($stmt->execute() && $stmt->affected_rows >= 0) {
                    $success = "Clinic Staff details updated successfully.";
                } else {
                    $error = "Unable to update Clinic Staff details.";
                }

                $stmt->close();
            }

            $check->close();
        }
    }

    // ACTIVATE / DEACTIVATE STAFF
    elseif ($action === 'toggle_status') {

        $user_id = filter_input(
            INPUT_POST,
            'user_id',
            FILTER_VALIDATE_INT
        );

        $new_status = $_POST['new_status'] ?? '';

        if (
            !$user_id ||
            !in_array($new_status, ['Active', 'Inactive'], true)
        ) {

            $error = "Invalid staff status.";

        } else {

            $stmt = $conn->prepare(
                "UPDATE user
                 SET account_status = ?
                 WHERE user_id = ?
                 AND role = 'Clinic Staff'"
            );

            $stmt->bind_param(
                "si",
                $new_status,
                $user_id
            );

            if ($stmt->execute() && $stmt->affected_rows >= 0) {

                $success = "Clinic Staff status updated successfully.";

            } else {

                $error = "Unable to update Clinic Staff status.";
            }

            $stmt->close();
        }
    }
}

// Get staff record for editing
$edit_staff = null;

if (isset($_GET['edit'])) {

    $edit_id = filter_input(
        INPUT_GET,
        'edit',
        FILTER_VALIDATE_INT
    );

    if ($edit_id) {

        $stmt = $conn->prepare(
            "SELECT user_id, full_name, email, phone_number
             FROM user
             WHERE user_id = ?
             AND role = 'Clinic Staff'"
        );

        $stmt->bind_param("i", $edit_id);
        $stmt->execute();

        $edit_staff = $stmt->get_result()->fetch_assoc();

        $stmt->close();
    }
}

// Clinic Staff summary statistics
$staff_stats_result = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(account_status = 'Active') AS active,
        SUM(account_status = 'Inactive') AS inactive
    FROM user
    WHERE role = 'Clinic Staff'
");
$staff_stats = $staff_stats_result ? $staff_stats_result->fetch_assoc() : [
    'total' => 0, 'active' => 0, 'inactive' => 0
];

// Search Clinic Staff records
$staff_search = trim($_GET['search'] ?? '');
$sql = "SELECT user_id, full_name, email, phone_number, account_status
        FROM user
        WHERE role = 'Clinic Staff'";
$staff_params = [];
$staff_types = '';
if ($staff_search !== '') {
    $sql .= " AND (full_name LIKE ? OR email LIKE ? OR phone_number LIKE ?)";
    $search_keyword = '%' . $staff_search . '%';
    $staff_params = [$search_keyword, $search_keyword, $search_keyword];
    $staff_types = 'sss';
}
$sql .= " ORDER BY user_id DESC";

$staff_stmt = $conn->prepare($sql);
if ($staff_types !== '') {
    $staff_stmt->bind_param($staff_types, ...$staff_params);
}
$staff_stmt->execute();
$staff_result = $staff_stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>MediTrack - Manage Clinic Staff</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        /* Keep the Admin sidebar visible while the page scrolls; use only the main page scrollbar. */
        .dashboard-layout > .sidebar {
            position: sticky;
            top: 0;
            height: 100vh;
            align-self: flex-start;
            overflow: visible;
            flex-shrink: 0;
        }

        /* Manage Clinic Staff - content area only. Sidebar styles are intentionally untouched. */
        .staff-management-page .staff-feedback {
            padding: 13px 16px;
            margin: 0 0 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
        }
        .staff-management-page .staff-feedback-error {
            color: #b42318 !important;
            background: #fff1f0;
            border: 1px solid #ffd5d2;
        }
        .staff-management-page .staff-feedback-success {
            color: #18794e !important;
            background: #ecfdf3;
            border: 1px solid #b7ebc9;
        }

        .staff-management-page {
            background: #f4f7fc;
        }
        .staff-management-page .dashboard-topbar {
            margin-bottom: 26px;
            align-items: center;
        }
        .staff-management-page .dashboard-topbar h2 {
            color: #183b70;
            font-size: 28px;
            font-weight: 750;
            letter-spacing: -0.6px;
            margin-bottom: 7px;
        }
        .staff-management-page .dashboard-topbar p {
            color: #718096;
            font-size: 14px;
        }
        .staff-management-page .patient-profile {
            background: #fff;
            border: 1px solid #e7edf6;
            border-radius: 14px;
            padding: 10px 16px;
            box-shadow: 0 5px 18px rgba(24, 59, 112, .05);
        }
        .staff-management-page .dashboard-panel {
            background: #fff;
            border: 1px solid #e8edf5;
            border-radius: 18px;
            padding: 26px 28px;
            box-shadow: 0 8px 28px rgba(31, 55, 90, .055);
        }
        .staff-management-page .dashboard-panel h3 {
            color: #203b63;
            font-size: 20px;
            font-weight: 750;
            margin: 0 0 22px;
            letter-spacing: -.25px;
        }
        .staff-management-page .dashboard-panel form[action="staff.php"]:not([style]) {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px 22px;
        }
        .staff-management-page .dashboard-panel form[action="staff.php"] .form-group {
            margin: 0;
        }
        .staff-management-page .dashboard-panel form[action="staff.php"] label {
            display: block;
            color: #34445c;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .staff-management-page .dashboard-panel form[action="staff.php"] input:not([type="hidden"]) {
            width: 100%;
            min-height: 48px;
            padding: 12px 14px;
            border: 1px solid #dce4ef;
            border-radius: 10px;
            background: #fbfcfe;
            color: #26364d;
            font-size: 14px;
            outline: none;
            transition: border-color .2s, box-shadow .2s, background .2s;
            box-sizing: border-box;
        }
        .staff-management-page .dashboard-panel form[action="staff.php"] input:focus {
            border-color: #315f9f;
            background: #fff;
            box-shadow: 0 0 0 3px rgba(49, 95, 159, .12);
        }
        .staff-management-page .dashboard-panel form[action="staff.php"] > button,
        .staff-management-page .dashboard-panel form[action="staff.php"] > a {
            justify-self: start;
            align-self: end;
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 20px;
            border: 0;
            border-radius: 10px;
            background: #24477f;
            color: #fff;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: background .2s, transform .2s, box-shadow .2s;
        }
        .staff-management-page .dashboard-panel form[action="staff.php"] > button:hover,
        .staff-management-page .dashboard-panel form[action="staff.php"] > a:hover {
            background: #183762;
            box-shadow: 0 6px 14px rgba(36, 71, 127, .18);
            transform: translateY(-1px);
        }
        .staff-management-page .dashboard-panel > div[style*="overflow-x"] {
            border: 1px solid #e8edf5;
            border-radius: 12px;
            overflow-x: auto;
        }
        .staff-management-page table {
            min-width: 760px;
            border-collapse: separate !important;
            border-spacing: 0;
            background: #fff;
        }
        .staff-management-page table thead th {
            padding: 15px 16px !important;
            background: #f3f6fb;
            color: #52647d;
            font-size: 12px;
            font-weight: 750;
            text-transform: uppercase;
            letter-spacing: .55px;
            border-bottom: 1px solid #e5ebf3;
            white-space: nowrap;
        }
        .staff-management-page table tbody td {
            padding: 16px !important;
            color: #3d4d63;
            font-size: 13px;
            border-bottom: 1px solid #edf1f6;
            vertical-align: middle;
        }
        .staff-management-page table tbody tr:last-child td {
            border-bottom: 0;
        }
        .staff-management-page table tbody tr:hover {
            background: #f8faff;
        }
        .staff-management-page table tbody td:nth-child(1) {
            color: #718096;
            font-weight: 700;
        }
        .staff-management-page table tbody td:nth-child(2) {
            color: #253b5a;
            font-weight: 700;
        }
        .staff-management-page table tbody td:nth-child(5) {
            font-weight: 700;
        }
        .staff-management-page table tbody td a.dashboard-action,
        .staff-management-page table tbody td button.dashboard-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 32px;
            padding: 0 12px;
            margin: 2px 4px 2px 0;
            border: 1px solid #d7e2f1;
            border-radius: 8px;
            background: #eef4fc;
            color: #24477f;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
        }
        .staff-management-page table tbody td button.dashboard-action {
            background: #fff7ed;
            border-color: #fed7aa;
            color: #b45309;
        }

        .staff-management-page .staff-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin: 0 0 22px;
        }
        .staff-management-page .staff-stat-card {
            background: #fff;
            border: 1px solid #e8edf5;
            border-radius: 15px;
            padding: 19px 21px;
            box-shadow: 0 7px 22px rgba(31,55,90,.045);
        }
        .staff-management-page .staff-stat-card p {
            color: #718096;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 9px;
        }
        .staff-management-page .staff-stat-card strong {
            display: block;
            color: #24477f;
            font-size: 29px;
            font-weight: 800;
        }
        .staff-management-page .staff-stat-card small {
            display: block;
            color: #98a3b4;
            font-size: 11px;
            margin-top: 5px;
        }
        .staff-management-page .staff-searchbar {
            display: flex;
            align-items: end;
            flex-wrap: wrap;
            gap: 11px;
            margin: 0 0 17px;
        }
        .staff-management-page .staff-searchbar .search-field {
            flex: 1;
            min-width: 220px;
        }
        .staff-management-page .staff-searchbar label {
            display: block;
            color: #52647d;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 7px;
        }
        .staff-management-page .staff-searchbar input {
            width: 100%;
            box-sizing: border-box;
            min-height: 43px;
            border: 1px solid #dce4ef;
            border-radius: 9px;
            padding: 10px 13px;
            background: #fbfcfe;
            color: #26364d;
            font-size: 13px;
        }
        .staff-management-page .staff-searchbar button,
        .staff-management-page .staff-searchbar a {
            min-height: 43px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 16px;
            border: 0;
            border-radius: 9px;
            background: #24477f;
            color: #fff;
            text-decoration: none;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
        }
        .staff-management-page .staff-searchbar a {
            background: #eef2f7;
            color: #52647d;
        }
        .staff-management-page .staff-list-meta {
            color: #8995a7;
            font-size: 12px;
            margin: -8px 0 15px;
        }
        .staff-management-page .staff-name-cell {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .staff-management-page .staff-avatar {
            width: 35px;
            height: 35px;
            flex: 0 0 35px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: #eaf1fb;
            color: #24477f;
            font-size: 12px;
            font-weight: 800;
        }
        .staff-management-page .account-status-badge {
            display: inline-flex;
            align-items: center;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 750;
        }
        .staff-management-page .account-status-badge.active {
            color: #176b45;
            background: #e2f5eb;
        }
        .staff-management-page .account-status-badge.inactive {
            color: #9b3434;
            background: #fde9e9;
        }
        @media (max-width: 760px) {
            .staff-management-page .staff-stats { grid-template-columns: 1fr; }
            .staff-management-page .staff-searchbar { align-items: stretch; }
            .staff-management-page .staff-searchbar > * { width: 100%; }
        }
        .staff-management-page .dashboard-footer {
            color: #8491a3;
            font-size: 12px;
            padding: 24px 0 10px;
        }
        @media (max-width: 760px) {
            .staff-management-page .dashboard-panel {
                padding: 20px 16px;
            }
            .staff-management-page .dashboard-panel form[action="staff.php"]:not([style]) {
                grid-template-columns: 1fr;
            }
            .staff-management-page .dashboard-topbar {
                gap: 16px;
                align-items: flex-start;
            }
        }

        /* Topbar profile and quick logout button */
        .staff-topbar-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 14px;
            flex-shrink: 0;
        }
        .staff-topbar-logout {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 11px 16px;
            border-radius: 9px;
            background: #244783;
            color: #ffffff !important;
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
            transition: background .2s ease, transform .2s ease;
        }
        .staff-topbar-logout:hover {
            background: #193563;
            transform: translateY(-1px);
        }
        @media (max-width: 600px) {
            .staff-topbar-actions { gap: 9px; }
            .staff-topbar-logout { padding: 9px 11px; font-size: 12px; }
        }


        /* Admin Portal branded heading — top-left only */
        .staff-management-page .dashboard-topbar .admin-brand-heading {
            display: flex;
            align-items: center;
            gap: 17px;
            min-width: 0;
        }
        .staff-management-page .dashboard-topbar .admin-brand-icon {
            width: 58px;
            height: 58px;
            min-width: 58px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 17px;
            background: linear-gradient(145deg, #e4efff, #d5e5ff);
            color: #2870c6;
            font-size: 27px;
            font-weight: 800;
            box-shadow: inset 0 0 0 1px rgba(54,112,190,.08);
        }
        .staff-management-page .dashboard-topbar .admin-brand-divider {
            width: 2px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 2px;
            background: #c8d8ef;
        }
        .staff-management-page .dashboard-topbar .admin-brand-copy { min-width: 0; }
        .staff-management-page .dashboard-topbar .admin-brand-copy h2 {
            margin: 0 0 5px;
            color: #183b70;
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.55px;
            line-height: 1.2;
        }
        .staff-management-page .dashboard-topbar .admin-brand-copy p {
            margin: 0;
            color: #62748f;
            font-size: 12px;
            line-height: 1.45;
        }
        .staff-management-page .dashboard-topbar .admin-brand-decoration {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-left: 8px;
            color: #8ab5f0;
            opacity: .9;
            font-size: 28px;
            line-height: 1;
        }
        .staff-management-page .dashboard-topbar .admin-brand-pulse {
            font-size: 38px;
            font-weight: 400;
            transform: scaleX(1.25);
        }
        @media (max-width: 900px) {
            .staff-management-page .dashboard-topbar .admin-brand-decoration { display: none; }
        }
        @media (max-width: 650px) {
            .staff-management-page .dashboard-topbar .admin-brand-heading { gap: 10px; }
            .staff-management-page .dashboard-topbar .admin-brand-icon {
                width: 46px;
                height: 46px;
                min-width: 46px;
                border-radius: 13px;
                font-size: 23px;
            }
            .staff-management-page .dashboard-topbar .admin-brand-divider { height: 40px; }
            .staff-management-page .dashboard-topbar .admin-brand-copy h2 { font-size: 18px; }
            .staff-management-page .dashboard-topbar .admin-brand-copy p { font-size: 11px; }
        }
    </style>
</head>

<body class="dashboard-body">

<div class="dashboard-layout">

    <!-- Sidebar -->
    <aside class="sidebar">

        <div class="sidebar-brand">
            <img
                src="../assets/images/meditrack_logo.png"
                alt="MediTrack Logo"
                style="display:block; width:108px; height:108px; object-fit:contain; background:#ffffff; padding:5px; border-radius:5px; margin:0 0 15px;"
            >
            <p>Admin Portal</p>
        </div>

        <nav class="sidebar-nav">

            <a href="dashboard.php" class="nav-link">
                <span>⌂</span>
                Dashboard
            </a>

            <a href="staff.php" class="nav-link active">
                <span>♙</span>
                Manage Clinic Staff
            </a>

            <a href="doctors.php" class="nav-link">
                <span>✚</span>
                Manage Doctors
            </a>

            <a href="schedules.php" class="nav-link">
                <span>▦</span>
                Doctor Schedules
            </a>

            <a href="appointments.php" class="nav-link">
                <span>▤</span>
                Appointments
            </a>

            <a href="reports.php" class="nav-link">
                <span>▥</span>
                Reports
            </a>

            <a href="logout.php" class="nav-link">
                <span>⇥</span>
                Logout
            </a>

        </nav>

        <div class="sidebar-footer">
            <p>Clinic Appointment and Queue Tracking System</p>
        </div>

    </aside>

    <!-- Main Content -->
    <main class="dashboard-main staff-management-page">

        <header class="dashboard-topbar">

            <div class="admin-brand-heading">
                <div class="admin-brand-icon" aria-hidden="true"><span>♙</span></div>
                <div class="admin-brand-divider" aria-hidden="true"></div>
                <div class="admin-brand-copy">
                    <h2>Manage Clinic Staff</h2>
                    <p>Create and manage clinic staff accounts.</p>
                </div>
                <div class="admin-brand-decoration" aria-hidden="true">
                    <span>♡</span><span class="admin-brand-pulse">⌁</span>
                </div>
            </div>

            <div class="staff-topbar-actions">
                <div class="patient-profile">

                    <div class="profile-avatar">A</div>

                    <div>
                        <strong>
                            <?php echo htmlspecialchars($_SESSION['full_name']); ?>
                        </strong>
                        <small>Administrator</small>
                    </div>

                </div>
                <a href="logout.php" class="staff-topbar-logout">
                    <span aria-hidden="true">⇥</span>
                    Logout
                </a>
            </div>

        </header>

        <!-- Messages -->
        <?php if ($error !== ""): ?>
            <p class="staff-feedback staff-feedback-error">
                <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endif; ?>

        <?php if ($success !== ""): ?>
            <p class="staff-feedback staff-feedback-success">
                <?php echo htmlspecialchars($success); ?>
            </p>
        <?php endif; ?>

        <!-- Clinic Staff Summary -->
        <section class="staff-stats">
            <div class="staff-stat-card">
                <p>Total Clinic Staff</p>
                <strong><?php echo (int)($staff_stats['total'] ?? 0); ?></strong>
                <small>All registered clinic staff accounts</small>
            </div>
            <div class="staff-stat-card">
                <p>Active Accounts</p>
                <strong><?php echo (int)($staff_stats['active'] ?? 0); ?></strong>
                <small>Accounts currently enabled</small>
            </div>
            <div class="staff-stat-card">
                <p>Inactive Accounts</p>
                <strong><?php echo (int)($staff_stats['inactive'] ?? 0); ?></strong>
                <small>Accounts currently disabled</small>
            </div>
        </section>

        <!-- Add / Edit Staff Form -->
        <section class="dashboard-panel">

            <h3>
                <?php echo $edit_staff ? "Edit Clinic Staff" : "Add New Clinic Staff"; ?>
            </h3>

            <form method="POST" action="staff.php">

                <input
                    type="hidden"
                    name="action"
                    value="<?php echo $edit_staff ? 'edit' : 'add'; ?>"
                >

                <?php if ($edit_staff): ?>
                    <input
                        type="hidden"
                        name="user_id"
                        value="<?php echo $edit_staff['user_id']; ?>"
                    >
                <?php endif; ?>

                <div class="form-group">

                    <label>Full Name</label>

                    <input
                        type="text"
                        name="full_name"
                        placeholder="Enter staff full name"
                        value="<?php echo htmlspecialchars($edit_staff['full_name'] ?? ''); ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Email Address</label>

                    <input
                        type="email"
                        name="email"
                        placeholder="Enter staff email"
                        value="<?php echo htmlspecialchars($edit_staff['email'] ?? ''); ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Phone Number</label>

                    <input
                        type="text"
                        name="phone_number"
                        placeholder="Enter phone number"
                        value="<?php echo htmlspecialchars($edit_staff['phone_number'] ?? ''); ?>"
                        required
                    >

                </div>

                <?php if (!$edit_staff): ?>

                    <div class="form-group">

                        <label>Password</label>

                        <input
                            type="password"
                            name="password"
                            placeholder="Minimum 8 characters"
                            minlength="8"
                            required
                        >

                    </div>

                <?php endif; ?>

                <button type="submit" class="dashboard-action">
                    <?php echo $edit_staff ? "Update Staff" : "Add Clinic Staff"; ?>
                </button>

                <?php if ($edit_staff): ?>

                    <a href="staff.php" class="dashboard-action">
                        Cancel
                    </a>

                <?php endif; ?>

            </form>

        </section>

        <!-- Staff Records -->
        <section class="dashboard-panel" style="margin-top:25px;">

            <h3>Clinic Staff Records</h3>

            <form method="GET" action="staff.php" class="staff-searchbar">
                <div class="search-field">
                    <label for="staff_search">Search Staff</label>
                    <input
                        type="text"
                        id="staff_search"
                        name="search"
                        placeholder="Search by name, email or phone number"
                        value="<?php echo htmlspecialchars($staff_search, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <button type="submit">Search</button>
                <a href="staff.php">Reset</a>
            </form>
            <p class="staff-list-meta">
                Showing Clinic Staff accounts<?php echo $staff_search !== '' ? ' matching your search' : ''; ?>.
            </p>

            <div style="overflow-x:auto;">

                <table style="width:100%; border-collapse:collapse;">

                    <thead>
                        <tr>
                            <th style="padding:12px; text-align:left;">ID</th>
                            <th style="padding:12px; text-align:left;">Full Name</th>
                            <th style="padding:12px; text-align:left;">Email</th>
                            <th style="padding:12px; text-align:left;">Phone</th>
                            <th style="padding:12px; text-align:left;">Status</th>
                            <th style="padding:12px; text-align:left;">Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($staff_result && $staff_result->num_rows > 0): ?>

                            <?php while ($staff = $staff_result->fetch_assoc()): ?>

                                <tr>

                                    <td style="padding:12px;">
                                        <?php echo $staff['user_id']; ?>
                                    </td>

                                    <td style="padding:12px;">
                                        <div class="staff-name-cell">
                                            <span class="staff-avatar">
                                                <?php
                                                $staffInitials = '';
                                                foreach (preg_split('/\\s+/', trim($staff['full_name'])) as $namePart) {
                                                    if ($namePart !== '') $staffInitials .= strtoupper(substr($namePart, 0, 1));
                                                    if (strlen($staffInitials) >= 2) break;
                                                }
                                                echo htmlspecialchars($staffInitials, ENT_QUOTES, 'UTF-8');
                                                ?>
                                            </span>
                                            <span><?php echo htmlspecialchars($staff['full_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        </div>
                                    </td>

                                    <td style="padding:12px;">
                                        <?php echo htmlspecialchars($staff['email']); ?>
                                    </td>

                                    <td style="padding:12px;">
                                        <?php echo htmlspecialchars($staff['phone_number'] ?? '-'); ?>
                                    </td>

                                    <td style="padding:12px;">
                                        <span class="account-status-badge <?php echo strtolower(htmlspecialchars($staff['account_status'], ENT_QUOTES, 'UTF-8')); ?>">
                                            <?php echo htmlspecialchars($staff['account_status'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>

                                    <td style="padding:12px;">

                                        <a
                                            href="staff.php?edit=<?php echo $staff['user_id']; ?>"
                                            class="dashboard-action"
                                        >
                                            Edit
                                        </a>

                                        <form
                                            method="POST"
                                            action="staff.php"
                                            style="display:inline;"
                                            onsubmit="return confirm('Are you sure you want to change this staff account status?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="toggle_status"
                                            >

                                            <input
                                                type="hidden"
                                                name="user_id"
                                                value="<?php echo $staff['user_id']; ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="new_status"
                                                value="<?php echo $staff['account_status'] === 'Active' ? 'Inactive' : 'Active'; ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="dashboard-action"
                                            >
                                                <?php echo $staff['account_status'] === 'Active' ? 'Deactivate' : 'Activate'; ?>
                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6" style="padding:15px; text-align:center;">
                                    <?php echo $staff_search !== '' ? 'No clinic staff accounts match your search.' : 'No Clinic Staff Records Available.'; ?>
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer class="dashboard-footer">
            <p>© 2026 MediTrack. All rights reserved.</p>
        </footer>

    </main>

</div>

</body>
</html>
