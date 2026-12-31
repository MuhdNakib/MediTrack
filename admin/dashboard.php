
<?php
session_start();

require_once '../config/database.php';

// Check login session
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// Allow Admin role only
if ($_SESSION['role'] !== 'Admin') {
    header("Location: ../login.php");
    exit;
}

$full_name = htmlspecialchars($_SESSION['full_name'], ENT_QUOTES, 'UTF-8');

// Get total patients
$patient_result = $conn->query(
    "SELECT COUNT(*) AS total FROM patient"
);
$total_patients = $patient_result->fetch_assoc()['total'];

// Get active doctors
$doctor_result = $conn->query(
    "SELECT COUNT(*) AS total
     FROM doctor
     WHERE doctor_status = 'Active'"
);
$total_doctors = $doctor_result->fetch_assoc()['total'];

// Get active clinic staff
$staff_result = $conn->query(
    "SELECT COUNT(*) AS total
     FROM user
     WHERE role = 'Clinic Staff'
       AND account_status = 'Active'"
);
$total_staff = $staff_result->fetch_assoc()['total'];

// Get total appointments
$appointment_result = $conn->query(
    "SELECT COUNT(*) AS total FROM appointment"
);
$total_appointments = $appointment_result->fetch_assoc()['total'];

// Get pending appointments
$pending_result = $conn->query(
    "SELECT COUNT(*) AS total
     FROM appointment
     WHERE appointment_status = 'Pending'"
);
$pending_appointments = $pending_result->fetch_assoc()['total'];

// Get confirmed appointments
$confirmed_result = $conn->query(
    "SELECT COUNT(*) AS total
     FROM appointment
     WHERE appointment_status = 'Confirmed'"
);
$confirmed_appointments = $confirmed_result->fetch_assoc()['total'];

// Get completed appointments
$completed_result = $conn->query(
    "SELECT COUNT(*) AS total
     FROM appointment
     WHERE appointment_status = 'Completed'"
);
$completed_appointments = $completed_result->fetch_assoc()['total'];

