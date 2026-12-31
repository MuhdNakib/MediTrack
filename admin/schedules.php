
<?php
session_start();
require_once '../config/database.php';

// Admin access only
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Admin') {
    header("Location: ../login.php");
    exit;
}

$message = "";
$error = "";

// Handle automatic weekday schedule generation (Monday-Friday).
// Generate the standard clinic slots for one selected doctor or all active doctors.
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_schedule'])) {

    $doctor_selection = $_POST['doctor_id'] ?? '';
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';

    if ($doctor_selection === '' || empty($start_date) || empty($end_date)) {
        $error = "Please select a doctor and complete the date range.";
    } elseif ($start_date > $end_date) {
        $error = "The end date must be on or after the start date.";
    } else {
        // Five daily slots. The 1:00 PM-2:00 PM lunch break is excluded.
        $slots = [
            ['08:00:00', '10:00:00'],
            ['10:00:00', '12:00:00'],
            ['12:00:00', '13:00:00'],
            ['14:00:00', '16:00:00'],
            ['16:00:00', '18:00:00']
        ];

        $doctor_ids = [];

        if ($doctor_selection === 'all') {
            $activeDoctors = $conn->query(
                "SELECT doctor_id FROM doctor
                 WHERE doctor_status = 'Active'
                 ORDER BY doctor_id ASC"
            );

            if ($activeDoctors) {
                while ($activeDoctor = $activeDoctors->fetch_assoc()) {
                    $doctor_ids[] = (int) $activeDoctor['doctor_id'];
                }
            }
        } else {
            $selectedDoctorId = (int) $doctor_selection;
            $check = $conn->prepare(
                "SELECT doctor_id FROM doctor
                 WHERE doctor_id = ? AND doctor_status = 'Active'"
            );
            $check->bind_param("i", $selectedDoctorId);
            $check->execute();
            $doctor_exists = $check->get_result()->num_rows > 0;
            $check->close();

            if ($doctor_exists) {
                $doctor_ids[] = $selectedDoctorId;
            }
        }

        if (empty($doctor_ids)) {
            $error = "Please select at least one active doctor.";
        } else {
            $inserted = 0;
            $skipped = 0;

            $overlapCheck = $conn->prepare(
                "SELECT schedule_id
                 FROM doctor_schedule
                 WHERE doctor_id = ?
                   AND available_date = ?
                   AND start_time < ?
                   AND end_time > ?
                 LIMIT 1"
            );

            $insert = $conn->prepare(
                "INSERT INTO doctor_schedule
                 (doctor_id, available_date, start_time, end_time, schedule_status)
                 VALUES (?, ?, ?, ?, 'Available')"
            );

            foreach ($doctor_ids as $doctor_id) {
                $currentDate = new DateTime($start_date);
                $lastDate = new DateTime($end_date);

                while ($currentDate <= $lastDate) {
                    // N: 1=Monday ... 7=Sunday. Generate weekdays only.
                    if ((int) $currentDate->format('N') <= 5) {
                        $dateValue = $currentDate->format('Y-m-d');

                        foreach ($slots as $slot) {
                            [$slotStart, $slotEnd] = $slot;

                            // Skip any existing schedule (Available or Unavailable) that overlaps this time.
                            // This prevents duplicate/overlapping slots and respects manually blocked times.
                            $overlapCheck->bind_param(
                                "isss",
                                $doctor_id,
                                $dateValue,
                                $slotEnd,
                                $slotStart
                            );
                            $overlapCheck->execute();
                            $hasOverlap = $overlapCheck->get_result()->num_rows > 0;

                            if ($hasOverlap) {
                                $skipped++;
                                continue;
                            }

                            $insert->bind_param(
                                "isss",
                                $doctor_id,
                                $dateValue,
                                $slotStart,
                                $slotEnd
                            );

                            if ($insert->execute()) {
                                $inserted++;
                            } else {
                                $skipped++;
                            }
                        }
                    }

                    $currentDate->modify('+1 day');
                }
            }

            $overlapCheck->close();
            $insert->close();

            if ($inserted > 0) {
                $doctorLabel = count($doctor_ids) === 1 ? "selected doctor" : "all active doctors";
                $message = $inserted . " weekday appointment slot(s) created successfully for " . $doctorLabel . ".";
                if ($skipped > 0) {
                    $message .= " " . $skipped . " slot(s) skipped because an existing schedule already overlaps.";
                }
            } else {
                $error = "No new slots were created. Existing available schedules may already cover the selected dates.";
            }
        }
    }
}

