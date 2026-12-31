
<?php
session_start();

require_once '../config/database.php';

// Check login session
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// Allow Admin only
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'Admin') {
    header("Location: ../login.php");
    exit;
}

$error = "";
$success = "";

// Handle form submissions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST['action'] ?? '';

    // ADD DOCTOR
    if ($action === 'add') {

        $doctor_name = trim($_POST['doctor_name'] ?? '');
        $specialization = trim($_POST['specialization'] ?? '');

        if (empty($doctor_name) || empty($specialization)) {

            $error = "Please complete all fields.";

        } else {

            $stmt = $conn->prepare(
                "INSERT INTO doctor
                (doctor_name, specialization, doctor_status)
                VALUES (?, ?, 'Active')"
            );

            $stmt->bind_param(
                "ss",
                $doctor_name,
                $specialization
            );

            if ($stmt->execute()) {
                $success = "Doctor added successfully.";
            } else {
                $error = "Unable to add doctor.";
            }

            $stmt->close();
        }
    }

    // EDIT DOCTOR
    elseif ($action === 'edit') {

        $doctor_id = filter_input(
            INPUT_POST,
            'doctor_id',
            FILTER_VALIDATE_INT
        );

        $doctor_name = trim($_POST['doctor_name'] ?? '');
        $specialization = trim($_POST['specialization'] ?? '');

        if (
            !$doctor_id ||
            empty($doctor_name) ||
            empty($specialization)
        ) {

            $error = "Please complete all fields.";

        } else {

            $stmt = $conn->prepare(
                "UPDATE doctor
                 SET doctor_name = ?,
                     specialization = ?
                 WHERE doctor_id = ?"
            );

            $stmt->bind_param(
                "ssi",
                $doctor_name,
                $specialization,
                $doctor_id
            );

            if ($stmt->execute()) {
                $success = "Doctor details updated successfully.";
            } else {
                $error = "Unable to update doctor details.";
            }

            $stmt->close();
        }
    }

    // ACTIVATE / DEACTIVATE DOCTOR
    elseif ($action === 'toggle_status') {

        $doctor_id = filter_input(
            INPUT_POST,
            'doctor_id',
            FILTER_VALIDATE_INT
        );

        $new_status = $_POST['new_status'] ?? '';

        if (
            !$doctor_id ||
            !in_array($new_status, ['Active', 'Inactive'], true)
        ) {

            $error = "Invalid doctor status.";

        } else {

            $stmt = $conn->prepare(
                "UPDATE doctor
                 SET doctor_status = ?
                 WHERE doctor_id = ?"
            );

            $stmt->bind_param(
                "si",
                $new_status,
                $doctor_id
            );

            if ($stmt->execute()) {
                $success = "Doctor status updated successfully.";
            } else {
                $error = "Unable to update doctor status.";
            }

            $stmt->close();
        }
    }
}

// Get doctor record for editing
$edit_doctor = null;

if (isset($_GET['edit'])) {

    $edit_id = filter_input(
        INPUT_GET,
        'edit',
        FILTER_VALIDATE_INT
    );

    if ($edit_id) {

        $stmt = $conn->prepare(
            "SELECT doctor_id, doctor_name, specialization
             FROM doctor
             WHERE doctor_id = ?"
        );

        $stmt->bind_param("i", $edit_id);
        $stmt->execute();

        $edit_doctor = $stmt->get_result()->fetch_assoc();

        $stmt->close();
    }
}

// Doctor statistics
$doctor_stats_result = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(doctor_status = 'Active') AS active,
        SUM(doctor_status = 'Inactive') AS inactive
    FROM doctor
");
$doctor_stats = $doctor_stats_result ? $doctor_stats_result->fetch_assoc() : [
    'total' => 0, 'active' => 0, 'inactive' => 0
];

// Search active doctor records.
// Inactive doctor records remain in the database to preserve appointment history.
$doctor_search = trim($_GET['search'] ?? '');
$sql = "
    SELECT doctor_id, doctor_name, specialization, doctor_status
    FROM doctor
    WHERE doctor_status = 'Active'
