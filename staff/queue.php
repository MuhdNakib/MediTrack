
<?php
session_start();
require_once "../config/database.php";

// Check user access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Clinic Staff') {
    header("Location: ../login.php");
    exit;
}

$success = "";
$error = "";
$staffName = $_SESSION['full_name'] ?? 'Clinic Staff';

// Handle queue actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $queue_id = filter_input(INPUT_POST, "queue_id", FILTER_VALIDATE_INT);
    $action = $_POST["action"] ?? "";

    if (!$queue_id) {
        $error = "Invalid queue record.";
    } else {

        if ($action === "call") {

            // Update queue status and notify the patient in one transaction.
            $conn->begin_transaction();

            try {
                $check_stmt = $conn->prepare("
                    SELECT p.user_id, q.queue_number
                    FROM queue q
                    INNER JOIN appointment a ON q.appointment_id = a.appointment_id
                    INNER JOIN patient p ON a.patient_id = p.patient_id
                    WHERE q.queue_id = ?
                    AND q.queue_status = 'Waiting'
                    FOR UPDATE
                ");

                $check_stmt->bind_param("i", $queue_id);
                $check_stmt->execute();
                $patient_data = $check_stmt->get_result()->fetch_assoc();
                $check_stmt->close();

                if (!$patient_data) {
                    throw new Exception("Unable to call this patient. Please check the queue status.");
                }

                $stmt = $conn->prepare("
                    UPDATE queue
                    SET queue_status = 'Serving',
                        called_time = NOW()
                    WHERE queue_id = ?
                    AND queue_status = 'Waiting'
                ");

                $stmt->bind_param("i", $queue_id);
                $stmt->execute();

                if ($stmt->affected_rows !== 1) {
                    $stmt->close();
                    throw new Exception("Unable to update queue status.");
                }
                $stmt->close();

                $notification_message = "It is your turn. Please proceed to the clinic consultation area. Your queue number is " . $patient_data['queue_number'] . ".";
                $notification_type = "Queue";

                $notification_stmt = $conn->prepare("
                    INSERT INTO notification
                    (user_id, message, notification_type, sent_at, read_status)
                    VALUES (?, ?, ?, NOW(), 0)
                ");
                $notification_stmt->bind_param("iss", $patient_data['user_id'], $notification_message, $notification_type);
                $notification_stmt->execute();
                $notification_stmt->close();

                $conn->commit();
                $success = "Patient has been called successfully.";

            } catch (Throwable $e) {
                $conn->rollback();
                $error = $e->getMessage();
            }

        } elseif ($action === "complete") {

            $conn->begin_transaction();

            try {

                $check_stmt = $conn->prepare("
                    SELECT appointment_id
                    FROM queue
                    WHERE queue_id = ?
                    AND queue_status = 'Serving'
                    FOR UPDATE
                ");

                $check_stmt->bind_param("i", $queue_id);
                $check_stmt->execute();

                $queue_data = $check_stmt->get_result()->fetch_assoc();
                $check_stmt->close();

                if (!$queue_data) {
                    throw new Exception("Unable to complete this queue record.");
                }

                $appointment_id = $queue_data['appointment_id'];

                // Retrieve the patient account for the completion notification.
                $patient_stmt = $conn->prepare("
                    SELECT p.user_id
                    FROM appointment a
                    INNER JOIN patient p ON a.patient_id = p.patient_id
                    WHERE a.appointment_id = ?
                ");
                $patient_stmt->bind_param("i", $appointment_id);
                $patient_stmt->execute();
                $patient_data = $patient_stmt->get_result()->fetch_assoc();
                $patient_stmt->close();

                if (!$patient_data) {
                    throw new Exception("Patient record not found for this queue.");
                }

                // Update queue status
                $update_stmt = $conn->prepare("
                    UPDATE queue
                    SET queue_status = 'Completed',
                        completed_time = NOW()
                    WHERE queue_id = ?
                    AND queue_status = 'Serving'
                ");

                $update_stmt->bind_param("i", $queue_id);
                $update_stmt->execute();

                if ($update_stmt->affected_rows <= 0) {
                    throw new Exception("Unable to update queue status.");
                }

                $update_stmt->close();

                // Update appointment status
                $appointment_stmt = $conn->prepare("
                    UPDATE appointment
                    SET appointment_status = 'Completed'
                    WHERE appointment_id = ?
                ");

                $appointment_stmt->bind_param("i", $appointment_id);

                if (!$appointment_stmt->execute()) {
                    throw new Exception("Unable to update appointment status.");
                }

                $appointment_stmt->close();

                // Check existing visit history
                $history_check = $conn->prepare("
                    SELECT visit_id
                    FROM visit_history
                    WHERE appointment_id = ?
                ");

                $history_check->bind_param("i", $appointment_id);
                $history_check->execute();

                $history_exists = $history_check->get_result()->num_rows > 0;
                $history_check->close();

                // Insert visit history if not exists
                if (!$history_exists) {

                    $history_stmt = $conn->prepare("
                        INSERT INTO visit_history
                        (appointment_id, visit_date, visit_status)
                        VALUES (?, CURDATE(), 'Completed')
                    ");

                    $history_stmt->bind_param("i", $appointment_id);
                    $history_stmt->execute();
                    $history_stmt->close();
                }

                // Notify the patient that the consultation has been completed.
                $notification_message = "Your consultation has been completed. Thank you for visiting our clinic.";
                $notification_type = "Queue";

                $notification_stmt = $conn->prepare("
                    INSERT INTO notification
                    (user_id, message, notification_type, sent_at, read_status)
                    VALUES (?, ?, ?, NOW(), 0)
                ");
                $notification_stmt->bind_param("iss", $patient_data['user_id'], $notification_message, $notification_type);
                $notification_stmt->execute();
                $notification_stmt->close();

                $conn->commit();

                $success = "Patient queue completed and visit history recorded successfully.";

            } catch (Exception $e) {

                $conn->rollback();
                $error = $e->getMessage();
            }

        } else {
            $error = "Invalid action.";
        }
    }
}

// Get queue records
$sql = "
    SELECT
        q.queue_id,
        q.queue_number,
        q.queue_date,
        q.check_in_time,
        q.queue_status,
        q.called_time,
        q.completed_time,
        a.appointment_date,
        a.appointment_time,
        u.full_name AS patient_name,
        d.doctor_name
    FROM queue q
    INNER JOIN appointment a
        ON q.appointment_id = a.appointment_id
    INNER JOIN patient p
        ON a.patient_id = p.patient_id
    INNER JOIN user u
        ON p.user_id = u.user_id
    INNER JOIN doctor d
        ON a.doctor_id = d.doctor_id
    ORDER BY
        q.queue_date DESC,
        q.queue_number ASC
";

$result = $conn->query($sql);

if (!$result) {
    die("Unable to retrieve queue records: " . $conn->error);
}

// Queue statistics
$total_queue = 0;
$waiting_count = 0;
$serving_count = 0;
$completed_count = 0;

$count_sql = "
    SELECT
        COUNT(*) AS total,
        SUM(queue_status = 'Waiting') AS waiting,
        SUM(queue_status = 'Serving') AS serving,
        SUM(queue_status = 'Completed') AS completed
    FROM queue
";

$count_result = $conn->query($count_sql);

if ($count_result) {
    $counts = $count_result->fetch_assoc();

    $total_queue = (int)($counts['total'] ?? 0);
    $waiting_count = (int)($counts['waiting'] ?? 0);
    $serving_count = (int)($counts['serving'] ?? 0);
    $completed_count = (int)($counts['completed'] ?? 0);
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function staffInitial($name) {
    return strtoupper(substr($name, 0, 1));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>MediTrack | Queue Management</title>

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

/* SECTION HEADING */
.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 17px;
}

.section-heading h2 {
    font-size: 19px;
    color: #263956;
}

.section-heading p {
    color: #8995a8;
    font-size: 12px;
}

/* SUMMARY */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 30px;
}

.summary-card {
    background: white;
    border: 1px solid #edf0f6;
    border-radius: 16px;
    padding: 21px 19px;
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
    margin-bottom: 17px;
}

.card-label {
    color: #77849a;
    font-size: 11px;
    font-weight: 700;
}

.card-icon {
    width: 40px;
    height: 40px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.icon-blue {
    background: #e8f0ff;
    color: #3971d5;
}

.icon-orange {
    background: #fff0df;
    color: #e58a32;
}

.icon-purple {
    background: #f0eaff;
    color: #8757d8;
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

/* CONTENT PANEL */
.content-panel {
    background: white;
    border: 1px solid #edf0f6;
    border-radius: 17px;
    padding: 25px;
    box-shadow: 0 5px 20px rgba(30, 55, 95, 0.045);
}

.panel-heading {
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

/* MESSAGES */
.message {
    padding: 14px 17px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 13px;
    font-weight: 600;
}

.message.success {
    background: #e2f7ed;
    color: #19845b;
    border: 1px solid #c7ebd8;
}

.message.error {
    background: #ffe8e8;
    color: #b83232;
    border: 1px solid #f4cccc;
}

/* TABLE */
.queue-table-container {
    width: 100%;
    overflow-x: auto;
}

.queue-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.queue-table th {
    background: #f6f8fc;
    color: #64738b;
    padding: 15px 13px;
    text-align: left;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    border-bottom: 1px solid #e9edf4;
}

.queue-table td {
    padding: 16px 13px;
    font-size: 12px;
    color: #526078;
    border-bottom: 1px solid #f0f2f6;
}

.queue-table tbody tr {
    transition: 0.2s;
}

.queue-table tbody tr:hover {
    background: #f8faff;
}

/* QUEUE NUMBER */
.queue-number {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 48px;
    height: 40px;
    padding: 0 10px;
    background: #eaf1ff;
    color: #3268bd;
    border-radius: 11px;
    font-size: 17px;
    font-weight: 750;
}

.patient-name {
    color: #293c59 !important;
    font-weight: 650;
}

.doctor-name {
    font-weight: 600;
    color: #526078;
}

/* STATUS */
.status {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.status-waiting {
    background: #fff3d9;
    color: #a66b12;
}

.status-serving {
    background: #e6efff;
    color: #3868b3;
}

.status-completed {
    background: #e2f7ed;
    color: #19845b;
}

/* ACTIONS */
.action-form {
    display: inline-flex;
}

.action-button {
    border: none;
    padding: 10px 14px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 650;
    font-size: 11px;
    color: white;
    transition: 0.2s;
    white-space: nowrap;
}

.call-button {
    background: #3268bd;
}

.call-button:hover {
    background: #244987;
    transform: translateY(-2px);
}

.complete-button {
    background: #19845b;
}

.complete-button:hover {
    background: #26a574;
    transform: translateY(-2px);
}

.completed-label {
    color: #19845b;
    font-size: 11px;
    font-weight: 650;
}

/* EMPTY */
.empty-message {
    text-align: center;
    padding: 35px 15px !important;
    color: #929db0 !important;
    font-size: 13px !important;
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
        position: relative;
        top: auto;
        height: auto;
        align-self: stretch;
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

    .content-panel {
        padding: 18px;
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

.topbar-logout:hover {
    background: #193563;
    transform: translateY(-1px);
}

@media (max-width: 600px) {
    .topbar-actions { gap: 9px; }
    .topbar-logout { padding: 9px 11px; font-size: 12px; }
}


/* Queue management refinements */
.queue-tools{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 18px;padding:14px;background:#f7f9fd;border:1px solid #edf1f7;border-radius:13px}
.queue-search{display:flex;align-items:center;gap:9px;flex:1 1 280px;min-width:220px;background:#fff;border:1px solid #e3e9f2;border-radius:9px;padding:0 12px;color:#7890b1}
.queue-search span{font-size:21px;line-height:1}
.queue-search input{width:100%;min-width:0;height:42px;border:0;outline:0;color:#293c59;background:transparent;font:inherit;font-size:12px}
.queue-search:focus-within,.queue-filter select:focus{border-color:#6d96d9;box-shadow:0 0 0 3px rgba(50,104,189,.10)}
.queue-filter{display:flex;align-items:center;gap:9px}
.queue-filter label{color:#687991;font-size:11px;font-weight:700;white-space:nowrap}
.queue-filter select{height:42px;min-width:142px;padding:0 11px;border:1px solid #e3e9f2;border-radius:9px;background:#fff;color:#344967;font:inherit;font-size:12px;outline:0}
.queue-result-count{color:#8794a8;font-size:11px;font-weight:600;margin-left:auto}
.queue-table th{white-space:nowrap}
.queue-table td{vertical-align:middle}
.queue-table tbody tr:last-child td{border-bottom:0}
.queue-number{box-shadow:inset 0 0 0 1px rgba(50,104,189,.05)}
.patient-name{min-width:145px}
.action-button{min-width:112px}
.action-button:focus-visible,.nav-link:focus-visible,.topbar-logout:focus-visible{outline:3px solid rgba(70,130,220,.35);outline-offset:2px}
@media(max-width:750px){.queue-tools{align-items:stretch}.queue-search{flex-basis:100%}.queue-filter{justify-content:space-between}.queue-result-count{width:100%;margin-left:0}}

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

            <a href="queue.php" class="nav-link active">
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

        <header class="dashboard-topbar">

            <div class="staff-brand-heading">
                <div class="staff-brand-icon" aria-hidden="true">✚</div>
                <div class="staff-brand-divider" aria-hidden="true"></div>
                <div class="staff-brand-copy">
                    <h3>Queue Management</h3>
                    <p>Monitor patient flow, manage waiting queues, and track consultations.</p>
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
                        <?php echo e(staffInitial($staffName)); ?>
                    </div>
                    <div class="staff-profile-info">
                        <span class="staff-profile-name"><?php echo e($staffName); ?></span>
                        <span class="staff-profile-role">Clinic Staff</span>
                    </div>
                </div>

                <a href="logout.php" class="topbar-logout">
                    <span aria-hidden="true">⇥</span>
                    Logout
                </a>

            </div>

        </header>

        <!-- WELCOME -->
        <section class="welcome-section">

            <h1>Queue Management</h1>

            <p>
                Monitor patient queues, call waiting patients
                and manage the daily clinic serving process.
            </p>

        </section>

        <!-- QUEUE SUMMARY -->
        <div class="section-heading">
            <h2>Queue Overview</h2>
            <p>Live queue statistics</p>
        </div>

        <section class="summary-grid">

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">TOTAL QUEUE</span>
                    <div class="card-icon icon-blue">☷</div>
                </div>

                <div class="card-number">
                    <?php echo $total_queue; ?>
                </div>

                <p class="card-description">
                    All queue records
                </p>
            </div>

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">WAITING</span>
                    <div class="card-icon icon-orange">◷</div>
                </div>

                <div class="card-number">
                    <?php echo $waiting_count; ?>
                </div>

                <p class="card-description">
                    Patients waiting
                </p>
            </div>

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">NOW SERVING</span>
                    <div class="card-icon icon-purple">♙</div>
                </div>

                <div class="card-number">
                    <?php echo $serving_count; ?>
                </div>

                <p class="card-description">
                    Currently being served
                </p>
            </div>

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">COMPLETED</span>
                    <div class="card-icon icon-green">✓</div>
                </div>

                <div class="card-number">
                    <?php echo $completed_count; ?>
                </div>

                <p class="card-description">
                    Completed queue records
                </p>
            </div>

        </section>

        <!-- QUEUE RECORDS -->
        <section class="content-panel">

            <div class="panel-heading">

                <h2>Patient Queue Records</h2>

                <p>
                    View queue numbers and update patient queue status.
                </p>

            </div>

            <?php if ($success !== ""): ?>

                <div class="message success">
                    <?php echo e($success); ?>
                </div>

            <?php endif; ?>

            <?php if ($error !== ""): ?>

                <div class="message error">
                    <?php echo e($error); ?>
                </div>

            <?php endif; ?>

            <div class="queue-tools">
                <div class="queue-search">
                    <span aria-hidden="true">⌕</span>
                    <input type="search" id="queueSearch" placeholder="Search queue number, patient or doctor..." aria-label="Search queue records">
                </div>
                <div class="queue-filter">
                    <label for="queueStatusFilter">Queue status</label>
                    <select id="queueStatusFilter">
                        <option value="all">All statuses</option>
                        <option value="waiting">Waiting</option>
                        <option value="serving">Serving</option>
                        <option value="completed">Completed</option>
                    </select>
                </div>
                <div class="queue-result-count" id="queueResultCount" aria-live="polite">Showing all records</div>
            </div>

            <div class="queue-table-container">

                <table class="queue-table">

                    <thead>
                        <tr>
                            <th>Queue No.</th>
                            <th>Patient Name</th>
                            <th>Doctor</th>
                            <th>Date</th>
                            <th>Appointment Time</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($result->num_rows > 0): ?>

                        <?php while ($row = $result->fetch_assoc()): ?>

                            <?php
                                $status = $row['queue_status'];

                                $statusClass = 'status-waiting';

                                if ($status === 'Serving') {
                                    $statusClass = 'status-serving';
                                } elseif ($status === 'Completed') {
                                    $statusClass = 'status-completed';
                                }
                            ?>

                            <tr class="queue-record"
                                data-search="<?php echo e(strtolower($row['queue_number'] . ' ' . $row['patient_name'] . ' ' . $row['doctor_name'] . ' ' . $row['queue_date'])); ?>"
                                data-status="<?php echo e(strtolower($status)); ?>">
                                <td>
                                    <span class="queue-number">
                                        <?php echo e($row['queue_number']); ?>
                                    </span>
                                </td>

                                <td class="patient-name">
                                    <?php echo e($row['patient_name']); ?>
                                </td>

                                <td class="doctor-name">
                                    <?php echo e($row['doctor_name']); ?>
                                </td>

                                <td>
                                    <?php echo e($row['queue_date']); ?>
                                </td>

                                <td>
                                    <?php echo e(substr($row['appointment_time'], 0, 5)); ?>
                                </td>

                                <td>
                                    <span class="status <?php echo $statusClass; ?>">
                                        <?php echo e($status); ?>
                                    </span>
                                </td>

                                <td>

                                    <?php if ($status === 'Waiting'): ?>

                                        <form method="POST"
                                              class="action-form"
                                              onsubmit="return confirm('Call this patient now?');">

                                            <input type="hidden"
                                                   name="queue_id"
                                                   value="<?php echo e($row['queue_id']); ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="call">

                                            <button type="submit"
                                                    class="action-button call-button">
                                                Call Patient →
                                            </button>

                                        </form>

                                    <?php elseif ($status === 'Serving'): ?>

                                        <form method="POST"
                                              class="action-form"
                                              onsubmit="return confirm('Mark this patient queue as completed?');">

                                            <input type="hidden"
                                                   name="queue_id"
                                                   value="<?php echo e($row['queue_id']); ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="complete">

                                            <button type="submit"
                                                    class="action-button complete-button">
                                                Complete ✓
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <span class="completed-label">
                                            Completed ✓
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="empty-message">
                                No queue records available.
                            </td>
                        </tr>

                    <?php endif; ?>

                    <tr id="noQueueMatches" style="display:none;">
                            <td colspan="7" class="empty-message">No queue records match your search or selected status.</td>
                        </tr>
                    </tbody>

                </table>

            </div>

        </section>

        <footer class="dashboard-footer">
            © 2026 MediTrack. All rights reserved.
        </footer>

    </main>

</div>


<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('queueSearch');
    const statusFilter = document.getElementById('queueStatusFilter');
    const resultCount = document.getElementById('queueResultCount');
    const emptyRow = document.getElementById('noQueueMatches');
    const rows = Array.from(document.querySelectorAll('.queue-record'));

    function filterQueue() {
        const query = (searchInput.value || '').trim().toLowerCase();
        const selectedStatus = statusFilter.value;
        let visible = 0;

        rows.forEach(function (row) {
            const matchesSearch = (row.dataset.search || '').includes(query);
            const matchesStatus = selectedStatus === 'all' || row.dataset.status === selectedStatus;
            const show = matchesSearch && matchesStatus;
            row.style.display = show ? '' : 'none';
            if (show) visible++;
        });

        if (emptyRow) emptyRow.style.display = (rows.length > 0 && visible === 0) ? '' : 'none';
        if (resultCount) resultCount.textContent = 'Showing ' + visible + ' of ' + rows.length + ' records';
    }

    searchInput.addEventListener('input', filterQueue);
    statusFilter.addEventListener('change', filterQueue);
    filterQueue();
});
</script>

</body>
</html>