// Handle Edit Schedule
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['edit_schedule'])) {

    $schedule_id = (int) $_POST['schedule_id'];
    $doctor_id = (int) $_POST['doctor_id'];
    $available_date = $_POST['available_date'];
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];

    // Only the five standard clinic slots can be saved through Edit.
    $allowedSlots = [
        ['08:00', '10:00'],
        ['10:00', '12:00'],
        ['12:00', '13:00'],
        ['14:00', '16:00'],
        ['16:00', '18:00']
    ];
    $validSlot = false;
    foreach ($allowedSlots as [$allowedStart, $allowedEnd]) {
        if (substr($start_time, 0, 5) === $allowedStart && substr($end_time, 0, 5) === $allowedEnd) {
            $validSlot = true;
            break;
        }
    }

    $dateObject = DateTime::createFromFormat('Y-m-d', $available_date);
    $validWeekday = $dateObject && $dateObject->format('Y-m-d') === $available_date
        && (int) $dateObject->format('N') <= 5;

    if (!$validWeekday) {
        $error = "Schedules can only be set from Monday to Friday.";
    } elseif (!$validSlot) {
        $error = "Please use one of the standard clinic slots: 8-10 AM, 10 AM-12 PM, 12-1 PM, 2-4 PM or 4-6 PM.";
    } else {
        $overlapCheck = $conn->prepare(
            "SELECT schedule_id FROM doctor_schedule
             WHERE doctor_id = ? AND available_date = ? AND schedule_id <> ?
               AND start_time < ? AND end_time > ? LIMIT 1"
        );
        $checkStart = $end_time;
        $checkEnd = $start_time;
        $overlapCheck->bind_param("isiss", $doctor_id, $available_date, $schedule_id, $checkStart, $checkEnd);
        $overlapCheck->execute();
        $hasOverlap = $overlapCheck->get_result()->num_rows > 0;
        $overlapCheck->close();

        if ($hasOverlap) {
            $error = "This doctor already has another schedule overlapping that time.";
        } else {
            $stmt = $conn->prepare(
                "UPDATE doctor_schedule
                 SET doctor_id = ?, available_date = ?,
                     start_time = ?, end_time = ?
                 WHERE schedule_id = ?"
            );

            $stmt->bind_param(
                "isssi",
                $doctor_id,
                $available_date,
                $start_time,
                $end_time,
                $schedule_id
            );

            if ($stmt->execute()) {
                $message = "Doctor schedule updated successfully.";
            } else {
                $error = "Unable to update schedule: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}

// Handle Activate / Deactivate
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['change_status'])) {

    $schedule_id = (int) $_POST['schedule_id'];
    $new_status = $_POST['new_status'];

    if (in_array($new_status, ['Available', 'Unavailable'], true)) {

        $stmt = $conn->prepare(
            "UPDATE doctor_schedule
             SET schedule_status = ?
             WHERE schedule_id = ?"
        );

        $stmt->bind_param("si", $new_status, $schedule_id);

        if ($stmt->execute()) {
            $message = "Schedule status updated successfully.";
        } else {
            $error = "Unable to update schedule status.";
        }

        $stmt->close();
    }
}

// Get active doctors for dropdown
$doctors = $conn->query(
    "SELECT doctor_id, doctor_name
     FROM doctor
     WHERE doctor_status = 'Active'
     ORDER BY doctor_name ASC"
);

// Get schedule to edit
$edit_schedule = null;

if (isset($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];

    $stmt = $conn->prepare(
        "SELECT * FROM doctor_schedule WHERE schedule_id = ?"
    );
    $stmt->bind_param("i", $edit_id);
    $stmt->execute();
    $edit_schedule = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Get all schedules
$schedules = $conn->query(
    "SELECT ds.*, d.doctor_name
     FROM doctor_schedule ds
     INNER JOIN doctor d ON ds.doctor_id = d.doctor_id
     ORDER BY ds.available_date DESC, ds.start_time ASC"
);

// Summary statistics for the schedule overview.
$scheduleStats = ['total' => 0, 'available' => 0, 'unavailable' => 0];
$statsResult = $conn->query(
    "SELECT COUNT(*) AS total,
            SUM(schedule_status = 'Available') AS available,
            SUM(schedule_status = 'Unavailable') AS unavailable
     FROM doctor_schedule"
);
if ($statsResult) {
    $statsRow = $statsResult->fetch_assoc();
    $scheduleStats['total'] = (int) ($statsRow['total'] ?? 0);
    $scheduleStats['available'] = (int) ($statsRow['available'] ?? 0);
    $scheduleStats['unavailable'] = (int) ($statsRow['unavailable'] ?? 0);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MediTrack - Doctor Schedules</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .schedule-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        .schedule-table th,
        .schedule-table td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }

        .schedule-table th {
            background: #f3f5fb;
            color: #243f75;
        }

        .schedule-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .available {
            background: #d1fae5;
            color: #065f46;
        }

        .unavailable {
            background: #fee2e2;
            color: #991b1b;
        }

        .schedule-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 15px;
        }

        .schedule-form label {
            display: block;
            font-weight: 600;
            margin-bottom: 7px;
        }

        .schedule-form input,
        .schedule-form select {
            width: 100%;
            padding: 11px;
            border: 1px solid #ddd;
            border-radius: 7px;
        }

        .schedule-form button {
            grid-column: 1 / -1;
            justify-self: start;
        }

        .action-form {
            display: inline-block;
            margin: 2px;
        }

        .success-message {
            color: #087443;
            margin-bottom: 15px;
        }

        .error-message {
            color: #b91c1c;
            margin-bottom: 15px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        @media(max-width: 700px) {
            .schedule-form {
                grid-template-columns: 1fr;
            }
        }

        /* Admin Portal branded heading — top-left only */
        .schedule-management-page .dashboard-topbar .admin-brand-heading {
            display: flex;
            align-items: center;
            gap: 17px;
            min-width: 0;
        }
        .schedule-management-page .dashboard-topbar .admin-brand-icon {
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
        .schedule-management-page .dashboard-topbar .admin-brand-divider {
            width: 2px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 2px;
            background: #c8d8ef;
        }
        .schedule-management-page .dashboard-topbar .admin-brand-copy { min-width: 0; }
        .schedule-management-page .dashboard-topbar .admin-brand-copy h2 {
            margin: 0 0 5px;
            color: #183b70;
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.55px;
            line-height: 1.2;
        }
        .schedule-management-page .dashboard-topbar .admin-brand-copy p {
            margin: 0;
            color: #62748f;
            font-size: 12px;
            line-height: 1.45;
        }
        .schedule-management-page .dashboard-topbar .admin-brand-decoration {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-left: 8px;
            color: #8ab5f0;
            opacity: .9;
            font-size: 28px;
            line-height: 1;
        }
        .schedule-management-page .dashboard-topbar .admin-brand-pulse {
            font-size: 38px;
            font-weight: 400;
            transform: scaleX(1.25);
        }
        @media (max-width: 900px) {
            .schedule-management-page .dashboard-topbar .admin-brand-decoration { display: none; }
        }
        @media (max-width: 650px) {
            .schedule-management-page .dashboard-topbar .admin-brand-heading { gap: 10px; }
            .schedule-management-page .dashboard-topbar .admin-brand-icon {
                width: 46px;
                height: 46px;
                min-width: 46px;
                border-radius: 13px;
                font-size: 23px;
            }
            .schedule-management-page .dashboard-topbar .admin-brand-divider { height: 40px; }
            .schedule-management-page .dashboard-topbar .admin-brand-copy h2 { font-size: 18px; }
            .schedule-management-page .dashboard-topbar .admin-brand-copy p { font-size: 11px; }
        }
    </style>

    <style>
        /* Doctor Schedules redesign: content area only. Sidebar remains unchanged. */
        .schedule-management-page .dashboard-topbar {
            margin-bottom: 26px;
            align-items: center;
        }
        .schedule-management-page .dashboard-topbar h2 {
            color: #183b70;
            font-size: 28px;
            font-weight: 750;
            letter-spacing: -.6px;
            margin-bottom: 7px;
        }
        .schedule-management-page .dashboard-topbar p {
            color: #718096;
            font-size: 14px;
        }
        .schedule-management-page .patient-profile {
            background: #fff;
            border: 1px solid #e7edf6;
            border-radius: 14px;
            padding: 10px 16px;
            box-shadow: 0 5px 18px rgba(24,59,112,.05);
        }
        .schedule-management-page .topbar-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 14px;
            flex-shrink: 0;
        }
        .schedule-management-page .topbar-logout {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 11px 16px;
            border-radius: 9px;
            background: #244783;
            color: #fff !important;
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
            transition: background .2s ease, transform .2s ease;
        }
        .schedule-management-page .topbar-logout:hover {
            background: #193563;
            transform: translateY(-1px);
        }
        @media (max-width: 600px) {
            .schedule-management-page .topbar-actions { gap: 9px; }
            .schedule-management-page .topbar-logout { padding: 9px 11px; font-size: 12px; }
        }
        .schedule-management-page .dashboard-panel {
            background: #fff;
            border: 1px solid #e8edf5;
            border-radius: 18px;
            padding: 26px 28px;
            margin-bottom: 24px;
            box-shadow: 0 8px 28px rgba(31,55,90,.055);
        }
        .schedule-management-page .dashboard-panel h3 {
            color: #203b63;
            font-size: 20px;
            font-weight: 750;
            letter-spacing: -.25px;
            margin: 0 0 22px;
        }
        .schedule-management-page .schedule-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px 22px;
        }
        .schedule-management-page .schedule-form label {
            display: block;
            color: #34445c;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 8px;
        }
        .schedule-management-page .schedule-form input,
        .schedule-management-page .schedule-form select {
            width: 100%;
            min-height: 48px;
            box-sizing: border-box;
            padding: 11px 14px;
            border: 1px solid #dce4ef;
            border-radius: 10px;
            background: #fbfcfe;
            color: #26364d;
            font-size: 14px;
            outline: none;
            transition: border-color .2s, box-shadow .2s, background .2s;
        }
        .schedule-management-page .schedule-form input:focus,
        .schedule-management-page .schedule-form select:focus {
            border-color: #315f9f;
            background: #fff;
            box-shadow: 0 0 0 3px rgba(49,95,159,.12);
        }
        .schedule-management-page .schedule-form button {
            grid-column: 1 / -1;
            justify-self: start;
            min-height: 44px;
            padding: 0 20px;
            border: 0;
            border-radius: 10px;
            background: #24477f;
            color: #fff;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: background .2s, transform .2s, box-shadow .2s;
        }
        .schedule-management-page .schedule-form button:hover {
            background: #183762;
            box-shadow: 0 6px 14px rgba(36,71,127,.18);
            transform: translateY(-1px);
        }
        .schedule-management-page .schedule-form > a {
            align-self: center;
            justify-self: start;
            color: #52647d;
            font-size: 13px;
            font-weight: 650;
            text-decoration: none;
        }
        .schedule-management-page .schedule-form > a:hover {
            color: #24477f;
            text-decoration: underline;
        }
        .schedule-management-page .success-message,
        .schedule-management-page .error-message {
            padding: 13px 16px;
            margin: 0 0 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
        }
        .schedule-management-page .success-message {
            color: #18794e;
            background: #ecfdf3;
            border: 1px solid #b7ebc9;
        }
        .schedule-management-page .error-message {
            color: #b42318;
            background: #fff1f0;
            border: 1px solid #ffd5d2;
        }
        .schedule-management-page .table-wrapper {
            border: 1px solid #e8edf5;
            border-radius: 12px;
            overflow-x: auto;
        }
        .schedule-management-page table.schedule-table {
            width: 100%;
            min-width: 850px;
            margin: 0;
            border-collapse: separate;
            border-spacing: 0;
            background: #fff;
        }
        .schedule-management-page .schedule-table th {
            padding: 15px 16px;
            background: #f3f6fb;
            color: #52647d;
            font-size: 12px;
            font-weight: 750;
            text-transform: uppercase;
            letter-spacing: .5px;
            border-bottom: 1px solid #e5ebf3;
            white-space: nowrap;
        }
        .schedule-management-page .schedule-table td {
            padding: 16px;
            color: #3d4d63;
            font-size: 13px;
            border-bottom: 1px solid #edf1f6;
            vertical-align: middle;
        }
        .schedule-management-page .schedule-table tbody tr:last-child td {
            border-bottom: 0;
        }

        /* Date separators for grouped schedule records */
        .schedule-management-page .schedule-date-heading td {
            padding: 15px 16px;
            background: #edf3fc;
            border-top: 2px solid #cbd9ec;
            border-bottom: 1px solid #d9e4f2;
        }
        .schedule-management-page .schedule-date-heading-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            color: #24477f;
        }
        .schedule-management-page .schedule-date-heading-content strong {
            font-size: 14px;
            font-weight: 800;
        }
        .schedule-management-page .schedule-date-heading-content span {
            padding: 5px 10px;
            border-radius: 20px;
            background: #dce9fb;
            color: #315f9f;
            font-size: 11px;
            font-weight: 750;
            white-space: nowrap;
        }

        .schedule-management-page .schedule-table tbody tr:hover {
            background: #f8faff;
        }
        .schedule-management-page .schedule-table tbody td:first-child {
            color: #718096;
            font-weight: 700;
        }
        .schedule-management-page .schedule-table tbody td:nth-child(2) {
            color: #253b5a;
            font-weight: 700;
        }
        .schedule-management-page .schedule-status {
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 750;
            letter-spacing: .2px;
        }
        .schedule-management-page .schedule-table td a button,
        .schedule-management-page .schedule-table td form button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 32px;
            padding: 0 12px;
            margin: 2px 4px 2px 0;
            border: 1px solid #d7e2f1;
            border-radius: 8px;
            background: #eef4fc;
            color: #24477f;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
        }
        .schedule-management-page .schedule-table td form button {
            background: #fff7ed;
            border-color: #fed7aa;
            color: #b45309;
        }
        .schedule-management-page .dashboard-footer {
            color: #8491a3;
            font-size: 12px;
            padding: 24px 0 10px;
        }
        @media (max-width: 700px) {
            .schedule-management-page .dashboard-panel {
                padding: 20px 16px;
            }
            .schedule-management-page .schedule-form {
                grid-template-columns: 1fr;
            }
            .schedule-management-page .schedule-form button {
                grid-column: auto;
            }
            .schedule-management-page .dashboard-topbar {
                gap: 16px;
                align-items: flex-start;
            }
        }
    </style>


    <style>
        /* Keep the Admin sidebar visible while the schedule page scrolls. */
        .dashboard-layout > .sidebar {
            position: sticky;
            top: 0;
            height: 100vh;
            align-self: flex-start;
            overflow: visible;
            flex-shrink: 0;
        }

        /* MediTrack logo - aligned like the Clinic Staff sidebar */
        .sidebar-brand .sidebar-brand-logo {
            display: block;
            width: 108px;
            height: 108px;
            object-fit: contain;
            background: #fff;
            padding: 5px;
            border-radius: 5px;
            margin: 0 0 15px;
            box-sizing: border-box;
        }
    </style>
    <style>
        .schedule-overview{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px;margin:0 0 24px}
        .schedule-stat{position:relative;overflow:hidden;background:#fff;border:1px solid #e7edf6;border-radius:15px;padding:19px 21px;box-shadow:0 6px 20px rgba(31,55,90,.045)}
        .schedule-stat:after{content:"";position:absolute;right:-22px;top:-28px;width:95px;height:95px;border-radius:50%;background:var(--stat-tint);opacity:.65}
        .schedule-stat-label{display:block;color:#718096;font-size:12px;font-weight:700;letter-spacing:.35px;text-transform:uppercase}
        .schedule-stat-value{display:block;color:#203b63;font-size:29px;font-weight:800;line-height:1.25;margin-top:8px}
        .schedule-stat-note{display:block;color:#8491a3;font-size:11px;margin-top:4px}
        .schedule-toolbar{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:-5px 0 16px;flex-wrap:wrap}
        .schedule-search{min-width:240px;max-width:360px;width:100%;padding:11px 14px;border:1px solid #dce4ef;border-radius:10px;background:#fbfcfe;font-size:13px;outline:none}
        .schedule-search:focus{border-color:#315f9f;box-shadow:0 0 0 3px rgba(49,95,159,.1);background:#fff}
        .schedule-record-count{color:#718096;font-size:12px;font-weight:650}
        .schedule-empty-filter{display:none;text-align:center;padding:28px;color:#718096;font-size:13px}
        .schedule-management-page .schedule-table td:nth-child(3){white-space:nowrap}
        @media(max-width:700px){.schedule-overview{grid-template-columns:1fr}.schedule-toolbar{align-items:stretch}.schedule-search{max-width:none}}
    </style>

</head>

<body class="dashboard-body">

<div class="dashboard-layout">

    <aside class="sidebar">
        <div class="sidebar-brand">
            <img src="../assets/images/meditrack_logo.png" alt="MediTrack Logo" class="sidebar-brand-logo">
            <p>Admin Portal</p>
        </div>

        
<nav class="sidebar-nav">

    <a href="dashboard.php" class="nav-link">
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

    <a href="schedules.php" class="nav-link active">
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

    <main class="dashboard-main schedule-management-page">

        <header class="dashboard-topbar">
            <div class="admin-brand-heading">
                <div class="admin-brand-icon" aria-hidden="true"><span>▦</span></div>
                <div class="admin-brand-divider" aria-hidden="true"></div>
                <div class="admin-brand-copy">
                    <h2>Doctor Schedules</h2>
                    <p>Manage doctor availability and schedules.</p>
                </div>
                <div class="admin-brand-decoration" aria-hidden="true">
                    <span>♡</span><span class="admin-brand-pulse">⌁</span>
                </div>
            </div>

            <div class="topbar-actions">
                <div class="patient-profile">
                    <div class="profile-avatar">A</div>
                    <div>
                        <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong>
                        <small>Administrator</small>
                    </div>
                </div>
                <a href="logout.php" class="topbar-logout">
                    <span aria-hidden="true">⇥</span>
                    Logout
                </a>
            </div>
        </header>

        <section class="schedule-overview" aria-label="Schedule overview">
            <div class="schedule-stat" style="--stat-tint:#dce9fb">
                <span class="schedule-stat-label">Total Schedule Slots</span>
                <strong class="schedule-stat-value"><?php echo number_format($scheduleStats['total']); ?></strong>
                <span class="schedule-stat-note">All doctor schedules recorded</span>
            </div>
            <div class="schedule-stat" style="--stat-tint:#d1fae5">
                <span class="schedule-stat-label">Available Slots</span>
                <strong class="schedule-stat-value"><?php echo number_format($scheduleStats['available']); ?></strong>
                <span class="schedule-stat-note">Slots open for appointments</span>
            </div>
            <div class="schedule-stat" style="--stat-tint:#fee2e2">
                <span class="schedule-stat-label">Unavailable Slots</span>
                <strong class="schedule-stat-value"><?php echo number_format($scheduleStats['unavailable']); ?></strong>
                <span class="schedule-stat-note">Slots currently blocked</span>
            </div>
        </section>

        <section class="dashboard-panel">

            <h3><?php echo $edit_schedule ? "Edit Doctor Schedule" : "Add New Doctor Schedule"; ?></h3>

            <?php if ($message): ?>
                <p class="success-message">
                    <?php echo htmlspecialchars($message); ?>
                </p>
            <?php endif; ?>

            <?php if ($error): ?>
                <p class="error-message">
                    <?php echo htmlspecialchars($error); ?>
                </p>
            <?php endif; ?>

            <form method="POST" class="schedule-form">

                <?php if ($edit_schedule): ?>
                    <input type="hidden" name="schedule_id"
                           value="<?php echo $edit_schedule['schedule_id']; ?>">
                <?php endif; ?>

                <div>
                    <label>Doctor</label>
                    <select name="doctor_id" required>
                        <option value="">Select Doctor</option>
                        <?php if (!$edit_schedule): ?>
                            <option value="all">Both Active Doctors (Generate Same Slots)</option>
                        <?php endif; ?>
                        <?php
                        $doctors->data_seek(0);
                        while ($doctor = $doctors->fetch_assoc()):
                        ?>
                            <option value="<?php echo $doctor['doctor_id']; ?>"
                                <?php
                                if ($edit_schedule &&
                                    $edit_schedule['doctor_id'] == $doctor['doctor_id']) {
                                    echo "selected";
                                }
                                ?>>
                                <?php echo htmlspecialchars($doctor['doctor_name']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <?php if ($edit_schedule): ?>
                    <div>
                        <label>Available Date</label>
                        <input type="date" name="available_date" required
                               value="<?php echo htmlspecialchars($edit_schedule['available_date']); ?>">
                    </div>
                    <div>
                        <label>Start Time</label>
                        <input type="time" name="start_time" required
                               value="<?php echo substr($edit_schedule['start_time'], 0, 5); ?>">
                    </div>
                    <div>
                        <label>End Time</label>
                        <input type="time" name="end_time" required
                               value="<?php echo substr($edit_schedule['end_time'], 0, 5); ?>">
                    </div>
                <?php else: ?>
                    <div>
                        <label>Schedule Start Date</label>
                        <input type="date" name="start_date" required>
                    </div>
                    <div>
                        <label>Schedule End Date</label>
                        <input type="date" name="end_date" required>
                    </div>
                    <div style="grid-column: 1 / -1; padding: 14px 16px; background: #f3f6fb; border: 1px solid #e3eaf4; border-radius: 10px; color: #40536f; font-size: 13px; line-height: 1.7;">
                        <strong>Automatic weekday slots (Monday-Friday)</strong><br>
                        8:00 AM-10:00 AM · 10:00 AM-12:00 PM · 12:00 PM-1:00 PM<br>
                        <strong>Lunch break:</strong> 1:00 PM-2:00 PM<br>
                        2:00 PM-4:00 PM · 4:00 PM-6:00 PM<br>
                        Choose “Both Active Doctors” to generate the same slots for Dr. Daniel and Dr. Siti.<br>
                        Existing schedules that overlap these slots will be skipped, including unavailable slots.
                    </div>
                <?php endif; ?>

                <button type="submit" name="<?php echo $edit_schedule ? 'edit_schedule' : 'add_schedule'; ?>">
                    <?php echo $edit_schedule ? "Update Schedule" : "Generate Doctor Slots"; ?>
                </button>

                <?php if ($edit_schedule): ?>
                    <a href="schedules.php">Cancel Edit</a>
                <?php endif; ?>

            </form>

        </section>

        <section class="dashboard-panel">

            <h3>Doctor Schedule Records</h3>

            <div class="schedule-toolbar">
                <input type="search" id="scheduleSearch" class="schedule-search"
                       placeholder="Search doctor, date, time or status..." aria-label="Search schedules">
                <span class="schedule-record-count" id="scheduleRecordCount">
                    <?php echo $scheduleStats['total']; ?> schedule record(s)
                </span>
            </div>

            <div class="table-wrapper">
                <table class="schedule-table" id="scheduleTable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Doctor</th>
                            <th>Date</th>
                            <th>Start Time</th>
                            <th>End Time</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if ($schedules && $schedules->num_rows > 0): ?>
                        <?php
                        // Group schedule records by date for clearer daily sections.
                        $scheduleGroups = [];
                        while ($scheduleRow = $schedules->fetch_assoc()) {
                            $scheduleGroups[$scheduleRow['available_date']][] = $scheduleRow;
                        }
                        foreach ($scheduleGroups as $scheduleDate => $dateSchedules):
                        ?>
                            <tr class="schedule-date-heading">
                                <td colspan="7">
                                    <div class="schedule-date-heading-content">
                                        <strong><?php echo date("l, d F Y", strtotime($scheduleDate)); ?></strong>
                                        <span><?php echo count($dateSchedules); ?> schedule slot(s)</span>
                                    </div>
                                </td>
                            </tr>
                            <?php foreach ($dateSchedules as $row): ?>
                                <tr class="schedule-data-row" data-search="<?php echo htmlspecialchars(strtolower($row['schedule_id'] . ' ' . $row['doctor_name'] . ' ' . $row['available_date'] . ' ' . date("d M Y", strtotime($row['available_date'])) . ' ' . date("h:i A", strtotime($row['start_time'])) . ' ' . date("h:i A", strtotime($row['end_time'])) . ' ' . $row['schedule_status']), ENT_QUOTES); ?>">
                                    <td><?php echo $row['schedule_id']; ?></td>
                                    <td><?php echo htmlspecialchars($row['doctor_name']); ?></td>
                                    <td><?php echo date("d M Y", strtotime($row['available_date'])); ?></td>
                                    <td><?php echo date("h:i A", strtotime($row['start_time'])); ?></td>
                                    <td><?php echo date("h:i A", strtotime($row['end_time'])); ?></td>
                                    <td>
                                        <span class="schedule-status <?php echo strtolower($row['schedule_status']) === 'available' ? 'available' : 'unavailable'; ?>">
                                            <?php echo htmlspecialchars($row['schedule_status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="schedules.php?edit=<?php echo $row['schedule_id']; ?>">
                                            <button type="button">Edit</button>
                                        </a>
                                        <form method="POST" class="action-form">
                                            <input type="hidden" name="schedule_id" value="<?php echo $row['schedule_id']; ?>">
                                            <?php if ($row['schedule_status'] === 'Available'): ?>
                                                <input type="hidden" name="new_status" value="Unavailable">
                                                <button type="submit" name="change_status" onclick="return confirm('Mark this schedule as unavailable?')">Set Unavailable</button>
                                            <?php else: ?>
                                                <input type="hidden" name="new_status" value="Available">
                                                <button type="submit" name="change_status" onclick="return confirm('Make this schedule available again?')">Set Available</button>
                                            <?php endif; ?>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" style="text-align:center;">No doctor schedules available.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="schedule-empty-filter" id="scheduleEmptyFilter">
                <strong>No matching schedules found.</strong>
                <div>Try another doctor name, date, time or status.</div>
            </div>

        </section>

        <footer class="dashboard-footer">
            <p>© 2026 MediTrack. All rights reserved.</p>
        </footer>

    </main>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const search = document.getElementById('scheduleSearch');
    const table = document.getElementById('scheduleTable');
    const count = document.getElementById('scheduleRecordCount');
    const empty = document.getElementById('scheduleEmptyFilter');
    if (!search || !table) return;

    const rows = Array.from(table.querySelectorAll('.schedule-data-row'));
    const dateHeadings = Array.from(table.querySelectorAll('.schedule-date-heading'));

    function filterSchedules() {
        const term = search.value.trim().toLowerCase();
        let visible = 0;
        let headingIndex = -1;
        let visibleInGroup = 0;

        dateHeadings.forEach((heading) => heading.style.display = 'none');

        rows.forEach((row) => {
            const previous = row.previousElementSibling;
            if (previous && previous.classList.contains('schedule-date-heading')) {
                if (headingIndex >= 0 && visibleInGroup > 0) {
                    dateHeadings[headingIndex].style.display = '';
                }
                headingIndex = dateHeadings.indexOf(previous);
                visibleInGroup = 0;
            }

            const match = (row.dataset.search || '').includes(term);
            row.style.display = match ? '' : 'none';
            if (match) {
                visible++;
                visibleInGroup++;
            }
        });

        if (headingIndex >= 0 && visibleInGroup > 0) {
            dateHeadings[headingIndex].style.display = '';
        }

        count.textContent = visible + ' of ' + rows.length + ' schedule record(s)';
        empty.style.display = visible === 0 ? 'block' : 'none';
        table.style.display = visible === 0 ? 'none' : '';
    }

    search.addEventListener('input', filterSchedules);
});
</script>

</body>
</html>
