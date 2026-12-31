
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

$full_name = htmlspecialchars($_SESSION['full_name'] ?? 'Patient', ENT_QUOTES, 'UTF-8');
$user_id = (int)$_SESSION['user_id'];

// Handle notification actions. Every action is restricted to the logged-in patient.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'mark_read' && isset($_POST['notification_id'])) {
        $notification_id = (int)$_POST['notification_id'];
        $action_sql = "UPDATE notification SET read_status = 1 WHERE notification_id = ? AND user_id = ?";
        $action_stmt = $conn->prepare($action_sql);
        $action_stmt->bind_param("ii", $notification_id, $user_id);
        $action_stmt->execute();
        $action_stmt->close();
    } elseif ($action === 'mark_all_read') {
        $action_sql = "UPDATE notification SET read_status = 1 WHERE user_id = ? AND read_status = 0";
        $action_stmt = $conn->prepare($action_sql);
        $action_stmt->bind_param("i", $user_id);
        $action_stmt->execute();
        $action_stmt->close();
    } elseif ($action === 'delete' && isset($_POST['notification_id'])) {
        $notification_id = (int)$_POST['notification_id'];
        $action_sql = "DELETE FROM notification WHERE notification_id = ? AND user_id = ?";
        $action_stmt = $conn->prepare($action_sql);
        $action_stmt->bind_param("ii", $notification_id, $user_id);
        $action_stmt->execute();
        $action_stmt->close();
    }

    $redirect_filter = $_POST['filter'] ?? 'all';
    if (!in_array($redirect_filter, ['all', 'unread', 'read'], true)) {
        $redirect_filter = 'all';
    }
    header("Location: notifications.php?filter=" . $redirect_filter);
    exit;
}

// Allow only the supported notification filters.
$active_filter = $_GET['filter'] ?? 'all';
if (!in_array($active_filter, ['all', 'unread', 'read'], true)) {
    $active_filter = 'all';
}

// Calculate counts across all notifications (not just the selected filter).
$summary_sql = "
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(read_status = 0), 0) AS unread,
        COALESCE(SUM(read_status = 1), 0) AS read_count
    FROM notification
    WHERE user_id = ?
";
$summary_stmt = $conn->prepare($summary_sql);
$summary_stmt->bind_param("i", $user_id);
$summary_stmt->execute();
$summary = $summary_stmt->get_result()->fetch_assoc();
$summary_stmt->close();

$total_notifications = (int)($summary['total'] ?? 0);
$unread_count = (int)($summary['unread'] ?? 0);
$read_count = (int)($summary['read_count'] ?? 0);

// Retrieve notifications for the selected filter.
$filter_condition = '';
if ($active_filter === 'unread') {
    $filter_condition = ' AND read_status = 0';
} elseif ($active_filter === 'read') {
    $filter_condition = ' AND read_status = 1';
}

