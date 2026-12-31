
<?php
session_start();
require_once "../config/database.php";

// Check user access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Clinic Staff') {
    header("Location: ../login.php");
    exit;
}

$staff_name = $_SESSION['full_name'] ?? 'Clinic Staff';
$message = "";
$message_type = "";

// Approve or Reject Appointment
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $appointment_id = filter_input(INPUT_POST, 'appointment_id', FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';

    if ($appointment_id && in_array($action, ['Confirmed', 'Cancelled'], true)) {

        try {
            $conn->begin_transaction();

            // Retrieve appointment and lock its record
            $check_sql = "SELECT appointment_id, appointment_date, appointment_status
                          FROM APPOINTMENT
                          WHERE appointment_id = ?
                          FOR UPDATE";

            $check_stmt = $conn->prepare($check_sql);
            $check_stmt->bind_param("i", $appointment_id);
            $check_stmt->execute();

            $appointment = $check_stmt->get_result()->fetch_assoc();
            $check_stmt->close();

            if (!$appointment) {
                throw new Exception("Appointment record not found.");
            }

            if ($appointment['appointment_status'] !== 'Pending') {
                throw new Exception("This appointment has already been processed.");
            }

            // Get patient's user ID
            $patient_sql = "SELECT p.user_id
                            FROM APPOINTMENT a
                            INNER JOIN PATIENT p ON a.patient_id = p.patient_id
                            WHERE a.appointment_id = ?";

            $patient_stmt = $conn->prepare($patient_sql);
            $patient_stmt->bind_param("i", $appointment_id);
            $patient_stmt->execute();

            $patient_data = $patient_stmt->get_result()->fetch_assoc();
            $patient_stmt->close();

            if (!$patient_data) {
                throw new Exception("Patient record not found.");
            }

            // Update appointment status
            $update_sql = "UPDATE APPOINTMENT
                           SET appointment_status = ?
                           WHERE appointment_id = ?
                           AND appointment_status = 'Pending'";

            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("si", $action, $appointment_id);
            $update_stmt->execute();

            if ($update_stmt->affected_rows !== 1) {
                $update_stmt->close();
                throw new Exception("Unable to update appointment status.");
            }

            $update_stmt->close();

            $queue_number = null;

            // Generate queue record when appointment is confirmed
            if ($action === 'Confirmed') {

                // Check whether this appointment already has a queue record
                $queue_check_sql = "SELECT queue_id, queue_number
                                    FROM QUEUE
                                    WHERE appointment_id = ?
                                    LIMIT 1";

                $queue_check_stmt = $conn->prepare($queue_check_sql);
                $queue_check_stmt->bind_param("i", $appointment_id);
                $queue_check_stmt->execute();

                $existing_queue = $queue_check_stmt->get_result()->fetch_assoc();
                $queue_check_stmt->close();

                if ($existing_queue) {
                    $queue_number = (int)$existing_queue['queue_number'];

                } else {

                    $queue_date = $appointment['appointment_date'];

                    // Get the next queue number for this date
                    $number_sql = "SELECT COALESCE(MAX(queue_number), 0) AS last_number
                                   FROM QUEUE
                                   WHERE queue_date = ?
                                   FOR UPDATE";

                    $number_stmt = $conn->prepare($number_sql);
                    $number_stmt->bind_param("s", $queue_date);
                    $number_stmt->execute();

                    $number_result = $number_stmt->get_result()->fetch_assoc();
                    $number_stmt->close();

                    $queue_number = (int)$number_result['last_number'] + 1;

                    // Insert queue record
                    $insert_sql = "INSERT INTO QUEUE
                                   (appointment_id, queue_date, queue_number,
                                    check_in_time, queue_status)
                                   VALUES (?, ?, ?, NOW(), 'Waiting')";

                    $insert_stmt = $conn->prepare($insert_sql);
                    $insert_stmt->bind_param(
                        "isi",
                        $appointment_id,
                        $queue_date,
                        $queue_number
                    );

                    $insert_stmt->execute();
                    $insert_stmt->close();
                }
            }

            // Create notification for the patient
            if ($action === 'Confirmed') {
                $notification_message = "Your appointment has been confirmed successfully. Your queue number is " . $queue_number . ".";
            } else {
                $notification_message = "Your appointment has been cancelled.";
            }

            $notification_type = "Appointment";

            $notification_sql = "INSERT INTO NOTIFICATION
                                 (user_id, message, notification_type, sent_at, read_status)
                                 VALUES (?, ?, ?, NOW(), 0)";

            $notification_stmt = $conn->prepare($notification_sql);
            $notification_stmt->bind_param(
                "iss",
                $patient_data['user_id'],
                $notification_message,
                $notification_type
            );

            $notification_stmt->execute();
            $notification_stmt->close();

            // Commit all changes
            $conn->commit();

            if ($action === 'Confirmed') {
                $message = "Appointment confirmed successfully. Queue number: " . $queue_number;
            } else {
                $message = "Appointment successfully cancelled.";
            }

            $message_type = "success";

        } catch (Throwable $e) {

            $conn->rollback();

            $message = "Unable to process appointment: " . $e->getMessage();
            $message_type = "error";
        }

    } else {
        $message = "Invalid appointment request.";
        $message_type = "error";
    }
}

