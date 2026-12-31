
<?php
session_start();
require_once '../config/database.php';

// Check login session
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// Allow Patient role only
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'Patient') {
    header("Location: ../login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$full_name = htmlspecialchars($_SESSION['full_name'] ?? 'Patient');

// Get patient ID
$patient_sql = "SELECT patient_id FROM PATIENT WHERE user_id = ?";
$patient_stmt = $conn->prepare($patient_sql);
$patient_stmt->bind_param("i", $user_id);
$patient_stmt->execute();

$patient_result = $patient_stmt->get_result();
$patient = $patient_result->fetch_assoc();
$patient_stmt->close();

$queue_records = [];

if ($patient) {
    $patient_id = $patient['patient_id'];

    $queue_sql = "
        SELECT
            q.queue_id,
            q.queue_date,
            q.queue_number,
            q.check_in_time,
            q.queue_status,
            q.called_time,
            q.completed_time,
            a.appointment_date,
            a.appointment_time,
            d.doctor_name
        FROM QUEUE q
        INNER JOIN APPOINTMENT a
            ON q.appointment_id = a.appointment_id
        INNER JOIN DOCTOR d
            ON a.doctor_id = d.doctor_id
        WHERE a.patient_id = ?
        ORDER BY q.queue_date DESC, q.queue_number ASC
    ";

    $queue_stmt = $conn->prepare($queue_sql);
    $queue_stmt->bind_param("i", $patient_id);
    $queue_stmt->execute();

    $queue_result = $queue_stmt->get_result();

    while ($row = $queue_result->fetch_assoc()) {
        $queue_records[] = $row;
    }

    $queue_stmt->close();
}

// Calculate queue summary
$total_queue = count($queue_records);
$waiting_count = 0;
$serving_count = 0;
$completed_count = 0;

foreach ($queue_records as $record) {
    if ($record['queue_status'] === 'Waiting') {
        $waiting_count++;
    } elseif ($record['queue_status'] === 'Serving') {
        $serving_count++;
    } elseif ($record['queue_status'] === 'Completed') {
        $completed_count++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>MediTrack - Queue Status</title>

    <link rel="stylesheet" href="../assets/css/style.css?v=2">

    <style>
        /* Match the Patient Dashboard sidebar layout exactly. */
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

        .queue-hero {
            background: linear-gradient(120deg, #203f7b, #3c6dbb);
            color: white;
            padding: 35px;
            border-radius: 16px;
            margin-bottom: 25px;
            box-shadow: 0 8px 20px rgba(36, 63, 120, 0.12);
        }

        .queue-hero h1 {
            font-size: 29px;
            margin-bottom: 10px;
        }

        .queue-hero p {
            color: #e6edff;
            margin: 0;
            line-height: 1.6;
        }

        .queue-summary {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .queue-summary-card {
            background: white;
            padding: 22px;
            border-radius: 14px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .queue-summary-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 23px;
            flex-shrink: 0;
        }

        .icon-total {
            background: #e8efff;
            color: #244783;
        }

        .icon-waiting {
            background: #fff4d9;
            color: #a36b00;
        }

        .icon-serving {
            background: #e2efff;
            color: #2563a8;
        }

        .icon-completed {
            background: #dcf8eb;
            color: #168052;
        }

        .queue-summary-card p {
            color: #7b8495;
            font-size: 13px;
            margin: 0 0 5px;
        }

        .queue-summary-card h2 {
            color: #243f78;
            font-size: 25px;
            margin: 0;
        }

        .queue-panel {
            background: white;
            padding: 28px;
            border-radius: 16px;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.04);
        }

        .queue-panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 8px;
        }

        .queue-panel-heading h2 {
            color: #243f78;
            font-size: 21px;
            margin: 0 0 6px;
        }

        .queue-panel-heading p {
            color: #7b8495;
            font-size: 14px;
            margin: 0;
        }

        .record-count {
            background: #edf3ff;
            color: #244783;
            padding: 8px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
        }

        .queue-table-wrapper {
            width: 100%;
            overflow-x: auto;
            margin-top: 22px;
        }

        .queue-table {
            width: 100%;
            min-width: 1050px;
            border-collapse: collapse;
        }

        .queue-table th {
            background: #f3f6fc;
            color: #304b7c;
            font-size: 13px;
            font-weight: 700;
            padding: 16px 14px;
            text-align: left;
            white-space: nowrap;
        }

        .queue-table th:first-child {
            border-radius: 8px 0 0 8px;
        }

        .queue-table th:last-child {
            border-radius: 0 8px 8px 0;
        }

        .queue-table td {
            padding: 17px 14px;
            border-bottom: 1px solid #edf0f5;
            color: #46536a;
            font-size: 14px;
            white-space: nowrap;
        }

        .queue-table tbody tr:hover {
            background: #f8faff;
        }

        .queue-number {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 42px;
            height: 42px;
            padding: 0 10px;
            background: #eaf0ff;
            color: #244783;
            border-radius: 10px;
            font-size: 19px;
            font-weight: 800;
        }

        .doctor-name {
            color: #243f78;
            font-weight: 600;
        }

        .queue-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 13px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }

        .status-waiting {
            background: #fff3cd;
            color: #946200;
        }

        .status-serving {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .status-completed {
            background: #d1fae5;
            color: #047857;
        }

        .empty-queue {
            text-align: center;
            padding: 55px 20px;
        }

        .empty-queue-icon {
            width: 75px;
            height: 75px;
            margin: 0 auto 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #edf3ff;
            color: #244783;
            border-radius: 50%;
            font-size: 32px;
        }

        .empty-queue h3 {
            color: #243f78;
            margin-bottom: 10px;
        }

        .empty-queue p {
            color: #7b8495;
            line-height: 1.6;
            max-width: 450px;
            margin: 0 auto;
        }

        .queue-back-link {
            display: inline-block;
            margin-top: 22px;
            color: #244783;
            font-weight: 600;
            text-decoration: none;
        }

        .queue-back-link:hover {
            text-decoration: underline;
        }

        @media (max-width: 1100px) {
            .queue-summary {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {
            .queue-summary {
                grid-template-columns: 1fr;
            }

            .queue-hero {
                padding: 25px;
            }

            .queue-hero h1 {
                font-size: 23px;
            }

            .queue-panel {
                padding: 18px;
            }

            .queue-panel-heading {
                align-items: flex-start;
                flex-direction: column;
            }
        }

        /* Topbar patient profile and quick logout action */
        .topbar-profile-actions {
            display: flex;
            align-items: center;
            gap: 14px;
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
            color: #ffffff;
            text-decoration: none;
            font-size: 13px;
            font-weight: 650;
            white-space: nowrap;
            transition: background .2s ease, transform .2s ease;
        }

        .topbar-logout:hover {
            background: #183663;
            color: #ffffff;
            transform: translateY(-1px);
        }

        @media (max-width: 600px) {
            .topbar-profile-actions {
                gap: 9px;
            }
            .topbar-logout {
                padding: 9px 11px;
                font-size: 12px;
            }
        }


        /* Patient Profile Card — same design as the Patient Dashboard */
        .dashboard-topbar .topbar-profile-actions {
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
        @media (max-width: 600px) {
            .dashboard-topbar .topbar-profile-actions { gap: 9px; }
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
        /* Patient Portal branded heading — top-left only */
        .dashboard-topbar .patient-brand-heading{display:flex;align-items:center;gap:17px;min-width:0}
        .dashboard-topbar .patient-brand-icon{width:58px;height:58px;min-width:58px;display:flex;align-items:center;justify-content:center;border-radius:17px;background:linear-gradient(145deg,#e4efff,#d5e5ff);color:#2870c6;font-size:30px;font-weight:800;box-shadow:inset 0 0 0 1px rgba(54,112,190,.08)}
        .dashboard-topbar .patient-brand-divider{width:2px;height:48px;flex-shrink:0;border-radius:2px;background:#c8d8ef}
        .dashboard-topbar .patient-brand-copy{min-width:0}
        .dashboard-topbar .patient-brand-copy h2{margin:0 0 5px;color:#183b70;font-size:23px;font-weight:800;letter-spacing:-.55px;line-height:1.2}
        .dashboard-topbar .patient-brand-copy p{margin:0;color:#62748f;font-size:12px;line-height:1.45}
        .dashboard-topbar .patient-brand-decoration{display:flex;align-items:center;gap:5px;margin-left:8px;color:#8ab5f0;opacity:.9;font-size:28px;line-height:1}
        .dashboard-topbar .patient-brand-pulse{font-size:38px;font-weight:400;transform:scaleX(1.25)}
        @media(max-width:900px){.dashboard-topbar .patient-brand-decoration{display:none}}
        @media(max-width:650px){
            .dashboard-topbar .patient-brand-heading{gap:10px}
            .dashboard-topbar .patient-brand-icon{width:46px;height:46px;min-width:46px;border-radius:13px;font-size:25px}
            .dashboard-topbar .patient-brand-divider{height:40px}
            .dashboard-topbar .patient-brand-copy h2{font-size:18px}
            .dashboard-topbar .patient-brand-copy p{font-size:11px}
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
            >
            <p>Patient Portal</p>
        </div>

        <nav class="sidebar-nav">

            <a href="dashboard.php" class="nav-link">
                <span>⌂</span>
                Dashboard
            </a>

            <a href="appointments.php" class="nav-link">
                <span>▣</span>
                Book Appointment
            </a>

            <a href="my_appointments.php" class="nav-link">
                <span>▤</span>
                My Appointments
            </a>

            <a href="queue.php" class="nav-link active">
                <span>☷</span>
                Queue Status
            </a>

            <a href="visit_history.php" class="nav-link">
                <span>◷</span>
                Visit History
            </a>

            <a href="notifications.php" class="nav-link">
                <span>♧</span>
                Notifications
            </a>

            <a href="ai_assistant.php" class="nav-link">
                <span>✦</span>
                AI Assistant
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
    <main class="dashboard-main">

        <header class="dashboard-topbar">

            <div class="patient-brand-heading">
                <div class="patient-brand-icon" aria-hidden="true"><span>☷</span></div>
                <div class="patient-brand-divider" aria-hidden="true"></div>
                <div class="patient-brand-copy">
                    <h2>Queue Status</h2>
                    <p>Stay informed about your queue and appointment progress.</p>
                </div>
                <div class="patient-brand-decoration" aria-hidden="true">
                    <span>♡</span><span class="patient-brand-pulse">⌁</span>
                </div>
            </div>

            <div class="topbar-profile-actions">
                <div class="patient-profile patient-profile-card">
                    <div class="profile-avatar">
                        <?php echo strtoupper(substr($full_name, 0, 1)); ?>
                    </div>

                    <div class="patient-profile-info">
                        <strong><?php echo $full_name; ?></strong>
                        <small>Patient Account</small>
                    </div>
                </div>

                <a href="logout.php" class="topbar-logout">
                    <span aria-hidden="true">⇥</span>
                    Logout
                </a>
            </div>

        </header>

        <!-- Hero Section -->
        <section class="queue-hero">

            <h1>My Queue Information</h1>

            <p>
                Keep track of your clinic queue number and monitor
                your appointment progress with MediTrack.
            </p>

        </section>

        <!-- Queue Summary -->
        <section class="queue-summary">

            <div class="queue-summary-card">
                <div class="queue-summary-icon icon-total">▤</div>
                <div>
                    <p>Total Queue Records</p>
                    <h2><?php echo $total_queue; ?></h2>
                </div>
            </div>

            <div class="queue-summary-card">
                <div class="queue-summary-icon icon-waiting">◷</div>
                <div>
                    <p>Waiting</p>
                    <h2><?php echo $waiting_count; ?></h2>
                </div>
            </div>

            <div class="queue-summary-card">
                <div class="queue-summary-icon icon-serving">☷</div>
                <div>
                    <p>Now Serving</p>
                    <h2><?php echo $serving_count; ?></h2>
                </div>
            </div>

            <div class="queue-summary-card">
                <div class="queue-summary-icon icon-completed">✓</div>
                <div>
                    <p>Completed</p>
                    <h2><?php echo $completed_count; ?></h2>
                </div>
            </div>

        </section>

        <!-- Queue Records -->
        <section class="queue-panel">

            <div class="queue-panel-heading">
                <div>
                    <h2>My Queue Records</h2>
                    <p>
                        View your queue number, appointment details and progress.
                    </p>
                </div>

                <span class="record-count">
                    <?php echo $total_queue; ?> Records
                </span>
            </div>

            <?php if ($total_queue > 0): ?>

                <div class="queue-table-wrapper">

                    <table class="queue-table">

                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Queue Date</th>
                                <th>Queue Number</th>
                                <th>Doctor</th>
                                <th>Appointment Time</th>
                                <th>Check-in Time</th>
                                <th>Called Time</th>
                                <th>Completed Time</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($queue_records as $index => $record): ?>

                                <?php
                                    $status = $record['queue_status'];
                                    $status_class = strtolower($status);
                                ?>

                                <tr>

                                    <td><?php echo $index + 1; ?></td>

                                    <td>
                                        <?php
                                        echo date(
                                            "d M Y",
                                            strtotime($record['queue_date'])
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <span class="queue-number">
                                            <?php echo htmlspecialchars(
                                                $record['queue_number']
                                            ); ?>
                                        </span>
                                    </td>

                                    <td class="doctor-name">
                                        <?php echo htmlspecialchars(
                                            $record['doctor_name']
                                        ); ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo date(
                                            "h:i A",
                                            strtotime($record['appointment_time'])
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo !empty($record['check_in_time'])
                                            ? date("h:i A", strtotime($record['check_in_time']))
                                            : "-";
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo !empty($record['called_time'])
                                            ? date("h:i A", strtotime($record['called_time']))
                                            : "-";
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo !empty($record['completed_time'])
                                            ? date("h:i A", strtotime($record['completed_time']))
                                            : "-";
                                        ?>
                                    </td>

                                    <td>
                                        <span class="queue-status status-<?php echo htmlspecialchars($status_class); ?>">
                                            <?php echo htmlspecialchars($status); ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty-queue">

                    <div class="empty-queue-icon">☷</div>

                    <h3>No Queue Record Available</h3>

                    <p>
                        You do not have a queue number yet.
                        Please wait until the clinic staff checks you in
                        after your appointment is confirmed.
                    </p>

                </div>

            <?php endif; ?>

        </section>

        <a href="dashboard.php" class="queue-back-link">
            ← Back to Dashboard
        </a>

        <footer class="dashboard-footer">
            <p>© 2026 MediTrack. All rights reserved.</p>
        </footer>

    </main>

</div>

</body>
</html>
