
<?php
session_start();
require_once "../config/database.php";

// Check user login
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Clinic Staff') {
    header("Location: ../login.php");
    exit;
}

$staff_name = $_SESSION['full_name'];

// Function to get dashboard count
function getCount($conn, $sql) {
    $result = $conn->query($sql);

    if ($result) {
        $row = $result->fetch_assoc();
        return (int) $row['total'];
    }

    return 0;
}

// Dashboard Statistics
$total_patients = getCount(
    $conn,
    "SELECT COUNT(*) AS total FROM PATIENT"
);

$today_appointments = getCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM APPOINTMENT
     WHERE appointment_date = CURDATE()
     AND appointment_status IN ('Pending', 'Confirmed', 'Completed')"
);

$waiting_queue = getCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM QUEUE
     WHERE queue_date = CURDATE()
     AND queue_status = 'Waiting'"
);

$completed_visits = getCount(
    $conn,
    "SELECT COUNT(*) AS total
     FROM VISIT_HISTORY
     WHERE visit_date = CURDATE()
     AND visit_status = 'Completed'"
);

$initial = strtoupper(substr($staff_name, 0, 1));
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>MediTrack | Clinic Staff Dashboard</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Segoe UI', Arial, sans-serif;
    background: #f4f6fc;
    color: #26334a;
}

.dashboard-layout {
    display: flex;
    min-height: 100vh;
}

/* SIDEBAR */
.sidebar {
    width: 260px;
    background: linear-gradient(180deg, #172f61, #203f78);
    color: white;
    padding: 30px 20px;
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
    position: sticky;
    top: 0;
    height: 100vh;
    align-self: flex-start;
    overflow: visible;
    box-sizing: border-box;
}

.sidebar-brand {
    padding: 0 12px;
    margin-bottom: 42px;
}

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

.sidebar-brand p {
    font-size: 13px;
    color: #c4d4f2;
    margin-top: 5px;
}

.sidebar-nav {
    display: flex;
    flex-direction: column;
    gap: 9px;
}

.nav-link {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 15px 16px;
    border-radius: 12px;
    text-decoration: none;
    color: #d8e3f7;
    font-size: 14px;
    font-weight: 500;
    transition: 0.25s ease;
}

.nav-link span {
    width: 23px;
    text-align: center;
    font-size: 19px;
}

.nav-link:hover,
.nav-link.active {
    background: white;
    color: #1d3970;
    transform: translateX(3px);
}

.sidebar-footer {
    margin-top: auto;
    padding: 20px 12px 0;
    color: #b9c9e7;
    font-size: 11px;
    line-height: 1.7;
}

/* MAIN CONTENT */
.dashboard-main {
    flex: 1;
    padding: 30px 38px;
    min-width: 0;
}

/* TOPBAR */
.dashboard-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
}

.dashboard-topbar h3 {
    font-size: 19px;
    font-weight: 700;
    color: #263956;
}

.staff-profile {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 14px;
    font-weight: 600;
}

.profile-avatar {
    width: 43px;
    height: 43px;
    border-radius: 50%;
    background: #dce8ff;
    color: #254b91;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    font-weight: 700;
}

/* WELCOME BANNER */
.welcome-section {
    position: relative;
    overflow: hidden;
    background: linear-gradient(115deg, #1b376f, #3268bd);
    border-radius: 20px;
    padding: 38px 35px;
    color: white;
    margin-bottom: 30px;
    box-shadow: 0 10px 25px rgba(34, 76, 143, 0.15);
}

.welcome-section::after {
    content: "";
    position: absolute;
    width: 220px;
    height: 220px;
    border: 35px solid rgba(255,255,255,0.07);
    border-radius: 50%;
    right: 45px;
    top: -100px;
}

.welcome-section h1 {
    font-size: 27px;
    margin-bottom: 10px;
    font-weight: 700;
}

.welcome-section p {
    color: #e0eaff;
    font-size: 14px;
}

/* SECTION HEADING */
.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 17px;
}