$notifications = [];
$sql = "
    SELECT
        notification_id,
        message,
        notification_type,
        sent_at,
        read_status
    FROM notification
    WHERE user_id = ?{$filter_condition}
    ORDER BY sent_at DESC
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $notifications[] = $row;
}
$stmt->close();
$displayed_notifications = count($notifications);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>MediTrack - Notifications</title>

    <link rel="stylesheet" href="../assets/css/style.css?v=2">

    <style>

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
        .notification-hero {
            background: linear-gradient(120deg, #203f7b, #3c6dbb);
            color: white;
            padding: 35px;
            border-radius: 16px;
            margin-bottom: 25px;
            box-shadow: 0 8px 20px rgba(36,63,120,0.12);
        }

        .notification-hero-label {
            display: inline-block;
            background: rgba(255,255,255,0.16);
            color: white;
            padding: 7px 13px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 15px;
        }

        .notification-hero h1 {
            font-size: 29px;
            margin: 0 0 10px;
        }

        .notification-hero p {
            color: #e6edff;
            margin: 0;
            line-height: 1.6;
        }

        /* Summary Cards */
        .notification-summary {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .notification-summary-card {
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

        .icon-unread {
            background: #fff2dc;
            color: #b7791f;
        }

        .icon-read {
            background: #dcf8eb;
            color: #168052;
        }

        .notification-summary-card p {
            color: #7b8495;
            font-size: 13px;
            margin: 0 0 6px;
        }

        .notification-summary-card h2 {
            color: #243f78;
            font-size: 25px;
            margin: 0;
        }

        /* Main Panel */
        .notification-panel {
            background: white;
            padding: 28px;
            border-radius: 16px;
            box-shadow: 0 4px 18px rgba(0,0,0,0.04);
        }

        .notification-panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 8px;
        }

        .notification-panel-heading h2 {
            color: #243f78;
            font-size: 21px;
            margin: 0 0 6px;
        }

        .notification-panel-heading p {
            color: #7b8495;
            font-size: 14px;
            margin: 0;
        }

        .notification-count {
            background: #edf3ff;
            color: #244783;
            padding: 8px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
        }

        /* Notification Cards */
        .notification-list {
            display: grid;
            gap: 15px;
            margin-top: 25px;
        }

        .notification-card {
            display: grid;
            grid-template-columns: 52px 1fr auto;
            gap: 16px;
            align-items: flex-start;
            padding: 21px;
            border: 1px solid #e9edf5;
            border-radius: 13px;
            background: white;
            transition: 0.2s ease;
        }

        .notification-card:hover {
            border-color: #b8cbed;
            box-shadow: 0 5px 16px rgba(36,63,120,0.06);
            transform: translateY(-2px);
        }

        .notification-card.unread {
            background: #f7faff;
            border-color: #cbdaf2;
            border-left: 5px solid #315da8;
        }

        .notification-icon {
            width: 50px;
            height: 50px;
            border-radius: 13px;
            background: #eaf0ff;
            color: #244783;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 23px;
        }

        .notification-card.unread .notification-icon {
            background: #dce8ff;
        }

        .notification-content {
            min-width: 0;
        }

        .notification-type {
            display: inline-block;
            background: #eaf0ff;
            color: #244783;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .notification-message {
            color: #34445c;
            font-size: 14px;
            line-height: 1.7;
            margin: 0 0 12px;
            overflow-wrap: anywhere;
        }

        .notification-meta {
            color: #8a94a5;
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .notification-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 11px;
            border-radius: 20px;
            background: #fff2dc;
            color: #a56a12;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .notification-status.read {
            background: #dcf8eb;
            color: #168052;
        }

        /* Empty State */
        .empty-notification {
            text-align: center;
            padding: 55px 20px;
        }

        .empty-notification-icon {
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

        .empty-notification h3 {
            color: #243f78;
            margin-bottom: 10px;
        }

        .empty-notification p {
            color: #7b8495;
            line-height: 1.6;
            max-width: 430px;
            margin: 0 auto;
        }

        .notification-back {
            display: inline-block;
            margin-top: 22px;
            color: #244783;
            font-weight: 600;
            text-decoration: none;
        }

        .notification-back:hover {
            text-decoration: underline;
        }

        /* Notification actions and filters */
        .notification-panel-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 10px;
        }

        .notification-filters {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            margin-top: 22px;
            padding-bottom: 17px;
            border-bottom: 1px solid #edf0f5;
        }

        .notification-filter {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 9px 14px;
            border: 1px solid #e3e9f3;
            border-radius: 22px;
            color: #5d6b82;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            transition: .2s ease;
        }

        .notification-filter span {
            min-width: 20px;
            padding: 2px 6px;
            border-radius: 12px;
            background: #edf1f7;
            text-align: center;
            font-size: 11px;
        }

        .notification-filter:hover,
        .notification-filter.active {
            background: #244783;
            border-color: #244783;
            color: #fff;
        }

        .notification-filter.active span {
            background: rgba(255,255,255,.2);
            color: #fff;
        }

        .inline-notification-form { display: inline-flex; margin: 0; }

        .notification-action-btn {
            border: 0;
            border-radius: 8px;
            padding: 8px 12px;
            font: inherit;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s ease;
        }

        .mark-all-btn,
        .mark-read-btn {
            background: #eaf0ff;
            color: #244783;
        }

        .mark-all-btn:hover,
        .mark-read-btn:hover { background: #d8e5ff; }

        .delete-notification-btn {
            background: #fff0f0;
            color: #b83232;
        }

        .delete-notification-btn:hover { background: #ffe0e0; }

        .notification-card-actions {
            grid-column: 2 / -1;
            display: flex;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: -3px;
        }

        @media (max-width: 600px) {
            .notification-panel-actions {
                justify-content: flex-start;
            }
            .notification-card-actions {
                grid-column: 1 / -1;
                justify-content: flex-start;
            }
        }

        /* Responsive */
        @media (max-width: 950px) {
            .notification-summary {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 600px) {
            .notification-summary {
                grid-template-columns: 1fr;
            }

            .notification-hero {
                padding: 25px;
            }

            .notification-hero h1 {
                font-size: 23px;
            }

            .notification-panel {
                padding: 18px;
            }

            .notification-panel-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .notification-card {
                grid-template-columns: 42px 1fr;
                gap: 12px;
                padding: 16px;
            }

            .notification-icon {
                width: 42px;
                height: 42px;
                font-size: 20px;
            }

            .notification-status {
                grid-column: 2;
                justify-self: start;
            }
        }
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
        .dashboard-topbar .patient-brand-copy { min-width: 0; }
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

            <a href="visit_history.php" class="nav-link">
                <span>◷</span>
                Visit History
            </a>

            <a href="notifications.php" class="nav-link active">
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
                <div class="patient-brand-icon" aria-hidden="true"><span>♧</span></div>
                <div class="patient-brand-divider" aria-hidden="true"></div>
                <div class="patient-brand-copy">
                    <h2>Notifications</h2>
                    <p>Stay informed about your appointments and clinic updates.</p>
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

        <!-- Hero Section -->
        <section class="notification-hero">

            <span class="notification-hero-label">
                PATIENT PORTAL
            </span>

            <h1>My Notifications</h1>

            <p>
                Stay informed about your appointments and important
                updates from your clinic.
            </p>

        </section>

        <!-- Summary Cards -->
        <section class="notification-summary">

            <div class="notification-summary-card">

                <div class="summary-icon icon-total">♧</div>

                <div>
                    <p>Total Notifications</p>
                    <h2><?php echo $total_notifications; ?></h2>
                </div>

            </div>

            <div class="notification-summary-card">

                <div class="summary-icon icon-unread">●</div>

                <div>
                    <p>Unread Notifications</p>
                    <h2><?php echo $unread_count; ?></h2>
                </div>

            </div>

            <div class="notification-summary-card">

                <div class="summary-icon icon-read">✓</div>

                <div>
                    <p>Read Notifications</p>
                    <h2><?php echo $read_count; ?></h2>
                </div>

            </div>

        </section>

        <!-- Notification Records -->
        <section class="notification-panel">

            <div class="notification-panel-heading">

                <div>
                    <h2>Notification Centre</h2>
                    <p>
                        Your latest clinic updates and messages.
                    </p>
                </div>

                <div class="notification-panel-actions">
                    <span class="notification-count">
                        <?php echo $displayed_notifications; ?> Shown / <?php echo $total_notifications; ?> Total
                    </span>
                    <?php if ($unread_count > 0): ?>
                        <form method="POST" class="inline-notification-form">
                            <input type="hidden" name="action" value="mark_all_read">
                            <input type="hidden" name="filter" value="<?php echo htmlspecialchars($active_filter, ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="submit" class="notification-action-btn mark-all-btn">Mark All as Read</button>
                        </form>
                    <?php endif; ?>
                </div>

            </div>

            <div class="notification-filters" role="group" aria-label="Filter notifications">
                <a class="notification-filter <?php echo $active_filter === 'all' ? 'active' : ''; ?>" href="notifications.php?filter=all">All <span><?php echo $total_notifications; ?></span></a>
                <a class="notification-filter <?php echo $active_filter === 'unread' ? 'active' : ''; ?>" href="notifications.php?filter=unread">Unread <span><?php echo $unread_count; ?></span></a>
                <a class="notification-filter <?php echo $active_filter === 'read' ? 'active' : ''; ?>" href="notifications.php?filter=read">Read <span><?php echo $read_count; ?></span></a>
            </div>

            <?php if ($displayed_notifications > 0): ?>

                <div class="notification-list">

                    <?php foreach ($notifications as $notification): ?>

                        <?php
                        $is_unread = ((int)$notification['read_status'] === 0);

                        $type = $notification['notification_type'];

                        $icon = '♧';

                        if (stripos($type, 'appointment') !== false) {
                            $icon = '▣';
                        } elseif (stripos($type, 'queue') !== false) {
                            $icon = '☷';
                        } elseif (stripos($type, 'visit') !== false) {
                            $icon = '◷';
                        }
                        ?>

                        <article class="notification-card <?php echo $is_unread ? 'unread' : ''; ?>">

                            <div class="notification-icon">
                                <?php echo $icon; ?>
                            </div>

                            <div class="notification-content">

                                <span class="notification-type">
                                    <?php echo htmlspecialchars($type); ?>
                                </span>

                                <p class="notification-message">
                                    <?php
                                    echo nl2br(
                                        htmlspecialchars($notification['message'])
                                    );
                                    ?>
                                </p>

                                <div class="notification-meta">
                                    <span>◷</span>

                                    <span>
                                        <?php
                                        echo date(
                                            "d M Y, h:i A",
                                            strtotime($notification['sent_at'])
                                        );
                                        ?>
                                    </span>
                                </div>

                            </div>

                            <span class="notification-status <?php echo !$is_unread ? 'read' : ''; ?>">

                                <?php if ($is_unread): ?>
                                    ● Unread
                                <?php else: ?>
                                    ✓ Read
                                <?php endif; ?>

                            </span>

                            <div class="notification-card-actions">
                                <?php if ($is_unread): ?>
                                    <form method="POST" class="inline-notification-form">
                                        <input type="hidden" name="action" value="mark_read">
                                        <input type="hidden" name="notification_id" value="<?php echo (int)$notification['notification_id']; ?>">
                                        <input type="hidden" name="filter" value="<?php echo htmlspecialchars($active_filter, ENT_QUOTES, 'UTF-8'); ?>">
                                        <button type="submit" class="notification-action-btn mark-read-btn">Mark as Read</button>
                                    </form>
                                <?php endif; ?>
                                <form method="POST" class="inline-notification-form" onsubmit="return confirm('Are you sure you want to delete this notification?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="notification_id" value="<?php echo (int)$notification['notification_id']; ?>">
                                    <input type="hidden" name="filter" value="<?php echo htmlspecialchars($active_filter, ENT_QUOTES, 'UTF-8'); ?>">
                                    <button type="submit" class="notification-action-btn delete-notification-btn">Delete</button>
                                </form>
                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty-notification">

                    <div class="empty-notification-icon">
                        ♧
                    </div>

                    <h3><?php echo $active_filter === 'unread' ? 'No Unread Notifications' : ($active_filter === 'read' ? 'No Read Notifications' : 'No Notifications Yet'); ?></h3>

                    <p>
                        <?php if ($active_filter === 'all'): ?>
                            You do not have any notifications at the moment. Updates about your appointments and clinic activities will appear here.
                        <?php else: ?>
                            There are no notifications in this category right now. Select another filter to view your notifications.
                        <?php endif; ?>
                    </p>

                </div>

            <?php endif; ?>

        </section>

        <a href="dashboard.php" class="notification-back">
            ← Back to Dashboard
        </a>

        <footer class="dashboard-footer">
            <p>© 2026 MediTrack. All rights reserved.</p>
        </footer>

    </main>

</div>

</body>
</html>