";
$doctor_params = [];
$doctor_types = '';
if ($doctor_search !== '') {
    $sql .= " AND (doctor_name LIKE ? OR specialization LIKE ?)";
    $search_keyword = '%' . $doctor_search . '%';
    $doctor_params = [$search_keyword, $search_keyword];
    $doctor_types = 'ss';
}
$sql .= " ORDER BY doctor_id DESC";
$doctor_stmt = $conn->prepare($sql);
if ($doctor_types !== '') {
    $doctor_stmt->bind_param($doctor_types, ...$doctor_params);
}
$doctor_stmt->execute();
$doctor_result = $doctor_stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>MediTrack - Manage Doctors</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .doctor-table {
            width: 100%;
            border-collapse: collapse;
        }

        .doctor-table th,
        .doctor-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }

        .doctor-table th {
            background: #f3f5fb;
            color: #243f75;
        }

        .doctor-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }

        .status-active {
            background: #d1fae5;
            color: #065f46;
        }

        .status-inactive {
            background: #fee2e2;
            color: #991b1b;
        }

        .doctor-table-wrapper {
            overflow-x: auto;
        }

        .form-group {
            margin-bottom: 18px;
        }

        /* Admin Portal branded heading — top-left only */
        .doctor-management-page .dashboard-topbar .admin-brand-heading {
            display: flex;
            align-items: center;
            gap: 17px;
            min-width: 0;
        }
        .doctor-management-page .dashboard-topbar .admin-brand-icon {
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
        .doctor-management-page .dashboard-topbar .admin-brand-divider {
            width: 2px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 2px;
            background: #c8d8ef;
        }
        .doctor-management-page .dashboard-topbar .admin-brand-copy { min-width: 0; }
        .doctor-management-page .dashboard-topbar .admin-brand-copy h2 {
            margin: 0 0 5px;
            color: #183b70;
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.55px;
            line-height: 1.2;
        }
        .doctor-management-page .dashboard-topbar .admin-brand-copy p {
            margin: 0;
            color: #62748f;
            font-size: 12px;
            line-height: 1.45;
        }
        .doctor-management-page .dashboard-topbar .admin-brand-decoration {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-left: 8px;
            color: #8ab5f0;
            opacity: .9;
            font-size: 28px;
            line-height: 1;
        }
        .doctor-management-page .dashboard-topbar .admin-brand-pulse {
            font-size: 38px;
            font-weight: 400;
            transform: scaleX(1.25);
        }
        @media (max-width: 900px) {
            .doctor-management-page .dashboard-topbar .admin-brand-decoration { display: none; }
        }
        @media (max-width: 650px) {
            .doctor-management-page .dashboard-topbar .admin-brand-heading { gap: 10px; }
            .doctor-management-page .dashboard-topbar .admin-brand-icon {
                width: 46px;
                height: 46px;
                min-width: 46px;
                border-radius: 13px;
                font-size: 23px;
            }
            .doctor-management-page .dashboard-topbar .admin-brand-divider { height: 40px; }
            .doctor-management-page .dashboard-topbar .admin-brand-copy h2 { font-size: 18px; }
            .doctor-management-page .dashboard-topbar .admin-brand-copy p { font-size: 11px; }
        }
    </style>

    <style>
        /* Manage Doctors redesign: main content only. Sidebar is intentionally unchanged. */
        .doctor-management-page .dashboard-topbar {
            margin-bottom: 26px;
            align-items: center;
        }
        .doctor-management-page .dashboard-topbar h2 {
            color: #183b70;
            font-size: 28px;
            font-weight: 750;
            letter-spacing: -0.6px;
            margin-bottom: 7px;
        }
        .doctor-management-page .dashboard-topbar p {
            color: #718096;
            font-size: 14px;
        }

        /* Topbar profile and quick Logout button */
        .doctor-management-page .topbar-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 14px;
            flex-shrink: 0;
        }
        .doctor-management-page .topbar-logout {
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
        .doctor-management-page .topbar-logout:hover {
            background: #193563;
            transform: translateY(-1px);
        }
        @media (max-width: 600px) {
            .doctor-management-page .topbar-actions { gap: 9px; }
            .doctor-management-page .topbar-logout { padding: 9px 11px; font-size: 12px; }
        }

        .doctor-management-page .patient-profile {
            background: #fff;
            border: 1px solid #e7edf6;
            border-radius: 14px;
            padding: 10px 16px;
            box-shadow: 0 5px 18px rgba(24, 59, 112, .05);
        }
        .doctor-management-page .dashboard-panel {
            background: #fff;
            border: 1px solid #e8edf5;
            border-radius: 18px;
            padding: 26px 28px;
            box-shadow: 0 8px 28px rgba(31, 55, 90, .055);
        }
        .doctor-management-page .dashboard-panel h3 {
            color: #203b63;
            font-size: 20px;
            font-weight: 750;
            margin: 0 0 22px;
            letter-spacing: -.25px;
        }
        .doctor-management-page .dashboard-panel form[action="doctors.php"]:not([style]) {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px 22px;
        }
        .doctor-management-page .dashboard-panel form[action="doctors.php"] .form-group {
            margin: 0;
        }
        .doctor-management-page .dashboard-panel form[action="doctors.php"] label {
            display: block;
            color: #34445c;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .doctor-management-page .dashboard-panel form[action="doctors.php"] input:not([type="hidden"]) {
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
        .doctor-management-page .dashboard-panel form[action="doctors.php"] input:focus {
            border-color: #315f9f;
            background: #fff;
            box-shadow: 0 0 0 3px rgba(49, 95, 159, .12);
        }
        .doctor-management-page .dashboard-panel form[action="doctors.php"] > button,
        .doctor-management-page .dashboard-panel form[action="doctors.php"] > a {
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
        .doctor-management-page .dashboard-panel form[action="doctors.php"] > button:hover,
        .doctor-management-page .dashboard-panel form[action="doctors.php"] > a:hover {
            background: #183762;
            box-shadow: 0 6px 14px rgba(36, 71, 127, .18);
            transform: translateY(-1px);
        }
        .doctor-management-page .doctor-table-wrapper {
            border: 1px solid #e8edf5;
            border-radius: 12px;
            overflow-x: auto;
        }
        .doctor-management-page table.doctor-table {
            min-width: 680px;
            border-collapse: separate;
            border-spacing: 0;
            background: #fff;
        }
        .doctor-management-page table.doctor-table th {
            padding: 15px 16px;
            background: #f3f6fb;
            color: #52647d;
            font-size: 12px;
            font-weight: 750;
            text-transform: uppercase;
            letter-spacing: .55px;
            border-bottom: 1px solid #e5ebf3;
            white-space: nowrap;
        }
        .doctor-management-page table.doctor-table td {
            padding: 16px;
            color: #3d4d63;
            font-size: 13px;
            border-bottom: 1px solid #edf1f6;
            vertical-align: middle;
        }
        .doctor-management-page table.doctor-table tbody tr:last-child td {
            border-bottom: 0;
        }
        .doctor-management-page table.doctor-table tbody tr:hover {
            background: #f8faff;
        }
        .doctor-management-page table.doctor-table tbody td:first-child {
            color: #718096;
            font-weight: 700;
        }
        .doctor-management-page table.doctor-table tbody td:nth-child(2) {
            color: #253b5a;
            font-weight: 700;
        }
        .doctor-management-page .doctor-status {
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 750;
            letter-spacing: .2px;
        }
        .doctor-management-page .doctor-table td a.dashboard-action,
        .doctor-management-page .doctor-table td button.dashboard-action {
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
        .doctor-management-page .doctor-table td button.dashboard-action {
            background: #fff7ed;
            border-color: #fed7aa;
            color: #b45309;
        }
        .doctor-management-page .staff-feedback {
            padding: 13px 16px;
            margin: 0 0 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
        }
        .doctor-management-page .staff-feedback-error {
            color: #b42318 !important;
            background: #fff1f0;
            border: 1px solid #ffd5d2;
        }
        .doctor-management-page .staff-feedback-success {
            color: #18794e !important;
            background: #ecfdf3;
            border: 1px solid #b7ebc9;
        }

        .doctor-management-page .doctor-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin: 0 0 22px;
        }
        .doctor-management-page .doctor-stat-card {
            position: relative;
            overflow: hidden;
            background: #fff;
            border: 1px solid #e8edf5;
            border-radius: 15px;
            padding: 19px 21px;
            box-shadow: 0 7px 22px rgba(31,55,90,.045);
        }
        .doctor-management-page .doctor-stat-card p {
            color: #718096;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 9px;
        }
        .doctor-management-page .doctor-stat-card strong {
            color: #24477f;
            font-size: 29px;
            font-weight: 800;
        }
        .doctor-management-page .doctor-stat-card small {
            display: block;
            color: #98a3b4;
            font-size: 11px;
            margin-top: 5px;
        }
        .doctor-management-page .doctor-searchbar {
            display: flex;
            align-items: end;
            flex-wrap: wrap;
            gap: 11px;
            margin: 0 0 18px;
        }
        .doctor-management-page .doctor-searchbar .search-field {
            flex: 1;
            min-width: 220px;
        }
        .doctor-management-page .doctor-searchbar label {
            display: block;
            color: #52647d;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 7px;
        }
        .doctor-management-page .doctor-searchbar input {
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
        .doctor-management-page .doctor-searchbar button,
        .doctor-management-page .doctor-searchbar a {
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
        .doctor-management-page .doctor-searchbar a {
            background: #eef2f7;
            color: #52647d;
        }
        .doctor-management-page .doctor-list-meta {
            color: #8995a7;
            font-size: 12px;
            margin: -10px 0 16px;
        }
        .doctor-management-page .doctor-name-cell {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .doctor-management-page .doctor-avatar {
            width: 34px;
            height: 34px;
            flex: 0 0 34px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: #eaf1fb;
            color: #24477f;
            font-size: 13px;
            font-weight: 800;
        }
        @media (max-width: 760px) {
            .doctor-management-page .doctor-stats { grid-template-columns: 1fr; }
            .doctor-management-page .doctor-searchbar { align-items: stretch; }
            .doctor-management-page .doctor-searchbar > * { width: 100%; }
        }
        .doctor-management-page .dashboard-footer {
            color: #8491a3;
            font-size: 12px;
            padding: 24px 0 10px;
        }
        @media (max-width: 760px) {
            .doctor-management-page .dashboard-panel {
                padding: 20px 16px;
            }
            .doctor-management-page .dashboard-panel form[action="doctors.php"]:not([style]) {
                grid-template-columns: 1fr;
            }
            .doctor-management-page .dashboard-topbar {
                gap: 16px;
                align-items: flex-start;
            }
        }

        /* Keep the Admin sidebar visible while scrolling, without showing its inner scrollbar. */
        .dashboard-layout > .sidebar {
            position: sticky;
            top: 0;
            height: 100vh;
            align-self: flex-start;
            overflow-y: auto;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }

        .dashboard-layout > .sidebar::-webkit-scrollbar {
            display: none;
            width: 0;
        }

        /* MediTrack logo in the existing Admin sidebar */
        .sidebar-brand .sidebar-brand-logo {
            display: block;
            width: 108px;
            height: 108px;
            object-fit: contain;
            background: #fff;
            padding: 5px;
            border-radius: 5px;
            margin: 0 0 15px;
            box-sizing: border-box;
        }
    </style>

</head>

<body class="dashboard-body">

<div class="dashboard-layout">

    <!-- Sidebar -->
    <aside class="sidebar">

        <div class="sidebar-brand">
            <img src="../assets/images/meditrack_logo.png" alt="MediTrack Logo" class="sidebar-brand-logo">
            <p>Admin Portal</p>
        </div>

        <nav class="sidebar-nav">

            <a href="dashboard.php" class="nav-link">
                <span>⌂</span>
                Dashboard
            </a>

            <a href="staff.php" class="nav-link">
                <span>♙</span>
                Manage Clinic Staff
            </a>

            <a href="doctors.php" class="nav-link active">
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
    <main class="dashboard-main doctor-management-page">

        <header class="dashboard-topbar">

            <div class="admin-brand-heading">
                <div class="admin-brand-icon" aria-hidden="true"><span>✚</span></div>
                <div class="admin-brand-divider" aria-hidden="true"></div>
                <div class="admin-brand-copy">
                    <h2>Manage Doctors</h2>
                    <p>Add and manage clinic doctor records.</p>
                </div>
                <div class="admin-brand-decoration" aria-hidden="true">
                    <span>♡</span><span class="admin-brand-pulse">⌁</span>
                </div>
            </div>

            <div class="topbar-actions">
                <div class="patient-profile">
                    <div class="profile-avatar">A</div>
                    <div>
                        <strong>
                            <?php echo htmlspecialchars($_SESSION['full_name']); ?>
                        </strong>
                        <small>Administrator</small>
                    </div>
                </div>
                <a href="logout.php" class="topbar-logout">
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

        <!-- Doctor Summary -->
        <section class="doctor-stats">
            <div class="doctor-stat-card">
                <p>Total Doctors</p>
                <strong><?php echo (int)($doctor_stats['total'] ?? 0); ?></strong>
                <small>All registered doctor records</small>
            </div>
            <div class="doctor-stat-card">
                <p>Active Doctors</p>
                <strong><?php echo (int)($doctor_stats['active'] ?? 0); ?></strong>
                <small>Available in the active doctor list</small>
            </div>
            <div class="doctor-stat-card">
                <p>Inactive Doctors</p>
                <strong><?php echo (int)($doctor_stats['inactive'] ?? 0); ?></strong>
                <small>Records retained for appointment history</small>
            </div>
        </section>

        <!-- Add / Edit Doctor Form -->
        <section class="dashboard-panel">

            <h3>
                <?php echo $edit_doctor ? "Edit Doctor" : "Add New Doctor"; ?>
            </h3>

            <form method="POST" action="doctors.php">

                <input
                    type="hidden"
                    name="action"
                    value="<?php echo $edit_doctor ? 'edit' : 'add'; ?>"
                >

                <?php if ($edit_doctor): ?>
                    <input
                        type="hidden"
                        name="doctor_id"
                        value="<?php echo $edit_doctor['doctor_id']; ?>"
                    >
                <?php endif; ?>

                <div class="form-group">

                    <label>Doctor Name</label>

                    <input
                        type="text"
                        name="doctor_name"
                        placeholder="Enter doctor name"
                        value="<?php echo htmlspecialchars($edit_doctor['doctor_name'] ?? ''); ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Specialization</label>

                    <input
                        type="text"
                        name="specialization"
                        placeholder="Enter doctor specialization"
                        value="<?php echo htmlspecialchars($edit_doctor['specialization'] ?? ''); ?>"
                        required
                    >

                </div>

                <button type="submit" class="dashboard-action">
                    <?php echo $edit_doctor ? "Update Doctor" : "Add Doctor"; ?>
                </button>

                <?php if ($edit_doctor): ?>

                    <a href="doctors.php" class="dashboard-action">
                        Cancel
                    </a>

                <?php endif; ?>

            </form>

        </section>

        <!-- Doctor Records -->
        <section class="dashboard-panel" style="margin-top:25px;">

            <h3>Doctor Records</h3>

            <form method="GET" action="doctors.php" class="doctor-searchbar">
                <div class="search-field">
                    <label for="doctor_search">Search Doctor / Specialization</label>
                    <input
                        type="text"
                        id="doctor_search"
                        name="search"
                        placeholder="Enter doctor name or specialization"
                        value="<?php echo htmlspecialchars($doctor_search, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <button type="submit">Search</button>
                <a href="doctors.php">Reset</a>
            </form>
            <p class="doctor-list-meta">
                Showing active doctors<?php echo $doctor_search !== '' ? ' matching your search' : ''; ?>.
                Inactive records are retained to protect appointment history.
            </p>

            <div class="doctor-table-wrapper">

                <table class="doctor-table">

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Doctor Name</th>
                            <th>Specialization</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($doctor_result && $doctor_result->num_rows > 0): ?>

                            <?php while ($doctor = $doctor_result->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <?php echo $doctor['doctor_id']; ?>
                                    </td>

                                    <td>
                                        <div class="doctor-name-cell">
                                            <span class="doctor-avatar">
                                                <?php
                                                $doctorInitials = '';
                                                foreach (preg_split('/\\s+/', trim($doctor['doctor_name'])) as $namePart) {
                                                    if ($namePart !== '') $doctorInitials .= strtoupper(substr($namePart, 0, 1));
                                                    if (strlen($doctorInitials) >= 2) break;
                                                }
                                                echo htmlspecialchars($doctorInitials, ENT_QUOTES, 'UTF-8');
                                                ?>
                                            </span>
                                            <span><?php echo htmlspecialchars($doctor['doctor_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        </div>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($doctor['specialization']); ?>
                                    </td>

                                    <td>
                                        <span class="doctor-status status-<?php echo strtolower(htmlspecialchars($doctor['doctor_status'])); ?>">
                                            <?php echo htmlspecialchars($doctor['doctor_status']); ?>
                                        </span>
                                    </td>

                                    <td>

                                        <a
                                            href="doctors.php?edit=<?php echo $doctor['doctor_id']; ?>"
                                            class="dashboard-action"
                                        >
                                            Edit
                                        </a>

                                        <form
                                            method="POST"
                                            action="doctors.php"
                                            style="display:inline;"
                                            onsubmit="return confirm('Are you sure you want to change this doctor status?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="toggle_status"
                                            >

                                            <input
                                                type="hidden"
                                                name="doctor_id"
                                                value="<?php echo $doctor['doctor_id']; ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="new_status"
                                                value="<?php echo $doctor['doctor_status'] === 'Active' ? 'Inactive' : 'Active'; ?>"
                                            >

                                            <button type="submit" class="dashboard-action">
                                                <?php echo $doctor['doctor_status'] === 'Active' ? 'Deactivate' : 'Activate'; ?>
                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="5" style="padding:15px; text-align:center;">
                                    <?php echo $doctor_search !== '' ? 'No active doctors match your search.' : 'No Active Doctor Records Available.'; ?>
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