.section-heading h2 {
    font-size: 18px;
    color: #263956;
}

.section-heading p {
    color: #8995a8;
    font-size: 12px;
}

/* SUMMARY CARDS */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 35px;
}

.summary-card {
    background: white;
    border-radius: 17px;
    padding: 22px 20px;
    box-shadow: 0 5px 20px rgba(30, 55, 95, 0.045);
    border: 1px solid #edf0f6;
    transition: 0.25s ease;
}

.summary-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 25px rgba(30, 55, 95, 0.09);
}

.card-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.card-icon {
    width: 43px;
    height: 43px;
    border-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
}

.icon-blue {
    background: #e8f0ff;
    color: #3971d5;
}

.icon-purple {
    background: #f0eaff;
    color: #8757d8;
}

.icon-orange {
    background: #fff0df;
    color: #e58a32;
}

.icon-green {
    background: #e2f7ed;
    color: #26a36a;
}

.card-label {
    color: #77849a;
    font-size: 12px;
    font-weight: 600;
}

.card-number {
    font-size: 30px;
    font-weight: 750;
    color: #253957;
    margin-bottom: 5px;
}

.card-description {
    font-size: 12px;
    color: #99a3b3;
}

/* MANAGEMENT SECTION */
.dashboard-content-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.dashboard-panel {
    background: white;
    border: 1px solid #edf0f6;
    border-radius: 18px;
    padding: 25px;
    box-shadow: 0 5px 20px rgba(30, 55, 95, 0.045);
    transition: 0.25s ease;
}

.dashboard-panel:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 25px rgba(30, 55, 95, 0.08);
}

.panel-icon {
    width: 48px;
    height: 48px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 23px;
    margin-bottom: 19px;
}

.panel-appointment {
    background: #eaf1ff;
    color: #386bc3;
}

.panel-queue {
    background: #e5f8ef;
    color: #26966a;
}

.dashboard-panel h3 {
    font-size: 17px;
    margin-bottom: 9px;
    color: #293c59;
}

.dashboard-panel p {
    font-size: 13px;
    color: #8792a4;
    line-height: 1.6;
    margin-bottom: 22px;
}

.dashboard-action {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    background: #244987;
    color: white;
    text-decoration: none;
    padding: 11px 17px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 600;
    transition: 0.25s ease;
}

.dashboard-action:hover {
    background: #3768b8;
    transform: translateY(-2px);
}

.queue-button {
    background: #19845b;
}

.queue-button:hover {
    background: #26a574;
}

/* FOOTER */
.dashboard-footer {
    text-align: center;
    color: #a1aaba;
    font-size: 12px;
    margin-top: 38px;
    padding-bottom: 10px;
}

