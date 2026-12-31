<?php
session_start();
require_once '../config/database.php';

// Check login session and role
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'Patient') {
    header("Location: ../login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$full_name = $_SESSION['full_name'] ?? 'Patient';

// Get patient ID
$patient_query = $conn->prepare("SELECT patient_id FROM PATIENT WHERE user_id = ?");
$patient_query->bind_param("i", $user_id);
$patient_query->execute();
$patient_result = $patient_query->get_result();
$patient = $patient_result->fetch_assoc();
$patient_query->close();

if (!$patient) {
    die("Patient record not found.");
}

$patient_id = (int) $patient['patient_id'];

// Get all appointment records for this patient
$appointment_query = $conn->prepare(
    "SELECT
        a.appointment_id,
        a.appointment_date,
        a.appointment_time,
        a.appointment_status,
        d.doctor_name,
        d.specialization
    FROM APPOINTMENT a
    INNER JOIN DOCTOR d ON a.doctor_id = d.doctor_id
    WHERE a.patient_id = ?
    ORDER BY a.appointment_date DESC, a.appointment_time DESC"
);
$appointment_query->bind_param("i", $patient_id);
$appointment_query->execute();
$appointment_result = $appointment_query->get_result();

$appointments = [];
$counts = [
    'total' => 0,
    'Pending' => 0,
    'Confirmed' => 0,
    'Completed' => 0,
    'Cancelled' => 0
];

while ($row = $appointment_result->fetch_assoc()) {
    $appointments[] = $row;
    $counts['total']++;

    $status_key = $row['appointment_status'];
    if (isset($counts[$status_key])) {
        $counts[$status_key]++;
    }
}
$appointment_query->close();

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function statusClass($status) {
    switch (strtolower((string) $status)) {
        case 'pending': return 'pending';
        case 'confirmed':
        case 'approved': return 'confirmed';
        case 'completed': return 'completed';
        case 'cancelled':
        case 'rejected': return 'cancelled';
        default: return 'pending';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MediTrack - My Appointments</title>
    <link rel="stylesheet" href="../assets/css/style.css?v=2">
    <style>
        /* Match the Patient Dashboard sidebar exactly. */
        .dashboard-layout > .sidebar {
            position: sticky;
            top: 0;
            height: 100vh;
            align-self: flex-start;
            overflow: visible;
            flex-shrink: 0;
            box-sizing: border-box;
            display: flex;
            flex-direction: column;
        }

        .dashboard-layout > .sidebar .sidebar-brand img {
            width: 108px !important;
            height: 108px !important;
            object-fit: contain;
            display: block;
            background: #ffffff;
            padding: 5px;
            box-sizing: border-box;
            border-radius: 5px;
            margin: 0 0 15px !important;
        }

        .dashboard-layout > .sidebar .sidebar-nav {
            flex: 0 0 auto;
            gap: 4px;
        }

        .dashboard-layout > .sidebar .sidebar-nav .nav-link {
            padding-top: 10px;
            padding-bottom: 10px;
            min-height: 44px;
            box-sizing: border-box;
        }

        .dashboard-layout > .sidebar .sidebar-footer {
            margin-top: auto;
        }

        /* Topbar profile and quick logout button */
        .patient-profile-wrap {
            display: flex;
            align-items: center;
            gap: 18px;
            flex-shrink: 0;
        }
        .topbar-logout {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 11px 16px;
            border-radius: 9px;
            background: #24477f;
            color: #fff !important;
            text-decoration: none;
            font-size: 13px;
            font-weight: 650;
            white-space: nowrap;
            transition: background .2s ease, transform .2s ease;
        }
        .topbar-logout:hover {
            background: #183663;
            transform: translateY(-1px);
        }
        @media (max-width: 650px) {
            .patient-profile-wrap { gap: 10px; }
            .topbar-logout { padding: 9px 11px; font-size: 12px; }
        }
        @media (max-width: 430px) {
            .patient-profile-wrap { flex-wrap: wrap; justify-content: flex-end; }
        }

        /* Patient Profile Card — matching the Patient Dashboard design */
        .dashboard-topbar .patient-profile-wrap {
            gap: 16px;
        }
        .dashboard-topbar .patient-profile-card {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            min-height: 58px;
            padding: 7px 15px 7px 9px;
            background: #ffffff;
            border: 1px solid #e5ebf4;
            border-radius: 14px;
            box-shadow: 0 4px 14px rgba(29,55,91,.06);
            transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease;
        }
        .dashboard-topbar .patient-profile-card:hover {
            border-color: #cbdaf0;
            box-shadow: 0 7px 18px rgba(29,55,91,.10);
            transform: translateY(-1px);
        }
        .dashboard-topbar .patient-profile-card .profile-avatar {
            width: 42px;
            height: 42px;
            min-width: 42px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: #e8f0ff;
            color: #2457a7;
            font-size: 17px;
            font-weight: 750;
        }
        .dashboard-topbar .patient-profile-card .patient-profile-info {
            display: flex;
            flex-direction: column;
            gap: 3px;
            min-width: 0;
        }
        .dashboard-topbar .patient-profile-card .patient-profile-info strong {
            color: #1c2f4d;
            font-size: 14px;
            font-weight: 700;
            line-height: 1.25;
            white-space: nowrap;
        }
        .dashboard-topbar .patient-profile-card .patient-profile-info small {
            color: #8491a3;
            font-size: 12px;
            line-height: 1.2;
        }
        @media (max-width: 650px) {
            .dashboard-topbar .patient-profile-wrap { gap: 10px; }
            .dashboard-topbar .patient-profile-card {
                min-height: 50px;
                padding: 5px 10px 5px 6px;
                gap: 8px;
            }
            .dashboard-topbar .patient-profile-card .profile-avatar {
                width: 36px;
                height: 36px;
                min-width: 36px;
            }
            .dashboard-topbar .patient-profile-card .patient-profile-info strong {
                max-width: 120px;
                overflow: hidden;
                text-overflow: ellipsis;
            }
        }
        @media (prefers-reduced-motion: reduce) {
            .dashboard-topbar .patient-profile-card { transition: none; }
        }
    </style>
    <style>
        .my-appointments-page { padding-bottom: 30px; }
        .page-intro { margin-bottom: 22px; }
        .page-intro h2 { margin-bottom: 5px; color: #203d70; }
        .page-intro p { margin: 0; color: #7b8798; }

        .appointments-hero {
            position: relative;
            overflow: hidden;
            padding: 32px 34px;
            margin-bottom: 24px;
            border-radius: 18px;
            color: #fff;
            background: linear-gradient(115deg, #1e3d78 0%, #315fa7 58%, #4779c4 100%);
            box-shadow: 0 12px 28px rgba(36, 71, 127, .16);
        }
        .appointments-hero::after {
            content: "";
            position: absolute;
            width: 230px;
            height: 230px;
            right: -55px;
            top: -105px;
            border: 34px solid rgba(255,255,255,.08);
            border-radius: 50%;
        }
        .appointments-hero h1 { position: relative; z-index: 1; margin: 0 0 9px; font-size: 28px; }
        .appointments-hero p { position: relative; z-index: 1; max-width: 650px; margin: 0; line-height: 1.65; color: rgba(255,255,255,.88); }
        .hero-kicker { display: inline-flex; align-items: center; gap: 8px; margin-bottom: 12px; font-size: 12px; font-weight: 700; letter-spacing: .11em; text-transform: uppercase; color: #dce9ff; }
        .hero-kicker span { width: 7px; height: 7px; border-radius: 50%; background: #9ee4c0; }

        .appointment-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 24px;
        }
        .appointment-stat {
            display: flex;
            align-items: center;
            gap: 14px;
            min-height: 105px;
            padding: 19px;
            background: #fff;
            border: 1px solid #edf1f7;
            border-radius: 15px;
            box-shadow: 0 5px 18px rgba(25, 48, 84, .045);
        }
        .stat-icon { display: grid; place-items: center; flex: 0 0 45px; width: 45px; height: 45px; border-radius: 13px; background: #edf3ff; color: #315b9d; font-size: 21px; }
        .stat-icon.pending { background: #fff5dc; color: #a66b00; }
        .stat-icon.confirmed { background: #e7f7ef; color: #168253; }
        .stat-icon.completed { background: #e8f2ff; color: #3268a8; }
        .stat-label { margin: 0 0 5px; color: #7b8798; font-size: 12px; font-weight: 600; }
        .stat-number { margin: 0; color: #203d70; font-size: 25px; line-height: 1; font-weight: 750; }

        .appointment-panel {
            padding: 27px;
            background: #fff;
            border: 1px solid #edf1f7;
            border-radius: 17px;
            box-shadow: 0 6px 22px rgba(25, 48, 84, .045);
        }
        .panel-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 15px; margin-bottom: 20px; }
        .panel-heading h2 { margin: 0 0 6px; color: #263f68; font-size: 20px; }
        .panel-heading p { margin: 0; color: #8490a1; font-size: 13px; }
        .record-count { flex-shrink: 0; padding: 7px 11px; border-radius: 999px; background: #eef4ff; color: #315b9d; font-size: 12px; font-weight: 700; }

        .appointment-table-wrap { overflow-x: auto; }
        .appointment-table { width: 100%; border-collapse: separate; border-spacing: 0; min-width: 720px; }
        .appointment-table th { padding: 14px 15px; background: #f5f8fd; color: #53657f; text-align: left; font-size: 11px; font-weight: 750; letter-spacing: .055em; text-transform: uppercase; white-space: nowrap; }
        .appointment-table th:first-child { border-radius: 10px 0 0 10px; }
        .appointment-table th:last-child { border-radius: 0 10px 10px 0; }
        .appointment-table td { padding: 17px 15px; border-bottom: 1px solid #edf1f6; color: #40516a; font-size: 13px; vertical-align: middle; }
        .appointment-table tbody tr:last-child td { border-bottom: 0; }
        .appointment-table tbody tr:hover { background: #fbfcff; }
        .doctor-name { display: block; color: #263f68; font-weight: 700; }
        .doctor-specialty { display: block; margin-top: 4px; color: #8994a4; font-size: 11px; }
        .appointment-date { color: #344a6b; font-weight: 650; white-space: nowrap; }
        .appointment-time { white-space: nowrap; }
        .status-badge { display: inline-flex; align-items: center; gap: 7px; padding: 7px 11px; border-radius: 999px; font-size: 11px; font-weight: 750; white-space: nowrap; }
        .status-badge::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
        .status-badge.pending { background: #fff5dc; color: #9a6900; }
        .status-badge.confirmed { background: #e6f6ed; color: #17794d; }
        .status-badge.completed { background: #e9f2ff; color: #3268a8; }
        .status-badge.cancelled { background: #ffeded; color: #b33b43; }
        .number-cell { color: #8b97a8 !important; font-weight: 700; }

        .empty-state { padding: 45px 20px 40px; text-align: center; border: 1px dashed #d9e3f1; border-radius: 14px; background: linear-gradient(180deg, #fbfdff, #f7faff); }
        .empty-icon { display: grid; place-items: center; width: 70px; height: 70px; margin: 0 auto 17px; border-radius: 22px; background: #eaf1ff; color: #315b9d; font-size: 30px; }
        .empty-state h3 { margin: 0 0 8px; color: #263f68; font-size: 19px; }
        .empty-state p { margin: 0 auto 20px; max-width: 390px; color: #8290a3; font-size: 13px; line-height: 1.65; }
        .book-now-btn { display: inline-flex; align-items: center; justify-content: center; gap: 9px; padding: 12px 19px; border-radius: 10px; background: #24477f; color: #fff !important; text-decoration: none; font-size: 13px; font-weight: 700; box-shadow: 0 5px 13px rgba(36,71,127,.18); transition: .2s ease; }
        .book-now-btn:hover { background: #183663; transform: translateY(-1px); }
        .back-link { display: inline-flex; align-items: center; gap: 8px; margin-top: 20px; color: #315b9d; text-decoration: none; font-size: 13px; font-weight: 700; }
        .back-link:hover { text-decoration: underline; }

        @media (max-width: 1050px) { .appointment-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 650px) {
            .appointments-hero { padding: 25px 22px; }
            .appointments-hero h1 { font-size: 23px; }
            .appointment-stats { grid-template-columns: 1fr 1fr; gap: 10px; }
            .appointment-stat { min-height: 88px; padding: 13px; gap: 10px; }
            .stat-icon { flex-basis: 38px; width: 38px; height: 38px; font-size: 18px; }
            .stat-number { font-size: 22px; }
            .appointment-panel { padding: 18px 14px; }
            .panel-heading { flex-direction: column; }
        }
        @media (max-width: 390px) { .appointment-stats { grid-template-columns: 1fr; } }

        /* Patient Portal branded heading — top-left only */
        .my-appointments-page > .dashboard-topbar .patient-brand-heading {
            display: flex;
            align-items: center;
            gap: 17px;
            min-width: 0;
        }
        .my-appointments-page > .dashboard-topbar .patient-brand-icon {
            width: 58px;
            height: 58px;
            min-width: 58px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 17px;
            background: linear-gradient(145deg, #e4efff, #d5e5ff);
            color: #2870c6;
            font-size: 30px;
            font-weight: 800;
            box-shadow: inset 0 0 0 1px rgba(54,112,190,.08);
        }
        .my-appointments-page > .dashboard-topbar .patient-brand-divider {
            width: 2px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 2px;
            background: #c8d8ef;
        }
        .my-appointments-page > .dashboard-topbar .patient-brand-copy {
            min-width: 0;
        }
        .my-appointments-page > .dashboard-topbar .patient-brand-copy h2 {
            margin: 0 0 5px;
            color: #183b70;
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.55px;
            line-height: 1.2;
        }
        .my-appointments-page > .dashboard-topbar .patient-brand-copy p {
            margin: 0;
            color: #62748f;
            font-size: 12px;
            line-height: 1.45;
        }
        .my-appointments-page > .dashboard-topbar .patient-brand-decoration {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-left: 8px;
            color: #8ab5f0;
            opacity: .9;
            font-size: 28px;
            line-height: 1;
        }
        .my-appointments-page > .dashboard-topbar .patient-brand-pulse {
            font-size: 38px;
            font-weight: 400;
            transform: scaleX(1.25);
        }
        @media (max-width: 900px) {
            .my-appointments-page > .dashboard-topbar .patient-brand-decoration { display: none; }
        }
        @media (max-width: 650px) {
            .my-appointments-page > .dashboard-topbar .patient-brand-heading { gap: 10px; }
            .my-appointments-page > .dashboard-topbar .patient-brand-icon {
                width: 46px;
                height: 46px;
                min-width: 46px;
                border-radius: 13px;
                font-size: 25px;
            }
            .my-appointments-page > .dashboard-topbar .patient-brand-divider { height: 40px; }
            .my-appointments-page > .dashboard-topbar .patient-brand-copy h2 { font-size: 18px; }
            .my-appointments-page > .dashboard-topbar .patient-brand-copy p { font-size: 11px; }
        }

    </style>
</head>
<body class="dashboard-body">
<div class="dashboard-layout">
    <aside class="sidebar">
        <div class="sidebar-brand">
            <img
                src="../assets/images/meditrack_logo.png"
                alt="MediTrack Logo"
            >
            <p>Patient Portal</p>
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-link"><span>⌂</span>Dashboard</a>
            <a href="appointments.php" class="nav-link"><span>▣</span>Book Appointment</a>
            <a href="my_appointments.php" class="nav-link active"><span>▤</span>My Appointments</a>
            <a href="queue.php" class="nav-link"><span>☷</span>Queue Status</a>
            <a href="visit_history.php" class="nav-link"><span>◷</span>Visit History</a>
            <a href="notifications.php" class="nav-link"><span>♧</span>Notifications</a>
            <a href="ai_assistant.php" class="nav-link"><span>✦</span>AI Assistant</a>
            <a href="logout.php" class="nav-link"><span>⇥</span>Logout</a>
        </nav>
        <div class="sidebar-footer"><p>Clinic Appointment and Queue Tracking System</p></div>
    </aside>

    <main class="dashboard-main my-appointments-page">
        <header class="dashboard-topbar">
            <div class="patient-brand-heading">
                <div class="patient-brand-icon" aria-hidden="true">
                    <span>▤</span>
                </div>
                <div class="patient-brand-divider" aria-hidden="true"></div>
                <div class="patient-brand-copy">
                    <h2>My Appointments</h2>
                    <p>Keep track of your bookings and appointment updates.</p>
                </div>
                <div class="patient-brand-decoration" aria-hidden="true">
                    <span>♡</span>
                    <span class="patient-brand-pulse">⌁</span>
                </div>
            </div>
            <div class="patient-profile-wrap">
                <div class="patient-profile patient-profile-card">
                    <div class="profile-avatar"><?php echo e(strtoupper(substr($full_name, 0, 1))); ?></div>
                    <div class="patient-profile-info">
                        <strong><?php echo e($full_name); ?></strong>
                        <small>Patient Account</small>
                    </div>
                </div>
                <a href="logout.php" class="topbar-logout">
                    <span aria-hidden="true">⇥</span> Logout
                </a>
            </div>
        </header>

        <section class="appointments-hero">
            <div class="hero-kicker"><span></span> Patient appointment portal</div>
            <h1>Your Appointments, All in One Place</h1>
            <p>Keep track of your clinic bookings, check appointment details and stay informed about each booking status.</p>
        </section>

        <section class="appointment-stats">
            <div class="appointment-stat">
                <div class="stat-icon">▤</div>
                <div><p class="stat-label">Total Appointments</p><p class="stat-number"><?php echo $counts['total']; ?></p></div>
            </div>
            <div class="appointment-stat">
                <div class="stat-icon pending">◷</div>
                <div><p class="stat-label">Pending</p><p class="stat-number"><?php echo $counts['Pending']; ?></p></div>
            </div>
            <div class="appointment-stat">
                <div class="stat-icon confirmed">✓</div>
                <div><p class="stat-label">Confirmed</p><p class="stat-number"><?php echo $counts['Confirmed']; ?></p></div>
            </div>
            <div class="appointment-stat">
                <div class="stat-icon completed">✚</div>
                <div><p class="stat-label">Completed</p><p class="stat-number"><?php echo $counts['Completed']; ?></p></div>
            </div>
        </section>

        <section class="appointment-panel">
            <div class="panel-heading">
                <div>
                    <h2>Appointment Records</h2>
                    <p>Review your appointment date, doctor, time and booking status.</p>
                </div>
                <span class="record-count"><?php echo $counts['total']; ?> record<?php echo $counts['total'] === 1 ? '' : 's'; ?></span>
            </div>

            <?php if (count($appointments) > 0): ?>
                <div class="appointment-table-wrap">
                    <table class="appointment-table">
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Doctor</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $index => $row): ?>
                                <?php $status = $row['appointment_status']; ?>
                                <tr>
                                    <td class="number-cell"><?php echo $index + 1; ?></td>
                                    <td>
                                        <span class="doctor-name"><?php echo e($row['doctor_name']); ?></span>
                                        <span class="doctor-specialty"><?php echo e($row['specialization']); ?></span>
                                    </td>
                                    <td class="appointment-date"><?php echo e(date('d M Y', strtotime($row['appointment_date']))); ?></td>
                                    <td class="appointment-time"><?php echo e(date('h:i A', strtotime($row['appointment_time']))); ?></td>
                                    <td><span class="status-badge <?php echo e(statusClass($status)); ?>"><?php echo e($status); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-icon">▤</div>
                    <h3>No Appointments Yet</h3>
                    <p>You have not booked a clinic appointment yet. When you make a booking, your appointment details and status will appear here.</p>
                    <a href="appointments.php" class="book-now-btn"><span>＋</span> Book an Appointment</a>
                </div>
            <?php endif; ?>
        </section>

        <a href="dashboard.php" class="back-link">← Back to Dashboard</a>
        <footer class="dashboard-footer"><p>© 2026 MediTrack. All rights reserved.</p></footer>
    </main>
</div>
</body>
</html>
