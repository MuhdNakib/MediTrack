
<?php
session_start();
require_once "../config/database.php";

// Check login and role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Clinic Staff') {
    header("Location: ../login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$staff_name = $_SESSION['full_name'] ?? 'Clinic Staff';

// Keep the selected filter after an action
$filter = $_GET['filter'] ?? 'all';
$allowed_filters = ['all', 'unread', 'read'];
if (!in_array($filter, $allowed_filters, true)) {
    $filter = 'all';
}
$redirect_url = 'notifications.php?filter=' . urlencode($filter);

// Handle notification actions (always restrict actions to the logged-in staff account)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (isset($_POST['mark_read'])) {
        $notification_id = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);

        if ($notification_id) {
            $update_sql = "UPDATE NOTIFICATION
                           SET read_status = 1
                           WHERE notification_id = ?
                           AND user_id = ?
                           AND read_status = 0";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("ii", $notification_id, $user_id);
            $update_stmt->execute();
            $update_stmt->close();
        }

        header("Location: " . $redirect_url);
        exit;
    }

    if (isset($_POST['mark_all_read'])) {
        $update_sql = "UPDATE NOTIFICATION
                       SET read_status = 1
                       WHERE user_id = ? AND read_status = 0";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("i", $user_id);
        $update_stmt->execute();
        $update_stmt->close();

        header("Location: notifications.php?filter=all");
        exit;
    }

    if (isset($_POST['delete_notification'])) {
        $notification_id = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);

        if ($notification_id) {
            $delete_sql = "DELETE FROM NOTIFICATION
                           WHERE notification_id = ? AND user_id = ?";
            $delete_stmt = $conn->prepare($delete_sql);
            $delete_stmt->bind_param("ii", $notification_id, $user_id);
            $delete_stmt->execute();
            $delete_stmt->close();
        }

        header("Location: " . $redirect_url);
        exit;
    }
}

// Notification summary
$summary_sql = "
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(read_status = 0), 0) AS unread,
        COALESCE(SUM(read_status = 1), 0) AS read_count
    FROM NOTIFICATION
    WHERE user_id = ?
";

$summary_stmt = $conn->prepare($summary_sql);
$summary_stmt->bind_param("i", $user_id);
$summary_stmt->execute();
$summary = $summary_stmt->get_result()->fetch_assoc();
$summary_stmt->close();

// Get notifications using the selected read-status filter
$sql = "SELECT notification_id, message, notification_type, sent_at, read_status
        FROM NOTIFICATION
        WHERE user_id = ?";

if ($filter === 'unread') {
    $sql .= " AND read_status = 0";
} elseif ($filter === 'read') {
    $sql .= " AND read_status = 1";
}

$sql .= " ORDER BY sent_at DESC, notification_id DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$notifications = $stmt->get_result();

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function staffInitial($name) {
    return strtoupper(substr($name, 0, 1));
}

function notificationIcon($type) {

    $type = strtolower((string)$type);

    if (strpos($type, 'appointment') !== false) {
        return '▤';
    }

    if (strpos($type, 'queue') !== false) {
        return '☷';
    }

    if (strpos($type, 'visit') !== false) {
        return '✓';
    }

    return '♧';
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>MediTrack | Staff Notifications</title>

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
    position: sticky;
    top: 0;
    height: 100vh;
    align-self: flex-start;
    overflow: visible;
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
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

/* MAIN */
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
    color: #263956;
}

.staff-profile {
    display: flex;
    align-items: center;
    gap: 11px;
    min-height: 54px;
    padding: 6px 15px 6px 7px;
    background: #ffffff;
    border: 1px solid #e4ebf5;
    border-radius: 13px;
    box-shadow: 0 4px 14px rgba(35, 64, 108, .055);
    font-size: 13px;
    font-weight: 700;
    color: #263956;
    white-space: nowrap;
}
.staff-profile-info {
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
}
.staff-profile-name {
    color: #263956;
    font-size: 12px;
    font-weight: 750;
    line-height: 1.2;
}
.staff-profile-role {
    color: #8a98ad;
    font-size: 10px;
    font-weight: 500;
    line-height: 1.2;
}
.topbar-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 14px;
    flex-shrink: 0;
}