// Retrieve appointments
$sql = "SELECT
            a.appointment_id,
            a.appointment_date,
            a.appointment_time,
            a.appointment_status,
            a.created_at,
            p.patient_id,
            u.full_name AS patient_name,
            u.email AS patient_email,
            u.phone_number AS patient_phone,
            d.doctor_name,
            d.specialization
        FROM APPOINTMENT a
        INNER JOIN PATIENT p ON a.patient_id = p.patient_id
        INNER JOIN USER u ON p.user_id = u.user_id
        INNER JOIN DOCTOR d ON a.doctor_id = d.doctor_id
        ORDER BY a.appointment_date DESC, a.appointment_time DESC";

$result = $conn->query($sql);

// Dashboard statistics
$total_appointments = 0;
$pending_count = 0;
$confirmed_count = 0;
$cancelled_count = 0;
$completed_count = 0;

$count_sql = "SELECT
                COUNT(*) AS total,
                SUM(appointment_status = 'Pending') AS pending,
                SUM(appointment_status = 'Confirmed') AS confirmed,
                SUM(appointment_status = 'Cancelled') AS cancelled,
                SUM(appointment_status = 'Completed') AS completed
              FROM APPOINTMENT";

$count_result = $conn->query($count_sql);

if ($count_result) {
    $counts = $count_result->fetch_assoc();

    $total_appointments = (int)($counts['total'] ?? 0);
    $pending_count = (int)($counts['pending'] ?? 0);
    $confirmed_count = (int)($counts['confirmed'] ?? 0);
    $cancelled_count = (int)($counts['cancelled'] ?? 0);
    $completed_count = (int)($counts['completed'] ?? 0);
}

function appointmentInitial($name) {
    return strtoupper(substr($name, 0, 1));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>MediTrack | Appointment Management</title>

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

/* SUMMARY CARDS */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 30px;
}

.summary-card {
    background: white;
    border: 1px solid #edf0f6;
    border-radius: 16px;
    padding: 20px 17px;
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
    gap: 5px;
    margin-bottom: 17px;
}

.card-label {
    color: #77849a;
    font-size: 10px;
    font-weight: 700;
    line-height: 1.5;
}