// Monthly appointment trend for the last six months (based on appointment creation date)
$monthly_labels = [];
$monthly_values = [];
$monthly_sql = "
    SELECT DATE_FORMAT(created_at, '%Y-%m') AS month_key, COUNT(*) AS total
    FROM appointment
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
      AND created_at < DATE_ADD(LAST_DAY(CURDATE()), INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month_key ASC
";
$monthly_result = $conn->query($monthly_sql);
$monthly_map = [];
if ($monthly_result) {
    while ($row = $monthly_result->fetch_assoc()) {
        $monthly_map[$row['month_key']] = (int)$row['total'];
    }
}
for ($i = 5; $i >= 0; $i--) {
    $month_date = new DateTime("first day of -{$i} month");
    $month_key = $month_date->format('Y-m');
    $monthly_labels[] = $month_date->format('M');
    $monthly_values[] = $monthly_map[$month_key] ?? 0;
}
$monthly_max = max($monthly_values);
if ($monthly_max < 1) {
    $monthly_max = 1;
}

// Patient engagement: registered patients with at least one appointment
$engagement_result = $conn->query("
    SELECT COUNT(DISTINCT patient_id) AS patients_with_appointments
    FROM appointment
");
$patients_with_appointments = (int)($engagement_result->fetch_assoc()['patients_with_appointments'] ?? 0);
$patients_without_appointments = max(0, (int)$total_patients - $patients_with_appointments);
$patient_engagement_percent = (int)$total_patients > 0
    ? round(($patients_with_appointments / (int)$total_patients) * 100)
    : 0;

// Latest appointment records
$recent_sql = "
    SELECT
        a.appointment_id,
        a.appointment_date,
        a.appointment_time,
        a.appointment_status,
        u.full_name AS patient_name,
        d.doctor_name
    FROM appointment a
    INNER JOIN patient p ON a.patient_id = p.patient_id
    INNER JOIN user u ON p.user_id = u.user_id
    INNER JOIN doctor d ON a.doctor_id = d.doctor_id
    ORDER BY a.created_at DESC
    LIMIT 6
";
$recent_result = $conn->query($recent_sql);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MediTrack - Admin Dashboard</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* Keep the existing Admin Dashboard sidebar visible while the page scrolls. */
        .dashboard-layout > .sidebar {
            position: sticky;
            top: 0;
            height: 100vh;
            align-self: flex-start;
            overflow: visible;
            flex-shrink: 0;
        }

        /* Admin sidebar branding: logo only; navigation and sidebar layout remain unchanged. */
        .sidebar-brand img {
            width: 108px;
            height: 108px;
            object-fit: contain;
            display: block;
            background: #ffffff;
            border-radius: 5px;
            padding: 5px;
            margin-bottom: 15px;
        }

        /* Dashboard content only — the original sidebar is intentionally untouched. */
        .dashboard-main {
            min-width: 0;
            padding: 34px 38px 24px !important;
            background: #f4f7fc !important;
            color: #172b4d;
        }
        .dashboard-main, .dashboard-main * { box-sizing: border-box; }
        .dashboard-main .dashboard-topbar {
            display:flex; align-items:center; justify-content:space-between;
            gap:20px; margin:0 0 28px; padding:0;
        }
        .dashboard-main .dashboard-topbar h2 {
            margin:0; color:#142f5c; font-size:27px; font-weight:800; letter-spacing:-.7px;
        }
        .dashboard-main .dashboard-topbar p {
            margin:7px 0 0; color:#8290a6; font-size:13px;
        }
        .dashboard-main .patient-profile {
            display:flex; align-items:center; gap:12px; padding:9px 15px 9px 9px;
            background:#fff; border:1px solid #e8edf5; border-radius:16px;
            box-shadow:0 5px 18px rgba(27,54,93,.05);
        }
        /* Topbar profile and quick logout button */
        .dashboard-main .topbar-actions {
            display:flex; align-items:center; justify-content:flex-end;
            gap:14px; flex-shrink:0;
        }
        .dashboard-main .topbar-logout {
            display:inline-flex; align-items:center; justify-content:center; gap:8px;
            padding:11px 16px; border-radius:9px; background:#244783;
            color:#fff !important; text-decoration:none; font-size:13px;
            font-weight:700; white-space:nowrap;
            transition:background .2s ease,transform .2s ease;
        }
        .dashboard-main .topbar-logout:hover {
            background:#193563; transform:translateY(-1px);
        }
        .dashboard-main .profile-avatar {
            width:42px; height:42px; border-radius:13px; display:grid; place-items:center;
            background:linear-gradient(145deg,#2555a0,#4c83d4); color:#fff;
            font-size:17px; font-weight:800; box-shadow:0 5px 12px rgba(37,85,160,.2);
        }
        .dashboard-main .patient-profile strong { display:block; color:#20385e; font-size:13px; }
        .dashboard-main .patient-profile small { display:block; margin-top:3px; color:#8996aa; font-size:11px; }
        .dashboard-main .welcome-section {
            position:relative; isolation:isolate; overflow:hidden; display:flex; align-items:center;
            justify-content:space-between; min-height:205px; padding:34px 38px;
            margin:0 0 25px; border-radius:24px; color:#fff;
            background:linear-gradient(112deg,#122b55 0%,#1e4c91 57%,#3977c8 100%);
            box-shadow:0 16px 35px rgba(24,65,126,.18);
        }
        .dashboard-main .welcome-section:before,
        .dashboard-main .welcome-section:after {
            content:""; position:absolute; z-index:-1; border:1px solid rgba(255,255,255,.13);
            border-radius:50%;
        }
        .dashboard-main .welcome-section:before { width:330px;height:330px;right:5%;top:-205px; }
        .dashboard-main .welcome-section:after { width:245px;height:245px;right:-35px;bottom:-170px; }
        .dashboard-main .welcome-copy { max-width:650px; }
        .dashboard-main .welcome-kicker {
            display:inline-flex; align-items:center; gap:8px; margin-bottom:14px;
            color:#c9dcff; font-size:11px; font-weight:800; letter-spacing:1.6px; text-transform:uppercase;
        }
        .dashboard-main .welcome-kicker:before {
            content:""; width:7px;height:7px;border-radius:50%;background:#72e1c0;
            box-shadow:0 0 0 5px rgba(114,225,192,.13);
        }
        .dashboard-main .welcome-section h1 {
            margin:0; color:#fff; font-size:clamp(25px,3vw,35px); line-height:1.2;
            font-weight:800; letter-spacing:-1px;
        }
        .dashboard-main .welcome-section p {
            max-width:520px; margin:12px 0 0; color:#d3e2fa; font-size:14px; line-height:1.7;
        }
        .dashboard-main .welcome-date {
            align-self:flex-end; flex-shrink:0; padding:13px 17px; margin-left:20px;
            border:1px solid rgba(255,255,255,.2); border-radius:14px;
            background:rgba(255,255,255,.1); color:#fff; text-align:right;
            backdrop-filter:blur(8px);
        }
        .dashboard-main .welcome-date span { display:block; color:#c5d9f7; font-size:10px; text-transform:uppercase; letter-spacing:1.3px; }
        .dashboard-main .welcome-date strong { display:block; margin-top:5px; font-size:14px; }
        .dashboard-main .dashboard-section-heading {
            display:flex; align-items:end; justify-content:space-between; gap:15px;
            margin:29px 2px 15px;
        }
        .dashboard-main .dashboard-section-heading h3 {
            margin:0; color:#1b355d; font-size:17px; font-weight:800; letter-spacing:-.3px;
        }
        .dashboard-main .dashboard-section-heading p { margin:5px 0 0; color:#8996aa; font-size:12px; }
        .dashboard-main .summary-grid {
            display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:15px; margin:0;
        }
        .dashboard-main .summary-card {
            position:relative; display:flex; align-items:center; gap:15px; min-width:0;
            padding:21px 19px; border:1px solid #e9eef6; border-radius:18px;
            background:#fff; box-shadow:0 6px 20px rgba(26,53,91,.045);
            transition:transform .2s ease,box-shadow .2s ease;
        }
        .dashboard-main .summary-card:hover {
            transform:translateY(-3px); box-shadow:0 12px 25px rgba(26,53,91,.09);
        }
        .dashboard-main .summary-icon {
            display:grid; place-items:center; flex:0 0 47px; width:47px; height:47px;
            border-radius:15px; font-size:20px; font-weight:700;
        }
        .dashboard-main .appointment-icon { color:#3169bd; background:#eaf2ff; }
        .dashboard-main .queue-icon { color:#0b9b83; background:#e5f8f3; }
        .dashboard-main .history-icon { color:#8059c7; background:#f1ebff; }
        .dashboard-main .notification-icon { color:#d28a2b; background:#fff4e3; }
        .dashboard-main .summary-card p { margin:0 0 7px; color:#8290a5; font-size:11px; font-weight:700; }
        .dashboard-main .summary-card h2 { margin:0; color:#1a355e; font-size:27px; line-height:1; font-weight:800; letter-spacing:-.6px; }
        .dashboard-main .summary-card small { display:block; margin-top:7px; color:#a0aabb; font-size:10px; }
        .dashboard-main .dashboard-insights {
            display:grid; grid-template-columns:minmax(0,1.1fr) minmax(280px,.9fr);
            gap:17px; margin-top:18px;
        }
        .dashboard-main .dashboard-panel {
            min-width:0; padding:23px; margin:0; border:1px solid #e9eef6;
            border-radius:19px; background:#fff; box-shadow:0 6px 20px rgba(26,53,91,.045);
        }
        .dashboard-main .panel-heading {
            display:flex; align-items:flex-start; justify-content:space-between; gap:12px; margin-bottom:21px;
        }
        .dashboard-main .panel-heading h3 { margin:0; color:#1b355d; font-size:15px; font-weight:800; }
        .dashboard-main .panel-heading p { margin:5px 0 0; color:#94a0b2; font-size:11px; }
        .dashboard-main .panel-icon {
            display:grid; place-items:center; width:37px;height:37px; flex:0 0 37px;
            border-radius:12px; color:#3169bd; background:#edf4ff; font-size:17px;
        }
        .dashboard-main .status-row { margin:0 0 18px; }
        .dashboard-main .status-row:last-child { margin-bottom:0; }
        .dashboard-main .status-meta { display:flex; justify-content:space-between; gap:12px; margin-bottom:8px; }
        .dashboard-main .status-meta span { color:#687991; font-size:12px; font-weight:600; }
        .dashboard-main .status-meta strong { color:#233d65; font-size:12px; }
        .dashboard-main .progress-track { height:8px; overflow:hidden; border-radius:20px; background:#edf1f7; }
        .dashboard-main .progress-fill { height:100%; min-width:0; border-radius:20px; }
        .dashboard-main .progress-pending { background:linear-gradient(90deg,#e8b34b,#f5cf78); }
        .dashboard-main .progress-confirmed { background:linear-gradient(90deg,#3976c8,#75a8ed); }
        .dashboard-main .progress-completed { background:linear-gradient(90deg,#12a184,#67d3b4); }
        .dashboard-main .quick-links {
            display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:11px;
        }
        .dashboard-main .quick-link {
            display:flex; align-items:center; gap:10px; min-height:58px; padding:12px;
            border:1px solid #edf1f7; border-radius:13px; text-decoration:none;
            color:#29466f; background:#fbfcff; font-size:11px; font-weight:700;
            transition:all .18s ease;
        }
        .dashboard-main .quick-link:hover { border-color:#bcd1f1; background:#f0f6ff; transform:translateY(-2px); }
        .dashboard-main .quick-link span {
            display:grid; place-items:center; width:31px;height:31px; flex:0 0 31px;
            border-radius:10px; background:#eaf2ff; color:#3269b8; font-size:15px;
        }
        .dashboard-main .dashboard-footer {
            margin:27px 0 0; padding:18px 0 5px; border-top:1px solid #e7edf5;
            color:#a0aabb; text-align:center; font-size:11px;
        }

        /* Additional admin dashboard analytics */
        .dashboard-main .analytics-grid {
            display:grid; grid-template-columns:minmax(0,1.15fr) minmax(280px,.85fr);
            gap:17px; margin-top:18px;
        }
        .dashboard-main .chart-bars {
            display:grid; grid-template-columns:repeat(6,minmax(0,1fr));
            align-items:end; gap:14px; min-height:190px; padding:12px 4px 0;
        }
        .dashboard-main .chart-column {
            display:flex; flex-direction:column; align-items:center; justify-content:flex-end;
            gap:9px; min-width:0; height:180px;
        }
        .dashboard-main .chart-value { color:#49617f; font-size:11px; font-weight:800; }
        .dashboard-main .chart-bar-track {
            display:flex; align-items:flex-end; width:min(100%,34px); height:132px;
            overflow:hidden; border-radius:9px; background:#f0f4fa;
        }
        .dashboard-main .chart-bar {
            width:100%; min-height:3px; border-radius:9px 9px 3px 3px;
            background:linear-gradient(180deg,#6fa4ed,#2e65b5);
            transition:height .25s ease;
        }
        .dashboard-main .chart-month { color:#8492a7; font-size:10px; font-weight:700; }
        .dashboard-main .engagement-number {
            display:flex; align-items:baseline; gap:7px; margin:5px 0 16px;
        }
        .dashboard-main .engagement-number strong { color:#1b355d; font-size:34px; font-weight:850; }
        .dashboard-main .engagement-number span { color:#8996aa; font-size:12px; }
        .dashboard-main .engagement-track {
            height:11px; overflow:hidden; border-radius:20px; background:#edf1f7;
        }
        .dashboard-main .engagement-fill {
            height:100%; border-radius:20px;
            background:linear-gradient(90deg,#10a184,#65d1b3);
        }
        .dashboard-main .engagement-legend {
            display:flex; justify-content:space-between; gap:12px; margin-top:14px;
            color:#687991; font-size:11px;
        }
        .dashboard-main .engagement-legend strong { color:#233d65; }
        .dashboard-main .recent-panel { margin-top:18px; }
        .dashboard-main .recent-table-wrap { width:100%; overflow-x:auto; }
        .dashboard-main .recent-table {
            width:100%; border-collapse:collapse; min-width:620px;
        }
        .dashboard-main .recent-table th {
            padding:12px 13px; color:#8a98ac; background:#f8faff; text-align:left;
            font-size:10px; text-transform:uppercase; letter-spacing:.6px;
        }
        .dashboard-main .recent-table td {
            padding:14px 13px; border-bottom:1px solid #eef2f7;
            color:#52657f; font-size:11px;
        }
        .dashboard-main .recent-table tr:last-child td { border-bottom:0; }
        .dashboard-main .recent-table td strong { color:#263f65; font-size:11px; }
        .dashboard-main .recent-status {
            display:inline-block; padding:5px 9px; border-radius:20px;
            font-size:10px; font-weight:800; white-space:nowrap;
        }
        .dashboard-main .recent-status.pending { color:#a66a0a; background:#fff4df; }
        .dashboard-main .recent-status.confirmed { color:#2864ad; background:#eaf2ff; }
        .dashboard-main .recent-status.completed { color:#087e68; background:#e4f7f1; }
        .dashboard-main .recent-status.cancelled { color:#b34c55; background:#fff0f0; }
        .dashboard-main .recent-empty {
            padding:25px; color:#8996aa; text-align:center; font-size:12px;
        }
        @media (max-width:850px) {
            .dashboard-main .analytics-grid { grid-template-columns:1fr; }
        }
        @media (max-width:600px) {
            .dashboard-main .chart-bars { gap:7px; }
            .dashboard-main .chart-column { height:160px; }
            .dashboard-main .chart-bar-track { height:112px; }
            .dashboard-main .engagement-legend { flex-direction:column; }
        }

        @media (max-width:1200px) {
            .dashboard-main .summary-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
        }
        @media (max-width:850px) {
            .dashboard-main { padding:25px 22px 20px !important; }
            .dashboard-main .dashboard-insights { grid-template-columns:1fr; }
        }
        @media (max-width:600px) {
            .dashboard-main { padding:20px 14px !important; }
            .dashboard-main .dashboard-topbar { align-items:flex-start; }
            .dashboard-main .dashboard-topbar h2 { font-size:22px; }
            .dashboard-main .patient-profile { padding:7px; }
            .dashboard-main .patient-profile strong,.dashboard-main .patient-profile small { display:none; }
            .dashboard-main .topbar-actions { gap:9px; }
            .dashboard-main .topbar-logout { padding:9px 11px; font-size:12px; }
            .dashboard-main .welcome-section { display:block; padding:27px 23px; min-height:0; }
            .dashboard-main .welcome-section h1 { font-size:26px; }
            .dashboard-main .welcome-date { display:inline-block; margin:20px 0 0; text-align:left; }
            .dashboard-main .summary-grid { grid-template-columns:1fr; gap:11px; }
            .dashboard-main .summary-card { padding:17px; }
            .dashboard-main .dashboard-panel { padding:19px; }
            .dashboard-main .quick-links { grid-template-columns:1fr; }
        }

        /* Admin Portal branded heading — top-left only */
        .dashboard-main .dashboard-topbar .admin-brand-heading {
            display: flex;
            align-items: center;
            gap: 17px;
            min-width: 0;
        }
        .dashboard-main .dashboard-topbar .admin-brand-icon {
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
        .dashboard-main .dashboard-topbar .admin-brand-divider {
            width: 2px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 2px;
            background: #c8d8ef;
        }
        .dashboard-main .dashboard-topbar .admin-brand-copy { min-width: 0; }
        .dashboard-main .dashboard-topbar .admin-brand-copy h2 {
            margin: 0 0 5px;
            color: #183b70;
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.55px;
            line-height: 1.2;
        }
        .dashboard-main .dashboard-topbar .admin-brand-copy p {
            margin: 0;
            color: #62748f;
            font-size: 12px;
            line-height: 1.45;
        }
        .dashboard-main .dashboard-topbar .admin-brand-decoration {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-left: 8px;
            color: #8ab5f0;
            opacity: .9;
            font-size: 28px;
            line-height: 1;
        }
        .dashboard-main .dashboard-topbar .admin-brand-pulse {
            font-size: 38px;
            font-weight: 400;
            transform: scaleX(1.25);
        }
        @media (max-width: 900px) {
            .dashboard-main .dashboard-topbar .admin-brand-decoration { display: none; }
        }
        @media (max-width: 650px) {
            .dashboard-main .dashboard-topbar .admin-brand-heading { gap: 10px; }
            .dashboard-main .dashboard-topbar .admin-brand-icon {
                width: 46px;
                height: 46px;
                min-width: 46px;
                border-radius: 13px;
                font-size: 23px;
            }
            .dashboard-main .dashboard-topbar .admin-brand-divider { height: 40px; }
            .dashboard-main .dashboard-topbar .admin-brand-copy h2 { font-size: 18px; }
            .dashboard-main .dashboard-topbar .admin-brand-copy p { font-size: 11px; }
        }
    </style>
</head>

<body class="dashboard-body">
    <div class="dashboard-layout">

        <aside class="sidebar">

            <div class="sidebar-brand">
                <img src="../assets/images/meditrack_logo.png" alt="MediTrack Logo">
                <p>Admin Portal</p>
            </div>

            <nav class="sidebar-nav">

                <a href="dashboard.php" class="nav-link active">
                    <span>⌂</span>
                    Dashboard
                </a>

                <a href="staff.php" class="nav-link">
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

        <main class="dashboard-main">
            <header class="dashboard-topbar">
                <div class="admin-brand-heading">
                    <div class="admin-brand-icon" aria-hidden="true"><span>✚</span></div>
                    <div class="admin-brand-divider" aria-hidden="true"></div>
                    <div class="admin-brand-copy">
                        <h2>Admin Dashboard</h2>
                        <p>Your clinic operations at a glance.</p>
                    </div>
                    <div class="admin-brand-decoration" aria-hidden="true">
                        <span>♡</span><span class="admin-brand-pulse">⌁</span>
                    </div>
                </div>
                <div class="topbar-actions">
                    <div class="patient-profile">
                        <div class="profile-avatar"><?php echo strtoupper(substr($full_name, 0, 1)); ?></div>
                        <div>
                            <strong><?php echo $full_name; ?></strong>
                            <small>Administrator</small>
                        </div>
                    </div>
                    <a href="logout.php" class="topbar-logout">
                        <span aria-hidden="true">⇥</span>
                        Logout
                    </a>
                </div>
            </header>

            <section class="welcome-section">
                <div class="welcome-copy">
                    <div class="welcome-kicker">MediTrack • Admin overview</div>
                    <h1>Welcome back, <?php echo $full_name; ?>!</h1>
                    <p>Everything you need to oversee your clinic, support your team and keep appointments running smoothly — all in one place.</p>
                </div>
                <div class="welcome-date">
                    <span>Today</span>
                    <strong><?php echo date('l, d F Y'); ?></strong>
                </div>
            </section>

            <div class="dashboard-section-heading">
                <div>
                    <h3>Clinic at a glance</h3>
                    <p>A live snapshot of your clinic's registered users and appointments.</p>
                </div>
            </div>

            <section class="summary-grid">
                <div class="summary-card">
                    <div class="summary-icon appointment-icon">♙</div>
                    <div><p>Total Patients</p><h2><?php echo $total_patients; ?></h2><small>Registered patients</small></div>
                </div>
                <div class="summary-card">
                    <div class="summary-icon queue-icon">✚</div>
                    <div><p>Active Doctors</p><h2><?php echo $total_doctors; ?></h2><small>Active doctor accounts</small></div>
                </div>
                <div class="summary-card">
                    <div class="summary-icon history-icon">♙</div>
                    <div><p>Clinic Staff</p><h2><?php echo $total_staff; ?></h2><small>Active clinic staff</small></div>
                </div>
                <div class="summary-card">
                    <div class="summary-icon notification-icon">▤</div>
                    <div><p>Total Appointments</p><h2><?php echo $total_appointments; ?></h2><small>All appointment records</small></div>
                </div>
                <div class="summary-card">
                    <div class="summary-icon appointment-icon">◷</div>
                    <div><p>Pending Appointments</p><h2><?php echo $pending_appointments; ?></h2><small>Awaiting confirmation</small></div>
                </div>
                <div class="summary-card">
                    <div class="summary-icon queue-icon">✓</div>
                    <div><p>Confirmed Appointments</p><h2><?php echo $confirmed_appointments; ?></h2><small>Successfully confirmed</small></div>
                </div>
                <div class="summary-card">
                    <div class="summary-icon history-icon">✔</div>
                    <div><p>Completed Appointments</p><h2><?php echo $completed_appointments; ?></h2><small>Completed clinic visits</small></div>
                </div>
            </section>

            <section class="dashboard-insights">
                <div class="dashboard-panel">
                    <div class="panel-heading">
                        <div><h3>Appointment overview</h3><p>Current distribution by appointment status.</p></div>
                        <span class="panel-icon">▥</span>
                    </div>
                    <?php
                        $pending_percent = $total_appointments > 0 ? round(($pending_appointments / $total_appointments) * 100) : 0;
                        $confirmed_percent = $total_appointments > 0 ? round(($confirmed_appointments / $total_appointments) * 100) : 0;
                        $completed_percent = $total_appointments > 0 ? round(($completed_appointments / $total_appointments) * 100) : 0;
                    ?>
                    <div class="status-row">
                        <div class="status-meta"><span>Pending</span><strong><?php echo $pending_appointments; ?> <small>(<?php echo $pending_percent; ?>%)</small></strong></div>
                        <div class="progress-track"><div class="progress-fill progress-pending" style="width:<?php echo $pending_percent; ?>%"></div></div>
                    </div>
                    <div class="status-row">
                        <div class="status-meta"><span>Confirmed</span><strong><?php echo $confirmed_appointments; ?> <small>(<?php echo $confirmed_percent; ?>%)</small></strong></div>
                        <div class="progress-track"><div class="progress-fill progress-confirmed" style="width:<?php echo $confirmed_percent; ?>%"></div></div>
                    </div>
                    <div class="status-row">
                        <div class="status-meta"><span>Completed</span><strong><?php echo $completed_appointments; ?> <small>(<?php echo $completed_percent; ?>%)</small></strong></div>
                        <div class="progress-track"><div class="progress-fill progress-completed" style="width:<?php echo $completed_percent; ?>%"></div></div>
                    </div>
                </div>

                <div class="dashboard-panel">
                    <div class="panel-heading">
                        <div><h3>Quick access</h3><p>Jump straight to an admin workspace.</p></div>
                        <span class="panel-icon">↗</span>
                    </div>
                    <div class="quick-links">
                        <a href="staff.php" class="quick-link"><span>♙</span>Manage Clinic Staff</a>
                        <a href="doctors.php" class="quick-link"><span>✚</span>Manage Doctors</a>
                        <a href="schedules.php" class="quick-link"><span>▦</span>Doctor Schedules</a>
                        <a href="appointments.php" class="quick-link"><span>▤</span>Appointments</a>
                        <a href="reports.php" class="quick-link"><span>▥</span>Clinic Reports</a>
                    </div>
                </div>
            </section>


            <section class="analytics-grid">
                <div class="dashboard-panel">
                    <div class="panel-heading">
                        <div>
                            <h3>Appointment Trends</h3>
                            <p>Appointment requests created over the last six months.</p>
                        </div>
                        <span class="panel-icon">▥</span>
                    </div>
                    <div class="chart-bars" role="img" aria-label="Appointment requests over the last six months">
                        <?php foreach ($monthly_values as $index => $value): ?>
                            <div class="chart-column">
                                <span class="chart-value"><?php echo (int)$value; ?></span>
                                <div class="chart-bar-track">
                                    <div class="chart-bar" style="height:<?php echo max(3, round(($value / $monthly_max) * 100)); ?>%"></div>
                                </div>
                                <span class="chart-month"><?php echo htmlspecialchars($monthly_labels[$index], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="dashboard-panel">
                    <div class="panel-heading">
                        <div>
                            <h3>Patient Statistics</h3>
                            <p>Registered patients and appointment engagement.</p>
                        </div>
                        <span class="panel-icon">♙</span>
                    </div>
                    <div class="engagement-number">
                        <strong><?php echo $patient_engagement_percent; ?>%</strong>
                        <span>with at least one appointment</span>
                    </div>
                    <div class="engagement-track">
                        <div class="engagement-fill" style="width:<?php echo $patient_engagement_percent; ?>%"></div>
                    </div>
                    <div class="engagement-legend">
                        <span>With appointments <strong><?php echo $patients_with_appointments; ?></strong></span>
                        <span>Without appointments <strong><?php echo $patients_without_appointments; ?></strong></span>
                    </div>
                    <div class="engagement-legend">
                        <span>Total registered patients</span>
                        <strong><?php echo (int)$total_patients; ?></strong>
                    </div>
                </div>
            </section>

            <section class="dashboard-panel recent-panel">
                <div class="panel-heading">
                    <div>
                        <h3>Recent Appointments</h3>
                        <p>The six latest appointment requests submitted to the clinic.</p>
                    </div>
                    <a href="appointments.php" class="quick-link" style="min-height:auto;padding:9px 12px;">View all appointments ↗</a>
                </div>
                <div class="recent-table-wrap">
                    <table class="recent-table">
                        <thead>
                            <tr>
                                <th>Patient</th>
                                <th>Doctor</th>
                                <th>Appointment Date</th>
                                <th>Time</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($recent_result && $recent_result->num_rows > 0): ?>
                                <?php while ($recent = $recent_result->fetch_assoc()): ?>
                                    <?php
                                        $recent_status = strtolower((string)$recent['appointment_status']);
                                        $recent_status_class = in_array($recent_status, ['pending', 'confirmed', 'completed', 'cancelled'], true)
                                            ? $recent_status : '';
                                    ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($recent['patient_name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                        <td><?php echo htmlspecialchars($recent['doctor_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo date('d M Y', strtotime($recent['appointment_date'])); ?></td>
                                        <td><?php echo date('h:i A', strtotime($recent['appointment_time'])); ?></td>
                                        <td><span class="recent-status <?php echo $recent_status_class; ?>"><?php echo htmlspecialchars($recent['appointment_status'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="recent-empty">No appointment records available yet.</td></tr>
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