.topbar-logout {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 10px 15px;
    border-radius: 10px;
    background: #244987;
    color: #ffffff;
    border: 1px solid #244987;
    text-decoration: none;
    font-size: 12px;
    font-weight: 700;
    transition: .2s ease;
    white-space: nowrap;
}
.topbar-logout:hover {
    background: #3768b8;
    border-color: #3768b8;
    transform: translateY(-1px);
}
.topbar-logout:focus-visible {
    outline: 3px solid rgba(50,104,189,.28);
    outline-offset: 2px;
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

/* WELCOME */
.welcome-section {
    background: linear-gradient(115deg, #1b376f, #3268bd);
    border-radius: 20px;
    padding: 35px;
    color: white;
    margin-bottom: 30px;
    box-shadow: 0 10px 25px rgba(34, 76, 143, 0.13);
}

.welcome-section h1 {
    font-size: 27px;
    margin-bottom: 10px;
}

.welcome-section p {
    font-size: 14px;
    color: #e0eaff;
    line-height: 1.6;
}

/* SECTION */
.section-heading {
    margin-bottom: 17px;
}

.section-heading h2 {
    font-size: 19px;
    color: #263956;
    margin-bottom: 5px;
}

.section-heading p {
    font-size: 12px;
    color: #8995a8;
}

/* SUMMARY */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 30px;
}

.summary-card {
    background: white;
    border: 1px solid #edf0f6;
    border-radius: 16px;
    padding: 22px 20px;
    box-shadow: 0 5px 20px rgba(30, 55, 95, 0.045);
    transition: 0.25s ease;
}

.summary-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 25px rgba(30, 55, 95, 0.08);
}

.card-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
}

.card-label {
    color: #77849a;
    font-size: 11px;
    font-weight: 700;
}

.card-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
}

.icon-blue {
    background: #e8f0ff;
    color: #3971d5;
}

.icon-orange {
    background: #fff0df;
    color: #e58a32;
}

.icon-green {
    background: #e2f7ed;
    color: #26a36a;
}

.card-number {
    font-size: 30px;
    font-weight: 750;
    color: #253957;
}

.card-description {
    font-size: 11px;
    color: #99a3b3;
    margin-top: 5px;
}

/* NOTIFICATION PANEL */
.notification-panel {
    background: white;
    border: 1px solid #edf0f6;
    border-radius: 17px;
    padding: 25px;
    box-shadow: 0 5px 20px rgba(30, 55, 95, 0.045);
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 22px;
}

.panel-heading h2 {
    font-size: 18px;
    color: #293c59;
    margin-bottom: 6px;
}

.panel-heading p {
    font-size: 12px;
    color: #8995a8;
}

.notification-count {
    background: #eaf1ff;
    color: #3268bd;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

/* NOTIFICATION ITEM */
.notification-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    padding: 21px;
    border: 1px solid #edf0f6;
    border-radius: 13px;
    margin-bottom: 13px;
    transition: 0.25s ease;
}

.notification-item:last-child {
    margin-bottom: 0;
}

.notification-item:hover {
    border-color: #cddbf3;
    box-shadow: 0 5px 15px rgba(30, 55, 95, 0.04);
}

.notification-item.unread {
    background: #f5f8ff;
    border-left: 4px solid #3268bd;
}

.notification-left {
    display: flex;
    align-items: flex-start;
    gap: 15px;
    flex: 1;
    min-width: 0;
}

.notification-icon {
    width: 45px;
    height: 45px;
    border-radius: 13px;
    background: #eaf1ff;
    color: #3268bd;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
    flex-shrink: 0;
}

.notification-item.unread .notification-icon {
    background: #dce8ff;
}

.notification-info {
    min-width: 0;
}

.notification-info h3 {
    font-size: 14px;
    color: #293c59;
    margin-bottom: 8px;
}

.notification-info p {
    font-size: 12px;
    color: #647188;
    line-height: 1.7;
    margin-bottom: 9px;
    overflow-wrap: anywhere;
}

.notification-info small {
    color: #929db0;
    font-size: 11px;
}

.notification-meta {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
    margin-top: 10px;
}

.notification-label {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
}

.unread-label {
    background: #fff0d5;
    color: #a66b00;
}

.read-label {
    background: #e0f4e8;
    color: #16804a;
}

/* MARK AS READ */
.mark-read-button {
    border: none;
    background: #244987;
    color: white;
    padding: 10px 15px;
    border-radius: 9px;
    cursor: pointer;
    font-size: 11px;
    font-weight: 650;
    white-space: nowrap;
    transition: 0.2s;
}

