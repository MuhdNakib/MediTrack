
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

$visit_records = [];

if ($patient) {

    $patient_id = $patient['patient_id'];

    // Retrieve completed visit history
    $history_sql = "
        SELECT
            vh.visit_id,
            vh.visit_date,
            vh.visit_status,
            a.appointment_date,
            a.appointment_time,
            d.doctor_name,
            d.specialization
        FROM VISIT_HISTORY vh
        INNER JOIN APPOINTMENT a
            ON vh.appointment_id = a.appointment_id
        INNER JOIN DOCTOR d
            ON a.doctor_id = d.doctor_id
        WHERE a.patient_id = ?
        ORDER BY vh.visit_date DESC
    ";

    $history_stmt = $conn->prepare($history_sql);
    $history_stmt->bind_param("i", $patient_id);
    $history_stmt->execute();

    $history_result = $history_stmt->get_result();

    while ($row = $history_result->fetch_assoc()) {
        $visit_records[] = $row;
    }

    $history_stmt->close();
}

// Summary
$total_visits = count($visit_records);
$completed_visits = 0;

foreach ($visit_records as $record) {
    if ($record['visit_status'] === 'Completed') {
        $completed_visits++;
    }
}

$latest_visit = $total_visits > 0
    ? date("d M Y", strtotime($visit_records[0]['visit_date']))
    : "No visits yet";
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>MediTrack - Visit History</title>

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

        /* Patient topbar profile and quick logout button */
        .patient-topbar-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 14px;
            flex-shrink: 0;
        }

        .patient-topbar-logout {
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

        .patient-topbar-logout:hover {
            background: #193563;
            transform: translateY(-1px);
        }

        @media (max-width: 600px) {
            .patient-topbar-actions {
                gap: 9px;
            }
            .patient-topbar-logout {
                padding: 9px 11px;
                font-size: 12px;
            }
        }


        /* Patient Profile Card - consistent with other Patient Portal pages */
        .patient-profile-card {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 8px 14px 8px 9px;
            background: #ffffff;
            border: 1px solid #e5ebf4;
            border-radius: 14px;
            box-shadow: 0 4px 14px rgba(29, 55, 91, 0.06);
            min-height: 56px;
            box-sizing: border-box;
        }

        .patient-profile-card .profile-avatar {
            width: 42px;
            height: 42px;
            min-width: 42px;
            border-radius: 50%;
            background: #e8f0ff;
            color: #244783;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            font-weight: 800;
        }

        .patient-profile-info {
            display: flex;
            flex-direction: column;
            gap: 3px;
            min-width: 0;
        }

        .patient-profile-info strong {
            color: #243f78;
            font-size: 13px;
            line-height: 1.25;
        }

        .patient-profile-info small {
            color: #8792a5;
            font-size: 11px;
            line-height: 1.2;
        }

        @media (max-width: 600px) {
            .patient-profile-card {
                gap: 8px;
                padding: 6px 9px 6px 7px;
                min-height: 48px;
            }

            .patient-profile-card .profile-avatar {
                width: 36px;
                height: 36px;
                min-width: 36px;
                font-size: 14px;
            }

            .patient-profile-info strong {
                font-size: 12px;
                max-width: 120px;
                overflow-wrap: anywhere;
            }
        }

        /* Hero Section */
        .history-hero {
            background: linear-gradient(120deg, #203f7b, #3c6dbb);
            color: white;
            padding: 35px;
            border-radius: 16px;
            margin-bottom: 25px;
            box-shadow: 0 8px 20px rgba(36, 63, 120, 0.12);
        }

        .history-hero h1 {
            font-size: 29px;
            margin: 0 0 10px;
        }

        .history-hero p {
            color: #e6edff;
            margin: 0;
            line-height: 1.6;
        }

        .hero-label {
            display: inline-block;
            background: rgba(255,255,255,0.15);
            color: white;
            padding: 7px 13px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 15px;
        }

        /* Summary Cards */
        .history-summary {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .history-summary-card {
            background: white;
            padding: 23px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            gap: 16px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.04);
        }

        .summary-icon {
            width: 52px;
            height: 52px;
            border-radius: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            flex-shrink: 0;
        }

        .icon-total {
            background: #eaf0ff;
            color: #244783;
        }

        .icon-completed {
            background: #dcf8eb;
            color: #168052;
        }

        .icon-latest {
            background: #fff2dc;
            color: #b7791f;
        }

        .history-summary-card p {
            color: #7b8495;
            font-size: 13px;
            margin: 0 0 6px;
        }

        .history-summary-card h2 {
            color: #243f78;
            font-size: 23px;
            margin: 0;
        }

        .latest-date {
            font-size: 17px !important;
        }

        /* Main Panel */
        .history-panel {
            background: white;
            padding: 28px;
            border-radius: 16px;
            box-shadow: 0 4px 18px rgba(0,0,0,0.04);
        }

        .history-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 8px;
        }

        .history-heading h2 {
            color: #243f78;
            font-size: 21px;
            margin: 0 0 6px;
        }

        .history-heading p {
            color: #7b8495;
            font-size: 14px;
            margin: 0;
        }

        .history-count {
            background: #edf3ff;
            color: #244783;
            padding: 8px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
        }

        /* Visit Cards */
        .history-records {
            display: grid;
            gap: 15px;
            margin-top: 25px;
        }

        .history-record {
            border: 1px solid #e9edf5;
            border-radius: 13px;
            padding: 20px;
            display: grid;
            grid-template-columns: 55px 1fr auto;
            align-items: center;
            gap: 17px;
            transition: 0.2s ease;
        }

        .history-record:hover {
            border-color: #b8cbed;
            box-shadow: 0 5px 16px rgba(36,63,120,0.07);
            transform: translateY(-2px);
        }

        .doctor-icon {
            width: 52px;
            height: 52px;
            background: #edf3ff;
            color: #244783;
            border-radius: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 25px;
        }

        .doctor-info h3 {
            color: #243f78;
            font-size: 16px;
            margin: 0 0 5px;
        }

        .doctor-info p {
            color: #7b8495;
            font-size: 13px;
            margin: 0;
        }

        .visit-details {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
            margin-top: 13px;
        }

        .visit-detail {
            display: flex;
            align-items: center;
            gap: 7px;
            color: #657187;
            font-size: 13px;
        }

        .visit-status {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            background: #d1fae5;
            color: #047857;
            padding: 8px 13px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .visit-reference {
            color: #9aa3b2;
            font-size: 11px;
            margin-top: 7px;
        }

        /* Empty State */
        .empty-history {
            text-align: center;
            padding: 55px 20px;
        }

        .empty-icon {
            width: 78px;
            height: 78px;
            background: #edf3ff;
            color: #244783;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 34px;
            margin: 0 auto 18px;
        }

        .empty-history h3 {
            color: #243f78;
            margin-bottom: 10px;
        }

        .empty-history p {
            color: #7b8495;
            line-height: 1.6;
            max-width: 450px;
            margin: 0 auto 20px;
        }

        .history-book-button {
            display: inline-block;
            background: #244783;
            color: white;
            text-decoration: none;
            padding: 11px 20px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            transition: 0.2s;
        }

        .history-book-button:hover {
            background: #193563;
        }

        .history-back-link {
            display: inline-block;
            margin-top: 22px;
            color: #244783;
            font-weight: 600;
            text-decoration: none;
        }

        .history-back-link:hover {
            text-decoration: underline;
        }

        /* Responsive */
        @media (max-width: 950px) {
            .history-summary {
                grid-template-columns: 1fr 1fr;
            }

            .history-record {
                grid-template-columns: 50px 1fr;
            }

            .visit-status {
                grid-column: 2;
                justify-self: start;
            }
        }

        @media (max-width: 600px) {
            .history-summary {
                grid-template-columns: 1fr;
            }

            .history-hero {
                padding: 25px;
            }

            .history-hero h1 {
                font-size: 23px;
            }

            .history-panel {
                padding: 18px;
            }

            .history-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .history-record {
                padding: 16px;
                gap: 12px;
            }

            .visit-details {
                flex-direction: column;
                gap: 8px;
            }
        }

        /* Patient Portal branded heading — top-left only */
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
            font-size: 30px;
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
            .dashboard-topbar .patient-brand-decoration {
                display: none;
            }
        }
        @media (max-width: 650px) {
            .dashboard-topbar .patient-brand-heading {
                gap: 10px;
            }
            .dashboard-topbar .patient-brand-icon {
                width: 46px;
                height: 46px;
                min-width: 46px;
                border-radius: 13px;
                font-size: 25px;
            }
            .dashboard-topbar .patient-brand-divider {
                height: 40px;
            }
            .dashboard-topbar .patient-brand-copy h2 {
                font-size: 18px;
            }
            .dashboard-topbar .patient-brand-copy p {
                font-size: 11px;
            }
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

            <a href="queue.php" class="nav-link">
                <span>☷</span>
                Queue Status
            </a>

            <a href="visit_history.php" class="nav-link active">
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
                <div class="patient-brand-icon" aria-hidden="true"><span>◷</span></div>
                <div class="patient-brand-divider" aria-hidden="true"></div>
                <div class="patient-brand-copy">
                    <h2>Visit History</h2>
                    <p>Review your previous clinic visits and medical journey.</p>
                </div>
                <div class="patient-brand-decoration" aria-hidden="true">
                    <span>♡</span><span class="patient-brand-pulse">⌁</span>
                </div>
            </div>

            <div class="patient-topbar-actions">

                <div class="patient-profile patient-profile-card">
                    <div class="profile-avatar">
                        <?php echo strtoupper(substr($full_name, 0, 1)); ?>
                    </div>

                    <div class="patient-profile-info">
                        <strong><?php echo $full_name; ?></strong>
                        <small>Patient Account</small>
                    </div>
                </div>

                <a href="logout.php" class="patient-topbar-logout">
                    <span aria-hidden="true">⇥</span>
                    Logout
                </a>

            </div>

        </header>

        <!-- Hero -->
        <section class="history-hero">

            <span class="hero-label">PATIENT PORTAL</span>

            <h1>My Visit History</h1>

            <p>
                Keep track of your previous clinic visits and review
                your completed appointment records in one place.
            </p>

        </section>

        <!-- Summary -->
        <section class="history-summary">

            <div class="history-summary-card">

                <div class="summary-icon icon-total">▤</div>

                <div>
                    <p>Total Visits</p>
                    <h2><?php echo $total_visits; ?></h2>
                </div>

            </div>

            <div class="history-summary-card">

                <div class="summary-icon icon-completed">✓</div>

                <div>
                    <p>Completed Visits</p>
                    <h2><?php echo $completed_visits; ?></h2>
                </div>

            </div>

            <div class="history-summary-card">

                <div class="summary-icon icon-latest">◷</div>

                <div>
                    <p>Latest Visit</p>
                    <h2 class="latest-date">
                        <?php echo htmlspecialchars($latest_visit); ?>
                    </h2>
                </div>

            </div>

        </section>

        <!-- History Records -->
        <section class="history-panel">

            <div class="history-heading">

                <div>
                    <h2>My Visit Records</h2>
                    <p>
                        A record of your previous clinic visits.
                    </p>
                </div>

                <span class="history-count">
                    <?php echo $total_visits; ?> Records
                </span>

            </div>

            <?php if ($total_visits > 0): ?>

                <div class="history-records">

                    <?php foreach ($visit_records as $record): ?>

                        <article class="history-record">

                            <div class="doctor-icon">♙</div>

                            <div class="doctor-info">

                                <h3>
                                    <?php echo htmlspecialchars($record['doctor_name']); ?>
                                </h3>

                                <p>
                                    <?php echo htmlspecialchars($record['specialization']); ?>
                                </p>

                                <div class="visit-details">

                                    <div class="visit-detail">
                                        <span>◷</span>
                                        <span>
                                            <?php
                                            echo date(
                                                "d M Y",
                                                strtotime($record['visit_date'])
                                            );
                                            ?>
                                        </span>
                                    </div>

                                    <div class="visit-detail">
                                        <span>◴</span>
                                        <span>
                                            <?php
                                            echo date(
                                                "h:i A",
                                                strtotime($record['appointment_time'])
                                            );
                                            ?>
                                        </span>
                                    </div>

                                </div>

                                <div class="visit-reference">
                                    Visit Reference: #<?php echo (int) $record['visit_id']; ?>
                                </div>

                            </div>

                            <div>
                                <span class="visit-status">
                                    ✓
                                    <?php echo htmlspecialchars($record['visit_status']); ?>
                                </span>
                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty-history">

                    <div class="empty-icon">◷</div>

                    <h3>No Visit History Available</h3>

                    <p>
                        You do not have any completed clinic visit records yet.
                        Your visit history will appear here after your clinic
                        visit has been completed.
                    </p>

                    <a href="appointments.php" class="history-book-button">
                        Book an Appointment
                    </a>

                </div>

            <?php endif; ?>

        </section>

        <a href="dashboard.php" class="history-back-link">
            ← Back to Dashboard
        </a>

        <footer class="dashboard-footer">
            <p>© 2026 MediTrack. All rights reserved.</p>
        </footer>

    </main>

</div>

</body>
</html>
