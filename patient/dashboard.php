
<?php
session_start();

require_once '../config/database.php';

// Check login session
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// Allow Patient role only
if ($_SESSION['role'] !== 'Patient') {
    header("Location: ../login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$full_name = htmlspecialchars($_SESSION['full_name']);

// Get patient ID
$stmt = $conn->prepare(
    "SELECT patient_id FROM PATIENT WHERE user_id = ?"
);

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();
$patient = $result->fetch_assoc();
$stmt->close();

if (!$patient) {
    die("Patient profile not found.");
}

$patient_id = $patient['patient_id'];

// Function to get count
function getCount($conn, $sql, $patient_id) {

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return 0;
    }

    $stmt->bind_param("i", $patient_id);
    $stmt->execute();

    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $stmt->close();

    return (int) $row['total'];
}

// 1. Total Appointments
$total_appointments = getCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM APPOINTMENT
     WHERE patient_id = ?",
    $patient_id
);

// 2. Current Queue
$current_queue = getCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM QUEUE q
     INNER JOIN APPOINTMENT a
        ON q.appointment_id = a.appointment_id
     WHERE a.patient_id = ?
     AND q.queue_status IN ('Waiting', 'Serving')",
    $patient_id
);

// 3. Completed Visits
$completed_visits = getCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM VISIT_HISTORY vh
     INNER JOIN APPOINTMENT a
        ON vh.appointment_id = a.appointment_id
     WHERE a.patient_id = ?
     AND vh.visit_status = 'Completed'",
    $patient_id
);