.mark-read-button:hover {
    background: #3768b8;
    transform: translateY(-2px);
}

.read-indicator {
    color: #19845b;
    font-size: 11px;
    font-weight: 650;
    white-space: nowrap;
}

/* NOTIFICATION TOOLBAR AND FILTERS */
.notification-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 18px;
}

.notification-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.filter-link {
    display: inline-flex;
    align-items: center;
    padding: 9px 14px;
    border: 1px solid #e1e8f2;
    border-radius: 9px;
    color: #647188;
    background: #ffffff;
    text-decoration: none;
    font-size: 11px;
    font-weight: 700;
    transition: .2s ease;
}

.filter-link:hover,
.filter-link.active {
    background: #eaf1ff;
    border-color: #cbdaf5;
    color: #28549a;
}

.toolbar-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

.mark-all-button,
.delete-button {
    border: none;
    border-radius: 9px;
    padding: 10px 13px;
    cursor: pointer;
    font-size: 11px;
    font-weight: 700;
    transition: .2s ease;
}

.mark-all-button {
    background: #244987;
    color: #ffffff;
}

.mark-all-button:hover { background: #3768b8; }

.delete-button {
    background: #fff0f0;
    color: #c04444;
}

.delete-button:hover { background: #ffe0e0; }

/* EMPTY STATE */
.empty-notification {
    text-align: center;
    padding: 55px 20px;
    background: #f8faff;
    border: 1px dashed #dce4f0;
    border-radius: 13px;
}

.empty-icon {
    width: 65px;
    height: 65px;
    background: #eaf1ff;
    color: #3268bd;
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 28px;
    margin: 0 auto 17px;
}

.empty-notification h3 {
    color: #293c59;
    font-size: 16px;
    margin-bottom: 8px;
}

.empty-notification p {
    color: #929db0;
    font-size: 12px;
}

/* FOOTER */
.dashboard-footer {
    text-align: center;
    color: #a1aaba;
    font-size: 12px;
    margin-top: 35px;
    padding-bottom: 10px;
}

/* RESPONSIVE */
@media (max-width: 1000px) {
    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 750px) {
    .dashboard-layout {
        flex-direction: column;
    }

    .sidebar {
        position: relative;
        top: auto;
        height: auto;
        align-self: stretch;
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

    .welcome-section {
        padding: 25px;
    }

    .welcome-section h1 {
        font-size: 22px;
    }

    .notification-panel {
        padding: 18px;
    }

    .notification-item {
        align-items: flex-start;
        flex-direction: column;
    }

    .notification-item form {
        align-self: flex-start;
    }
}

@media (max-width: 480px) {
    .summary-grid {
        grid-template-columns: 1fr;
    }

    .dashboard-topbar {
        gap: 10px;
    }

    .dashboard-topbar h3 {
        font-size: 16px;
    }

    .staff-profile {
        font-size: 11px;
    }
    .staff-profile { gap: 8px; flex-wrap: wrap; justify-content: flex-end; }
    .topbar-logout { padding: 8px 10px; font-size: 11px; }
    .topbar-actions { gap: 8px; }
    .staff-profile { padding-right: 10px; }


    .panel-heading {
        align-items: flex-start;
        flex-direction: column;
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

/* Notification page refinements */
.notification-search-row{display:flex;align-items:center;gap:12px;margin:0 0 16px;padding:13px;background:#f7f9fd;border:1px solid #edf1f7;border-radius:13px}
.notification-search{display:flex;align-items:center;gap:10px;flex:1;min-width:0;background:#fff;border:1px solid #e3e9f2;border-radius:10px;padding:0 13px;color:#7890b1}
.notification-search span{font-size:21px;line-height:1}
.notification-search input{width:100%;height:42px;min-width:0;border:0;outline:0;background:transparent;color:#293c59;font:inherit;font-size:12px}
.notification-search:focus-within{border-color:#6d96d9;box-shadow:0 0 0 3px rgba(50,104,189,.10)}
.notification-search-count{font-size:11px;font-weight:650;color:#8794a8;white-space:nowrap}
.notification-panel{overflow:hidden}
.notification-item{background:#fff}
.notification-item.unread{box-shadow:inset 3px 0 0 #3268bd}
.notification-info h3{display:flex;align-items:center;gap:8px}
.notification-icon{box-shadow:inset 0 0 0 1px rgba(50,104,189,.06)}
.notification-toolbar{padding-bottom:15px;border-bottom:1px solid #edf1f7}
.filter-link:focus-visible,.mark-all-button:focus-visible,.mark-read-button:focus-visible,.delete-button:focus-visible{outline:3px solid rgba(70,130,220,.3);outline-offset:2px}
.mark-read-button,.delete-button,.mark-all-button{min-height:38px}
.notification-item .toolbar-actions{justify-content:flex-end}
.search-empty-state{margin-top:14px}
@media(max-width:600px){.notification-search-row{align-items:stretch;flex-direction:column}.notification-search-count{white-space:normal}.notification-toolbar{align-items:flex-start}.notification-filters{width:100%}.toolbar-actions{width:100%}.notification-item .toolbar-actions{justify-content:flex-start}}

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

            <a href="dashboard.php" class="nav-link">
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

            <a href="notifications.php" class="nav-link active">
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

        <header class="dashboard-topbar">

            <div class="staff-brand-heading">
                <div class="staff-brand-icon" aria-hidden="true">✚</div>
                <div class="staff-brand-divider" aria-hidden="true"></div>
                <div class="staff-brand-copy">
                    <h3>Notifications</h3>
                    <p>Stay updated with patient requests and important clinic activities.</p>
                </div>
                <div class="staff-ecg" aria-hidden="true">
                    <svg viewBox="0 0 100 42" role="presentation">
                        <path d="M2 22 H27 L35 22 L42 8 L50 35 L59 15 L66 22 H98"
                              fill="none" stroke="currentColor" stroke-width="3"
                              stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
            </div>

            <div class="topbar-actions">

                <div class="staff-profile">
                    <div class="profile-avatar">
                        <?php echo e(staffInitial($staff_name)); ?>
                    </div>
                    <div class="staff-profile-info">
                        <span class="staff-profile-name"><?php echo e($staff_name); ?></span>
                        <span class="staff-profile-role">Clinic Staff</span>
                    </div>
                </div>

                <a href="logout.php" class="topbar-logout" aria-label="Logout from MediTrack">
                    <span aria-hidden="true">⇥</span>
                    Logout
                </a>

            </div>

        </header>

        <!-- WELCOME -->
        <section class="welcome-section">

            <h1>Staff Notifications</h1>

            <p>
                Stay informed about new patient appointment requests
                and important clinic activities.
            </p>

        </section>

        <!-- SUMMARY -->
        <div class="section-heading">

            <h2>Notification Overview</h2>

            <p>Your notification activity</p>

        </div>

        <section class="summary-grid">

            <div class="summary-card">

                <div class="card-top">
                    <span class="card-label">TOTAL NOTIFICATIONS</span>
                    <div class="card-icon icon-blue">♧</div>
                </div>

                <div class="card-number">
                    <?php echo (int)($summary['total'] ?? 0); ?>
                </div>

                <p class="card-description">
                    All received notifications
                </p>

            </div>

            <div class="summary-card">

                <div class="card-top">
                    <span class="card-label">UNREAD NOTIFICATIONS</span>
                    <div class="card-icon icon-orange">◷</div>
                </div>

                <div class="card-number">
                    <?php echo (int)($summary['unread'] ?? 0); ?>
                </div>

                <p class="card-description">
                    Notifications awaiting review
                </p>

            </div>

            <div class="summary-card">

                <div class="card-top">
                    <span class="card-label">READ NOTIFICATIONS</span>
                    <div class="card-icon icon-green">✓</div>
                </div>

                <div class="card-number">
                    <?php echo (int)($summary['read_count'] ?? 0); ?>
                </div>

                <p class="card-description">
                    Notifications already reviewed
                </p>

            </div>

        </section>

        <!-- NOTIFICATION RECORDS -->
        <section class="notification-panel">

            <div class="panel-heading">

                <div>
                    <h2>Notification Records</h2>
                    <p>View and manage notifications received by your staff account.</p>
                </div>

                <span class="notification-count">
                    <?php echo (int)($summary['total'] ?? 0); ?> NOTIFICATIONS
                </span>

            </div>

            <div class="notification-search-row">
                <div class="notification-search">
                    <span aria-hidden="true">⌕</span>
                    <input type="search" id="notificationSearch"
                           placeholder="Search notification type or message..."
                           aria-label="Search notifications">
                </div>
                <span class="notification-search-count" id="notificationSearchCount" aria-live="polite"></span>
            </div>

            <div class="notification-toolbar">

                <nav class="notification-filters" aria-label="Filter notifications">
                    <a class="filter-link <?php echo $filter === 'all' ? 'active' : ''; ?>" href="notifications.php?filter=all">All</a>
                    <a class="filter-link <?php echo $filter === 'unread' ? 'active' : ''; ?>" href="notifications.php?filter=unread">Unread</a>
                    <a class="filter-link <?php echo $filter === 'read' ? 'active' : ''; ?>" href="notifications.php?filter=read">Read</a>
                </nav>

                <?php if ((int)($summary['unread'] ?? 0) > 0): ?>
                    <form method="POST" class="toolbar-actions" onsubmit="return confirm('Mark all notifications as read?');">
                        <button type="submit" name="mark_all_read" class="mark-all-button">Mark All as Read ✓</button>
                    </form>
                <?php endif; ?>

            </div>

            <?php if ($notifications->num_rows > 0): ?>

                <?php while ($row = $notifications->fetch_assoc()): ?>

                    <?php
                        $isUnread = ((int)$row['read_status'] === 0);
                        $icon = notificationIcon($row['notification_type']);
                    ?>

                    <div class="notification-item <?php echo $isUnread ? 'unread' : ''; ?>"
                         data-search="<?php echo e(strtolower($row['notification_type'] . ' ' . $row['message'] . ' ' . $row['sent_at'])); ?>">

                        <div class="notification-left">

                            <div class="notification-icon">
                                <?php echo e($icon); ?>
                            </div>

                            <div class="notification-info">

                                <h3>
                                    <?php echo e($row['notification_type']); ?>
                                </h3>

                                <p>
                                    <?php echo e($row['message']); ?>
                                </p>

                                <small>
                                    <?php echo e(date('d M Y, h:i A', strtotime($row['sent_at']))); ?>
                                </small>

                                <div class="notification-meta">

                                    <?php if ($isUnread): ?>

                                        <span class="notification-label unread-label">
                                            Unread
                                        </span>

                                    <?php else: ?>

                                        <span class="notification-label read-label">
                                            Read
                                        </span>

                                    <?php endif; ?>

                                </div>

                            </div>

                        </div>

                        <div class="toolbar-actions">

                            <?php if ($isUnread): ?>
                                <form method="POST">
                                    <input type="hidden" name="notification_id" value="<?php echo (int)$row['notification_id']; ?>">
                                    <button type="submit" name="mark_read" class="mark-read-button">Mark as Read ✓</button>
                                </form>
                            <?php else: ?>
                                <span class="read-indicator">Read ✓</span>
                            <?php endif; ?>

                            <form method="POST" onsubmit="return confirm('Delete this notification? This action cannot be undone.');">
                                <input type="hidden" name="notification_id" value="<?php echo (int)$row['notification_id']; ?>">
                                <button type="submit" name="delete_notification" class="delete-button">Delete</button>
                            </form>

                        </div>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="empty-notification">

                    <div class="empty-icon">
                        ♧
                    </div>

                    <h3>No Notifications Yet</h3>

                    <p>
                        You currently have no notifications.
                        New notifications will appear here.
                    </p>

                </div>

            <?php endif; ?>

            <div class="empty-notification search-empty-state" id="noNotificationMatches" style="display:none;">
                <div class="empty-icon">⌕</div>
                <h3>No Matching Notifications</h3>
                <p>Try another keyword to find the notification you need.</p>
            </div>

        </section>

        <footer class="dashboard-footer">
            © 2026 MediTrack. All rights reserved.
        </footer>

    </main>

</div>


<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('notificationSearch');
    const countLabel = document.getElementById('notificationSearchCount');
    const emptyState = document.getElementById('noNotificationMatches');
    const items = Array.from(document.querySelectorAll('.notification-item'));

    function searchNotifications() {
        const query = (searchInput.value || '').trim().toLowerCase();
        let visible = 0;

        items.forEach(function (item) {
            const matches = (item.dataset.search || '').includes(query);
            item.style.display = matches ? '' : 'none';
            if (matches) visible++;
        });

        if (countLabel) {
            countLabel.textContent = query
                ? 'Showing ' + visible + ' of ' + items.length + ' notifications'
                : items.length + ' notifications';
        }
        if (emptyState) {
            emptyState.style.display = (query !== '' && visible === 0) ? '' : 'none';
        }
    }

    searchInput.addEventListener('input', searchNotifications);
    searchNotifications();
});
</script>

</body>
</html>