/* RESPONSIVE */
@media (max-width: 1100px) {
    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 750px) {
    .dashboard-layout {
        flex-direction: column;
    }

    .sidebar {
        width: 100%;
        padding: 20px;
    }

    .sidebar-brand {
        margin-bottom: 20px;
    }

    .sidebar-nav {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .sidebar-footer {
        display: none;
    }

    .dashboard-main {
        padding: 22px 18px;
    }

    .dashboard-content-grid {
        grid-template-columns: 1fr;
    }

    .welcome-section {
        padding: 28px 23px;
    }

    .welcome-section h1 {
        font-size: 22px;
    }
}

@media (max-width: 480px) {
    .summary-grid {
        grid-template-columns: 1fr;
    }

    .dashboard-topbar {
        gap: 12px;
    }

    .dashboard-topbar h3 {
        font-size: 16px;
    }

    .staff-profile {
        font-size: 12px;
    }
}


/* Branded Clinic Staff Portal header */
.dashboard-topbar {
    min-height: 82px;
    gap: 20px;
}

.staff-brand-heading {
    display: flex;
    align-items: center;
    gap: 17px;
    min-width: 0;
}

.staff-brand-icon {
    width: 58px;
    height: 58px;
    min-width: 58px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 17px;
    background: linear-gradient(145deg, #e4efff, #d5e5ff);
    color: #2870c6;
    font-size: 31px;
    font-weight: 800;
    box-shadow: inset 0 0 0 1px rgba(54, 112, 190, .08);
}

.staff-brand-divider {
    width: 2px;
    height: 48px;
    background: #c8d8ef;
    border-radius: 2px;
    flex-shrink: 0;
}

.staff-brand-copy {
    min-width: 0;
}

.staff-brand-copy h3 {
    color: #183b70;
    font-size: 23px;
    font-weight: 800;
    letter-spacing: -.55px;
    line-height: 1.2;
    margin: 0 0 5px;
}

.staff-brand-copy p {
    color: #62748f;
    font-size: 12px;
    line-height: 1.45;
    margin: 0;
}

.staff-ecg {
    width: 76px;
    min-width: 76px;
    color: #8ab5f0;
    opacity: .9;
    margin-left: 2px;
}

.staff-ecg svg {
    display: block;
    width: 100%;
    height: auto;
}

@media (max-width: 900px) {
    .staff-ecg { display: none; }
}

@media (max-width: 600px) {
    .dashboard-topbar {
        align-items: flex-start;
        flex-wrap: wrap;
        gap: 14px;
    }

    .staff-brand-heading {
        gap: 10px;
        width: 100%;
    }

    .staff-brand-icon {
        width: 46px;
        height: 46px;
        min-width: 46px;
        border-radius: 13px;
        font-size: 25px;
    }

    .staff-brand-divider {
        height: 40px;
    }

    .staff-brand-copy h3 {
        font-size: 18px;
    }

    .staff-brand-copy p {
        font-size: 11px;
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
    color: #ffffff;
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


/* ===== MediTrack Clinic Staff Dashboard visual refinement ===== */
:root { color-scheme: light; }
body { background: #f3f6fb; }
.dashboard-main { padding: 32px 40px; }
.dashboard-topbar {
    padding: 4px 0 20px;
    border-bottom: 1px solid #e7edf5;
    margin-bottom: 26px;
}
.dashboard-topbar h3 {
    color: #183b70;
    font-size: 22px;
    font-weight: 800;
    letter-spacing: -.45px;
}
.staff-profile {
    background: #fff;
    border: 1px solid #e6edf6;
    border-radius: 13px;
    padding: 8px 13px 8px 8px;
    box-shadow: 0 4px 14px rgba(24,59,112,.045);
}
.profile-avatar {
    background: linear-gradient(145deg,#e7efff,#d6e5ff);
    border: 2px solid #fff;
    box-shadow: 0 0 0 1px #d7e4f7;
}
.welcome-section {
    padding: 38px 40px;
    border: 1px solid rgba(255,255,255,.16);
    background: linear-gradient(115deg,#17366e 0%,#24549a 58%,#3678c9 100%);
    box-shadow: 0 14px 30px rgba(31,75,145,.16);
}
.welcome-section::before {
    content: "";
    position: absolute;
    width: 310px; height: 310px;
    right: 8%; bottom: -245px;
    border: 1px solid rgba(255,255,255,.13);
    border-radius: 50%;
    box-shadow: 0 0 0 28px rgba(255,255,255,.035), 0 0 0 58px rgba(255,255,255,.025);
}
.welcome-section h1 { font-size: clamp(24px,2.2vw,31px); letter-spacing: -.6px; }
.welcome-section p { max-width: 650px; line-height: 1.75; }
.section-heading { margin-bottom: 15px; }
.section-heading h2 { font-size: 19px; font-weight: 800; letter-spacing: -.25px; }
.section-heading p { font-size: 12px; font-weight: 600; }
.summary-grid { gap: 16px; margin-bottom: 32px; }
.summary-card {
    position: relative;
    overflow: hidden;
    border: 1px solid #e7edf5;
    border-radius: 16px;
    padding: 21px;
    box-shadow: 0 7px 22px rgba(31,55,90,.045);
}
.summary-card::after {
    content: "";
    position: absolute;
    width: 82px; height: 82px;
    right: -28px; top: -31px;
    border-radius: 50%;
    background: rgba(49,95,159,.045);
}
.summary-card:hover { transform: translateY(-3px); box-shadow: 0 13px 26px rgba(30,55,95,.085); }
.card-top { margin-bottom: 17px; }
.card-label { font-size: 11px; letter-spacing: .45px; color: #687991; }
.card-icon { width: 45px; height: 45px; border-radius: 14px; }
.card-number { font-size: 32px; letter-spacing: -.8px; color: #203b63; }
.card-description { color: #8a97a9; font-size: 11px; }
.dashboard-content-grid { gap: 18px; }
.dashboard-panel {
    position: relative;
    border: 1px solid #e7edf5;
    border-radius: 17px;
    padding: 25px;
    box-shadow: 0 7px 22px rgba(31,55,90,.045);
}
.dashboard-panel:hover { transform: translateY(-2px); box-shadow: 0 12px 26px rgba(31,55,90,.075); }
.panel-icon { width: 50px; height: 50px; border-radius: 15px; }
.dashboard-panel h3 { font-size: 17px; font-weight: 800; color: #203b63; }
.dashboard-panel p { min-height: 42px; color: #718096; line-height: 1.7; }
.dashboard-action { padding: 12px 17px; border-radius: 10px; font-size: 12px; box-shadow: 0 5px 12px rgba(36,73,135,.12); }
.queue-button { box-shadow: 0 5px 12px rgba(25,132,91,.12); }
.dashboard-footer { border-top: 1px solid #e7edf5; padding-top: 20px; }
@media (max-width: 1100px) {
    .dashboard-main { padding: 26px 25px; }
}
@media (max-width: 750px) {
    .dashboard-layout { flex-direction: column; }
    .sidebar { position: relative; width: 100%; height: auto; padding: 18px; }
    .sidebar-brand { display: flex; align-items: center; gap: 14px; margin: 0 0 16px; padding: 0; }
    .sidebar-brand img { width: 58px; height: 58px; margin: 0; }
    .sidebar-brand p { margin: 0; font-size: 13px; }
    .sidebar-nav { display: flex; flex-direction: row; gap: 8px; overflow-x: auto; padding-bottom: 4px; }
    .nav-link { flex: 0 0 auto; padding: 11px 13px; font-size: 12px; }
    .nav-link span { font-size: 16px; width: auto; }
    .sidebar-footer { display: none; }
    .dashboard-main { padding: 22px 18px; }
    .welcome-section { padding: 28px 24px; }
}
@media (max-width: 480px) {
    .summary-grid { grid-template-columns: repeat(2,minmax(0,1fr)); gap: 11px; }
    .summary-card { padding: 16px 14px; }
    .card-number { font-size: 27px; }
    .card-label { font-size: 10px; }
    .dashboard-topbar { align-items: flex-start; flex-wrap: wrap; }
    .staff-topbar-actions { width: 100%; justify-content: space-between; }
    .staff-profile { font-size: 12px; }
}

</style>
</head>

<body>

<div class="dashboard-layout">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="sidebar-brand">
            <img
                src="../assets/images/meditrack_logo.png"
                alt="MediTrack Logo"
            >
            <p>Clinic Staff Portal</p>
        </div>

        <nav class="sidebar-nav">

            <a href="dashboard.php" class="nav-link active">
                <span>⌂</span>
                Dashboard
            </a>

            <a href="patients.php" class="nav-link">
                <span>♙</span>
                Patients
            </a>

            <a href="appointments.php" class="nav-link">
                <span>▤</span>
                Appointments
            </a>

            <a href="queue.php" class="nav-link">
                <span>☷</span>
                Queue Management
            </a>

            <a href="notifications.php" class="nav-link">
                <span>♧</span>
                Notifications
            </a>

            <a href="logout.php" class="nav-link">
                <span>⇥</span>
                Logout
            </a>

        </nav>

        <div class="sidebar-footer">
            Clinic Appointment and Queue Tracking System
        </div>

    </aside>

    <!-- MAIN CONTENT -->
    <main class="dashboard-main">

        <!-- TOPBAR -->
        <header class="dashboard-topbar">

            <div class="staff-brand-heading">
                <div class="staff-brand-icon" aria-hidden="true">✚</div>
                <div class="staff-brand-divider" aria-hidden="true"></div>
                <div class="staff-brand-copy">
                    <h3>Clinic Staff Portal</h3>
                    <p>Manage appointments, queues, and patient visits efficiently.</p>
                </div>
                <div class="staff-ecg" aria-hidden="true">
                    <svg viewBox="0 0 100 42" role="presentation">
                        <path d="M2 22 H27 L35 22 L42 8 L50 35 L59 15 L66 22 H98"
                              fill="none" stroke="currentColor" stroke-width="3"
                              stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
            </div>

            <div class="staff-topbar-actions">

                <div class="staff-profile">
                    <div class="profile-avatar">
                        <?php echo htmlspecialchars($initial); ?>
                    </div>

                    <span>
                        <?php echo htmlspecialchars($staff_name); ?>
                    </span>
                </div>

                <a href="logout.php" class="staff-topbar-logout">
                    <span aria-hidden="true">⇥</span>
                    Logout
                </a>

            </div>

        </header>

        <!-- WELCOME -->
        <section class="welcome-section">

            <h1>
                Welcome back, <?php echo htmlspecialchars($staff_name); ?>!
            </h1>

            <p>
                Here's an overview of your clinic's daily activities.
                Manage appointments and keep patient queues running smoothly.
            </p>

        </section>

        <!-- SUMMARY -->
        <div class="section-heading">
            <h2>Dashboard Overview</h2>
            <p>Live statistics from MediTrack</p>
        </div>

        <section class="summary-grid">

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">TOTAL PATIENTS</span>
                    <div class="card-icon icon-blue">♙</div>
                </div>

                <div class="card-number">
                    <?php echo $total_patients; ?>
                </div>

                <p class="card-description">
                    Registered patients
                </p>
            </div>

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">TODAY'S APPOINTMENTS</span>
                    <div class="card-icon icon-purple">▤</div>
                </div>

                <div class="card-number">
                    <?php echo $today_appointments; ?>
                </div>

                <p class="card-description">
                    Scheduled appointments
                </p>
            </div>

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">WAITING QUEUE</span>
                    <div class="card-icon icon-orange">☷</div>
                </div>

                <div class="card-number">
                    <?php echo $waiting_queue; ?>
                </div>

                <p class="card-description">
                    Patients waiting today
                </p>
            </div>

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">COMPLETED VISITS</span>
                    <div class="card-icon icon-green">✓</div>
                </div>

                <div class="card-number">
                    <?php echo $completed_visits; ?>
                </div>

                <p class="card-description">
                    Completed visits today
                </p>
            </div>

        </section>

        <!-- MANAGEMENT -->
        <div class="section-heading">
            <h2>Quick Management</h2>
            <p>Access your daily tasks</p>
        </div>

        <section class="dashboard-content-grid">

            <div class="dashboard-panel">

                <div class="panel-icon panel-appointment">
                    ▤
                </div>

                <h3>Appointment Management</h3>

                <p>
                    Review patient appointment requests, approve or reject
                    bookings and manage scheduled appointments.
                </p>

                <a href="appointments.php" class="dashboard-action">
                    Manage Appointments →
                </a>

            </div>

            <div class="dashboard-panel">

                <div class="panel-icon panel-queue">
                    ☷
                </div>

                <h3>Queue Management</h3>

                <p>
                    Monitor waiting patients, call the next patient
                    and update queue progress throughout the day.
                </p>

                <a href="queue.php" class="dashboard-action queue-button">
                    Manage Queue →
                </a>

            </div>

        </section>

        <!-- FOOTER -->
        <footer class="dashboard-footer">
            © 2026 MediTrack. All rights reserved.
        </footer>

    </main>

</div>

</body>
</html>