// 4. Total Notifications
$total_notifications = getCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM NOTIFICATION
     WHERE user_id = ?",
    $user_id
);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>MediTrack - Patient Dashboard</title>

    <link rel="stylesheet" href="../assets/css/style.css?v=2">

    <style>
        /* Patient sidebar follows the compact Admin Portal layout. */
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

        /* Match the Admin Portal logo size and alignment. */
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

        /* Keep all Patient links compact so Logout and the footer fit neatly. */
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

        /* Keep the patient profile and quick logout together in the top-right. */
        .topbar-actions {
            display: flex;
            align-items: center;
            gap: 22px;
        }

        .topbar-logout {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 16px;
            border-radius: 9px;
            background: #1e3a70;
            color: #ffffff;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            white-space: nowrap;
            transition: background 0.2s ease, transform 0.2s ease;
        }

        .topbar-logout:hover {
            background: #294f91;
            color: #ffffff;
            transform: translateY(-1px);
        }

        @media (max-width: 650px) {
            .topbar-actions {
                gap: 12px;
            }

            .topbar-logout {
                padding: 9px 11px;
                font-size: 13px;
            }
        }

        /* Patient Portal branded heading — left side of topbar only */
        .dashboard-topbar .patient-brand-heading {
            display: flex;
            align-items: center;
            gap: 17px;
            min-width: 0;
        }
        .dashboard-topbar .patient-brand-icon {
            width: 58px;
            height: 58px;
            min-width: 58px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 17px;
            background: linear-gradient(145deg, #e4efff, #d5e5ff);
            color: #2870c6;
            font-size: 32px;
            font-weight: 800;
            box-shadow: inset 0 0 0 1px rgba(54,112,190,.08);
        }
        .dashboard-topbar .patient-brand-divider {
            width: 2px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 2px;
            background: #c8d8ef;
        }
        .dashboard-topbar .patient-brand-copy {
            min-width: 0;
        }
        .dashboard-topbar .patient-brand-copy h2 {
            margin: 0 0 5px;
            color: #183b70;
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.55px;
            line-height: 1.2;
        }
        .dashboard-topbar .patient-brand-copy p {
            margin: 0;
            color: #62748f;
            font-size: 12px;
            line-height: 1.45;
        }
        .dashboard-topbar .patient-brand-decoration {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-left: 8px;
            color: #8ab5f0;
            opacity: .9;
            font-size: 28px;
            line-height: 1;
        }
        .dashboard-topbar .patient-brand-pulse {
            font-size: 38px;
            font-weight: 400;
            transform: scaleX(1.25);
        }
        @media (max-width: 900px) {
            .dashboard-topbar .patient-brand-decoration { display: none; }
        }
        @media (max-width: 650px) {
            .dashboard-topbar .patient-brand-heading { gap: 10px; }
            .dashboard-topbar .patient-brand-icon {
                width: 46px;
                height: 46px;
                min-width: 46px;
                border-radius: 13px;
                font-size: 25px;
            }
            .dashboard-topbar .patient-brand-divider { height: 40px; }
            .dashboard-topbar .patient-brand-copy h2 { font-size: 18px; }
            .dashboard-topbar .patient-brand-copy p { font-size: 11px; }
        }

    </style>

    <style id="patient-profile-card-design">
        /* Profile card only. Sidebar and logo remain unchanged. */
        .dashboard-topbar .topbar-actions {
            display: flex;
            align-items: center;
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
            .dashboard-topbar .topbar-actions { gap: 10px; }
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

</head>

<body class="dashboard-body">

    <div class="dashboard-layout">

        <!-- Sidebar -->
        <aside class="sidebar">

            <div class="sidebar-brand">
    <img 
        src="../assets/images/meditrack_logo.png" 
        alt="MediTrack Logo"
        style="
            width: 125px;
            height: auto;
            display: block;
            margin-bottom: 12px;
        "
    >
    <p>Patient Portal</p>
</div>

            <nav class="sidebar-nav">

                <a href="dashboard.php" class="nav-link active">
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

                <a href="queue.php" class="nav-link">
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

            <!-- Topbar -->
            <header class="dashboard-topbar">

                <div class="patient-brand-heading">
                    <div class="patient-brand-icon" aria-hidden="true">
                        <span>♙</span>
                    </div>
                    <div class="patient-brand-divider" aria-hidden="true"></div>
                    <div class="patient-brand-copy">
                        <h2>Patient Dashboard</h2>
                        <p>Your healthcare journey, all in one place.</p>
                    </div>
                    <div class="patient-brand-decoration" aria-hidden="true">
                        <span>♡</span>
                        <span class="patient-brand-pulse">⌁</span>
                    </div>
                </div>

                <div class="topbar-actions">
                    <div class="patient-profile patient-profile-card">

                        <div class="profile-avatar">
                            <?php echo strtoupper(substr($_SESSION['full_name'], 0, 1)); ?>
                        </div>

                        <div class="patient-profile-info">
                            <strong><?php echo $full_name; ?></strong>
                            <small>Patient Account</small>
                        </div>

                    </div>

                    <a href="logout.php" class="topbar-logout" aria-label="Logout">
                        <span aria-hidden="true">⇥</span>
                        Logout
                    </a>
                </div>

            </header>

            <!-- Welcome Section -->
            <section class="welcome-section" id="overview">

                <div>
                    <h1>Welcome back, <?php echo $full_name; ?>!</h1>

                    <p>
                        Here's an overview of your clinic activities.
                    </p>
                </div>

            </section>

            <!-- Summary Cards -->
            <section class="summary-grid">

                <div class="summary-card">

                    <div class="summary-icon appointment-icon">▣</div>

                    <div>
                        <p>Total Appointments</p>
                        <h2><?php echo $total_appointments; ?></h2>
                        <small>Appointment records</small>
                    </div>

                </div>

                <div class="summary-card">

                    <div class="summary-icon queue-icon">☷</div>

                    <div>
                        <p>Current Queue</p>
                        <h2><?php echo $current_queue; ?></h2>
                        <small>Queue information</small>
                    </div>

                </div>

                <div class="summary-card">

                    <div class="summary-icon history-icon">◷</div>

                    <div>
                        <p>Completed Visits</p>
                        <h2><?php echo $completed_visits; ?></h2>
                        <small>Visit history records</small>
                    </div>

                </div>

                <div class="summary-card">

                    <div class="summary-icon notification-icon">♧</div>

                    <div>
                        <p>Notifications</p>
                        <h2><?php echo $total_notifications; ?></h2>
                        <small>System notifications</small>
                    </div>

                </div>

            </section>

            <!-- Main Dashboard Sections -->
            <section class="dashboard-content-grid">

                <div class="dashboard-panel" id="appointments">

                    <div class="panel-heading">
                        <div>
                            <h3>Appointment Booking</h3>
                            <p>Manage your clinic appointments.</p>
                        </div>

                        <span class="panel-icon">▣</span>
                    </div>

                    <p class="panel-description">
                        Book a new appointment and view your appointment details.
                    </p>

                    <a href="appointments.php" class="dashboard-action">
                        View Appointments
                    </a>

                </div>

                <div class="dashboard-panel" id="queue">

                    <div class="panel-heading">
                        <div>
                            <h3>Queue Status</h3>
                            <p>Check your current queue information.</p>
                        </div>

                        <span class="panel-icon">☷</span>
                    </div>

                    <p class="panel-description">
                        Monitor your queue status and check the current serving number.
                    </p>

                    <a href="queue.php" class="dashboard-action">
                        View Queue Status
                    </a>

                </div>

                <div class="dashboard-panel" id="history">

                    <div class="panel-heading">
                        <div>
                            <h3>Visit History</h3>
                            <p>Review your previous clinic visits.</p>
                        </div>

                        <span class="panel-icon">◷</span>
                    </div>

                    <p class="panel-description">
                        View your previous appointment and visit records.
                    </p>

                    <a href="visit_history.php" class="dashboard-action">
                        View Visit History
                    </a>

                </div>

                <div class="dashboard-panel" id="notifications">

                    <div class="panel-heading">
                        <div>
                            <h3>Notifications</h3>
                            <p>Stay updated with clinic information.</p>
                        </div>

                        <span class="panel-icon">♧</span>
                    </div>

                    <p class="panel-description">
                        Check updates and notifications from the clinic.
                    </p>

                    <a href="notifications.php" class="dashboard-action">
                        View Notifications
                    </a>

                </div>

            </section>

            <footer class="dashboard-footer">
                <p>© 2026 MediTrack. All rights reserved.</p>
            </footer>

        </main>

    </div>

</body>
</html>