.card-icon {
    width: 37px;
    height: 37px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
    flex-shrink: 0;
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

.icon-red {
    background: #ffe8e8;
    color: #dc5555;
}

.icon-purple {
    background: #f0eaff;
    color: #8757d8;
}

.card-number {
    font-size: 29px;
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
    margin-bottom: 20px;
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
.appointment-table-container {
    width: 100%;
    overflow-x: auto;
}

.appointment-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
}

.appointment-table th {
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

.appointment-table td {
    padding: 16px 13px;
    font-size: 12px;
    color: #526078;
    border-bottom: 1px solid #f0f2f6;
}

.appointment-table tbody tr {
    transition: 0.2s;
}

.appointment-table tbody tr:hover {
    background: #f8faff;
}

.appointment-id {
    font-weight: 700;
    color: #3268bd !important;
}

.patient-name {
    font-weight: 650;
    color: #293c59 !important;
}

.doctor-name {
    font-weight: 600;
    color: #526078;
}

.doctor-specialization {
    display: block;
    color: #9aa5b5;
    font-size: 10px;
    margin-top: 4px;
}

/* Patient profile cards in appointment records */
.patient-profile-card{
    display:flex;
    align-items:center;
    gap:11px;
    min-width:210px;
    padding:9px 11px;
    background:#f8faff;
    border:1px solid #e8eef8;
    border-radius:12px;
}
.patient-profile-avatar{
    width:39px;
    height:39px;
    min-width:39px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:50%;
    background:linear-gradient(145deg,#e5efff,#d5e5ff);
    color:#285da8;
    font-size:15px;
    font-weight:800;
}
.patient-profile-details{min-width:0;display:flex;flex-direction:column;gap:4px}
.patient-profile-name{
    color:#293c59;
    font-size:12px;
    font-weight:750;
    line-height:1.25;
}
.patient-profile-contact{
    color:#8996aa;
    font-size:10px;
    line-height:1.35;
    overflow-wrap:anywhere;
}
.patient-profile-contact span{display:block}

/* STATUS */
.status {
    display: inline-block;
    padding: 7px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.status-pending {
    background: #fff3d9;
    color: #a66b12;
}

.status-confirmed {
    background: #e2f7ed;
    color: #19845b;
}

.status-cancelled {
    background: #ffe8e8;
    color: #c04444;
}

.status-completed {
    background: #e6efff;
    color: #3868b3;
}

/* ACTION BUTTONS */
.action-form {
    display: flex;
    gap: 7px;
    align-items: center;
}

.approve-btn,
.reject-btn {
    padding: 9px 12px;
    border: none;
    border-radius: 8px;
    color: white;
    font-size: 11px;
    font-weight: 650;
    cursor: pointer;
    transition: 0.2s;
}

.approve-btn {
    background: #19845b;
}

.approve-btn:hover {
    background: #26a574;
    transform: translateY(-2px);
}

.reject-btn {
    background: #dc5555;
}

.reject-btn:hover {
    background: #c53d3d;
    transform: translateY(-2px);
}

.processed-label {
    color: #a0aaba;
    font-size: 12px;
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
@media (max-width: 1250px) {
    .summary-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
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

    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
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
    color: #ffffff;
    transform: translateY(-1px);
}

@media (max-width: 600px) {
    .staff-topbar-actions { gap: 9px; }
    .staff-topbar-logout { padding: 9px 11px; font-size: 12px; }
}


/* Appointment management refinements */
.appointment-tools{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 18px;padding:14px;background:#f7f9fd;border:1px solid #edf1f7;border-radius:13px}
.appointment-search{display:flex;align-items:center;gap:9px;flex:1 1 280px;min-width:220px;background:#fff;border:1px solid #e3e9f2;border-radius:9px;padding:0 12px;color:#7890b1}
.appointment-search span{font-size:21px;line-height:1}
.appointment-search input{width:100%;min-width:0;height:42px;border:0;outline:0;color:#293c59;background:transparent;font:inherit;font-size:12px}
.appointment-search:focus-within,.appointment-filter select:focus{border-color:#6d96d9;box-shadow:0 0 0 3px rgba(50,104,189,.10)}
.appointment-filter{display:flex;align-items:center;gap:9px}
.appointment-filter label{color:#687991;font-size:11px;font-weight:700;white-space:nowrap}
.appointment-filter select{height:42px;min-width:142px;padding:0 11px;border:1px solid #e3e9f2;border-radius:9px;background:#fff;color:#344967;font:inherit;font-size:12px;outline:0}
.appointment-result-count{color:#8794a8;font-size:11px;font-weight:600;margin-left:auto}
.appointment-table th{white-space:nowrap}
.appointment-table td{vertical-align:middle}
.appointment-table tbody tr:last-child td{border-bottom:0}
.appointment-id{white-space:nowrap}
.patient-name{min-width:145px}
.doctor-name{display:block}
.status{letter-spacing:.15px}
.approve-btn,.reject-btn{min-width:68px}
.approve-btn:focus-visible,.reject-btn:focus-visible,.nav-link:focus-visible,.staff-topbar-logout:focus-visible{outline:3px solid rgba(70,130,220,.35);outline-offset:2px}
@media(max-width:750px){.appointment-tools{align-items:stretch}.appointment-search{flex-basis:100%}.appointment-filter{justify-content:space-between}.appointment-result-count{width:100%;margin-left:0}}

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

            <a href="appointments.php" class="nav-link active">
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

        <header class="dashboard-topbar">

            <div class="staff-brand-heading">
                <div class="staff-brand-icon" aria-hidden="true">✚</div>
                <div class="staff-brand-divider" aria-hidden="true"></div>
                <div class="staff-brand-copy">
                    <h3>Manage Appointments</h3>
                    <p>Review bookings, manage requests, and track appointment status.</p>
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
                        <?php echo htmlspecialchars(appointmentInitial($staff_name)); ?>
                    </div>

                    <div class="staff-profile-info">
                        <span class="staff-profile-name">
                            <?php echo htmlspecialchars($staff_name); ?>
                        </span>
                        <span class="staff-profile-role">Clinic Staff</span>
                    </div>

                </div>

                <a href="logout.php" class="staff-topbar-logout">
                    <span aria-hidden="true">⇥</span>
                    Logout
                </a>

            </div>

        </header>

        <!-- WELCOME -->
        <section class="welcome-section">

            <h1>Appointment Management</h1>

            <p>
                Review patient appointment requests, manage bookings
                and keep track of appointment status.
            </p>

        </section>

        <!-- SUMMARY -->
        <div class="section-heading">
            <h2>Appointment Overview</h2>
            <p>Live appointment statistics</p>
        </div>

        <section class="summary-grid">

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">TOTAL APPOINTMENTS</span>
                    <div class="card-icon icon-blue">▤</div>
                </div>
                <div class="card-number">
                    <?php echo $total_appointments; ?>
                </div>
                <p class="card-description">All appointment records</p>
            </div>

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">PENDING</span>
                    <div class="card-icon icon-orange">◷</div>
                </div>
                <div class="card-number">
                    <?php echo $pending_count; ?>
                </div>
                <p class="card-description">Awaiting staff approval</p>
            </div>

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">CONFIRMED</span>
                    <div class="card-icon icon-green">✓</div>
                </div>
                <div class="card-number">
                    <?php echo $confirmed_count; ?>
                </div>
                <p class="card-description">Approved appointments</p>
            </div>

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">CANCELLED</span>
                    <div class="card-icon icon-red">×</div>
                </div>
                <div class="card-number">
                    <?php echo $cancelled_count; ?>
                </div>
                <p class="card-description">Cancelled appointments</p>
            </div>

            <div class="summary-card">
                <div class="card-top">
                    <span class="card-label">COMPLETED</span>
                    <div class="card-icon icon-purple">★</div>
                </div>
                <div class="card-number">
                    <?php echo $completed_count; ?>
                </div>
                <p class="card-description">Completed appointments</p>
            </div>

        </section>

        <!-- APPOINTMENT RECORDS -->
        <section class="content-panel">

            <div class="panel-heading">
                <h2>Appointment Records</h2>
                <p>
                    Review appointment details and approve or reject pending requests.
                </p>
            </div>

            <?php if ($message !== ""): ?>

                <div class="message <?php echo htmlspecialchars($message_type); ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>

            <?php endif; ?>

            <div class="appointment-tools">
                <div class="appointment-search">
                    <span aria-hidden="true">⌕</span>
                    <input type="search" id="appointmentSearch" placeholder="Search patient, doctor or appointment ID..." aria-label="Search appointment records">
                </div>
                <div class="appointment-filter">
                    <label for="statusFilter">Filter status</label>
                    <select id="statusFilter">
                        <option value="all">All statuses</option>
                        <option value="pending">Pending</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="cancelled">Cancelled</option>
                        <option value="completed">Completed</option>
                    </select>
                </div>
                <div class="appointment-result-count" id="appointmentResultCount" aria-live="polite">Showing all records</div>
            </div>

            <div class="appointment-table-container">

                <table class="appointment-table">

                    <thead>
                        <tr>
                            <th>Appointment ID</th>
                            <th>Patient</th>
                            <th>Doctor</th>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($result && $result->num_rows > 0): ?>

                        <?php while ($appointment = $result->fetch_assoc()): ?>

                            <tr class="appointment-row"
                                data-search="<?php echo htmlspecialchars(strtolower($appointment['appointment_id'] . ' ' . $appointment['patient_name'] . ' ' . $appointment['doctor_name'] . ' ' . $appointment['specialization'] . ' ' . $appointment['appointment_date']), ENT_QUOTES); ?>"
                                data-status="<?php echo htmlspecialchars(strtolower($appointment['appointment_status']), ENT_QUOTES); ?>">
                                <td class="appointment-id">
                                    #<?php echo (int)$appointment['appointment_id']; ?>
                                </td>

                                <td class="patient-name">
                                    <div class="patient-profile-card">
                                        <div class="patient-profile-avatar" aria-hidden="true">
                                            <?php echo htmlspecialchars(appointmentInitial($appointment['patient_name'])); ?>
                                        </div>
                                        <div class="patient-profile-details">
                                            <span class="patient-profile-name">
                                                <?php echo htmlspecialchars($appointment['patient_name']); ?>
                                            </span>
                                            <span class="patient-profile-contact">
                                                <span><?php echo htmlspecialchars($appointment['patient_email']); ?></span>
                                                <span><?php echo htmlspecialchars($appointment['patient_phone'] ?: 'Phone not provided'); ?></span>
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <span class="doctor-name">
                                        <?php echo htmlspecialchars($appointment['doctor_name']); ?>
                                    </span>

                                    <span class="doctor-specialization">
                                        <?php echo htmlspecialchars($appointment['specialization']); ?>
                                    </span>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($appointment['appointment_date']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars(substr($appointment['appointment_time'], 0, 5)); ?>
                                </td>

                                <td>
                                    <span class="status status-<?php echo strtolower(htmlspecialchars($appointment['appointment_status'])); ?>">
                                        <?php echo htmlspecialchars($appointment['appointment_status']); ?>
                                    </span>
                                </td>

                                <td>

                                    <?php if ($appointment['appointment_status'] === 'Pending'): ?>

                                        <form method="POST"
                                              class="action-form"
                                              onsubmit="return confirm('Are you sure you want to update this appointment?');">

                                            <input type="hidden"
                                                   name="appointment_id"
                                                   value="<?php echo (int)$appointment['appointment_id']; ?>">

                                            <button type="submit"
                                                    name="action"
                                                    value="Confirmed"
                                                    class="approve-btn">
                                                Approve
                                            </button>

                                            <button type="submit"
                                                    name="action"
                                                    value="Cancelled"
                                                    class="reject-btn">
                                                Reject
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <span class="processed-label">
                                            Processed
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="empty-message">
                                No appointment records available.
                            </td>
                        </tr>

                    <?php endif; ?>

                    <tr id="noFilteredResults" style="display:none;">
                            <td colspan="7" class="empty-message">No appointments match your search or selected status.</td>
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
    const searchInput = document.getElementById('appointmentSearch');
    const statusFilter = document.getElementById('statusFilter');
    const resultCount = document.getElementById('appointmentResultCount');
    const emptyRow = document.getElementById('noFilteredResults');
    const rows = Array.from(document.querySelectorAll('.appointment-row'));

    function filterAppointments() {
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

    searchInput.addEventListener('input', filterAppointments);
    statusFilter.addEventListener('change', filterAppointments);
    filterAppointments();
});
</script>

</body>
</html>
