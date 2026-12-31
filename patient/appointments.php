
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
$error = "";
$success = "";

// Health conditions are mapped to the existing doctor specializations.
// This keeps the original database structure and ERD unchanged.
$condition_specializations = [
    'Acne (Jerawat)' => 'Dermatologist',
    'Eczema (Ekzema)' => 'Dermatologist',
    'Psoriasis' => 'Dermatologist',
    'Skin Allergy (Alahan Kulit)' => 'Dermatologist',
    'Fungal Skin Infection' => 'Dermatologist',
    'Scabies (Kudis Buta)' => 'Dermatologist',
    'Dermatitis' => 'Dermatologist',
    'Skin Rash (Ruam Kulit)' => 'Dermatologist',
    'Fever (Demam Kanak-kanak)' => 'Paediatrician',
    'Asthma (Asma Kanak-kanak)' => 'Paediatrician',
    'Dengue Fever (Denggi)' => 'Paediatrician',
    'Influenza' => 'Paediatrician',
    'Pneumonia' => 'Paediatrician',
    'Bronchitis' => 'Paediatrician',
    'Diarrhoea (Cirit-birit)' => 'Paediatrician',
    'Chickenpox (Cacar Air)' => 'Paediatrician',
    'Hand, Foot and Mouth Disease (HFMD)' => 'Paediatrician',
    'Ear Infection (Jangkitan Telinga)' => 'Paediatrician'
];

$selected_condition = trim($_POST['condition'] ?? $_GET['condition'] ?? '');
if ($selected_condition !== '' && !isset($condition_specializations[$selected_condition])) {
    $selected_condition = '';
}

// Get patient ID
$stmt = $conn->prepare(
    "SELECT patient_id FROM PATIENT WHERE user_id = ?"
);

$stmt->bind_param("i", $user_id);
$stmt->execute();

$patient_result = $stmt->get_result();
$patient = $patient_result->fetch_assoc();
$stmt->close();

if (!$patient) {
    die("Patient profile not found.");
}

$patient_id = $patient['patient_id'];

// Handle appointment booking
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $schedule_id = filter_input(
        INPUT_POST,
        'schedule_id',
        FILTER_VALIDATE_INT
    );

    if (!$schedule_id) {

        $error = "Please select a valid doctor schedule.";

    } else {

        // Get selected available schedule
        $sql = "SELECT
                    ds.schedule_id,
                    ds.doctor_id,
                    ds.available_date,
                    ds.start_time,
                    ds.end_time,
                    d.doctor_name,
                    d.specialization
                FROM doctor_schedule ds
                INNER JOIN doctor d
                    ON ds.doctor_id = d.doctor_id
                WHERE ds.schedule_id = ?
                  AND ds.schedule_status = 'Available'
                  AND d.doctor_status = 'Active'";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $schedule_id);
        $stmt->execute();

        $schedule_result = $stmt->get_result();
        $schedule = $schedule_result->fetch_assoc();
        $stmt->close();

        if (!$schedule) {

            $error = "Selected schedule is no longer available.";

        } elseif (
            $selected_condition === '' ||
            strtolower(trim($schedule['specialization'])) !== strtolower($condition_specializations[$selected_condition])
        ) {

            $error = "Please select a doctor whose specialization matches your selected health condition.";

        } else {

            // Check whether selected time is already booked
            $check_sql = "SELECT appointment_id
                          FROM appointment
                          WHERE doctor_id = ?
                            AND appointment_date = ?
                            AND appointment_time = ?
                            AND appointment_status IN
                                ('Pending', 'Confirmed')";

            $stmt = $conn->prepare($check_sql);

            $stmt->bind_param(
                "iss",
                $schedule['doctor_id'],
                $schedule['available_date'],
                $schedule['start_time']
            );

            $stmt->execute();

            $check_result = $stmt->get_result();
            $already_booked = $check_result->num_rows > 0;

            $stmt->close();

            if ($already_booked) {

                $error = "This appointment slot has already been booked.";

            } else {

                // Insert appointment
                $insert_sql = "INSERT INTO appointment
                    (
                        patient_id,
                        doctor_id,
                        appointment_date,
                        appointment_time,
                        appointment_status
                    )
                    VALUES (?, ?, ?, ?, 'Pending')";

                $stmt = $conn->prepare($insert_sql);

                $stmt->bind_param(
                    "iiss",
                    $patient_id,
                    $schedule['doctor_id'],
                    $schedule['available_date'],
                    $schedule['start_time']
                );

                if ($stmt->execute()) {

                    // Get patient and appointment information
                    $patient_name = $_SESSION['full_name'];
                    $doctor_name = $schedule['doctor_name'];

                    $appointment_date = date(
                        "d M Y",
                        strtotime($schedule['available_date'])
                    );

                    $appointment_time = date(
                        "h:i A",
                        strtotime($schedule['start_time'])
                    );

                    // Notify the Patient that the appointment request was submitted.
                    $patient_notification_message =
                        "Your appointment request with " . $doctor_name .
                        " on " . $appointment_date .
                        " at " . $appointment_time .
                        " has been submitted successfully. Your current status is Pending.";

                    $patient_notification_sql = "
                        INSERT INTO NOTIFICATION
                            (
                                user_id,
                                message,
                                notification_type,
                                sent_at,
                                read_status
                            )
                        VALUES (?, ?, 'Appointment', NOW(), 0)
                    ";

                    $patient_notification_stmt = $conn->prepare(
                        $patient_notification_sql
                    );

                    if ($patient_notification_stmt) {
                        $patient_notification_stmt->bind_param(
                            "is",
                            $user_id,
                            $patient_notification_message
                        );
                        $patient_notification_stmt->execute();
                        $patient_notification_stmt->close();
                    }

                    // Prepare notification message for Clinic Staff
                    $notification_message =
                        "New appointment request from " . $patient_name .
                        " with " . $doctor_name .
                        " on " . $appointment_date .
                        " at " . $appointment_time .
                        ". Please review the appointment.";

                    // Send notification to all active Clinic Staff
                    $notification_sql = "
                        INSERT INTO NOTIFICATION
                            (
                                user_id,
                                message,
                                notification_type,
                                sent_at,
                                read_status
                            )
                        SELECT
                            user_id,
                            ?,
                            'Appointment',
                            NOW(),
                            0
                        FROM USER
                        WHERE role = 'Clinic Staff'
                          AND account_status = 'Active'
                    ";

                    $notification_stmt = $conn->prepare(
                        $notification_sql
                    );

                    if ($notification_stmt) {

                        $notification_stmt->bind_param(
                            "s",
                            $notification_message
                        );

                        $notification_stmt->execute();
                        $notification_stmt->close();
                    }

                    $success = "Appointment booked successfully! Your status is Pending.";

                } else {

                    $error = "Unable to book appointment. Please try again.";

                }

                $stmt->close();
            }
        }
    }
}

// Get available doctor schedules. Filter by the selected health condition
// using the existing doctor.specialization field (no database changes).
$sql = "SELECT
            ds.schedule_id,
            ds.available_date,
            ds.start_time,
            ds.end_time,
            d.doctor_id,
            d.doctor_name,
            d.specialization
        FROM doctor_schedule ds
        INNER JOIN doctor d
            ON ds.doctor_id = d.doctor_id
        WHERE ds.schedule_status = 'Available'
          AND d.doctor_status = 'Active'
          AND ds.available_date >= CURDATE()";

if ($selected_condition !== '') {
    // Compare specialization without being affected by accidental spaces
    // or upper/lowercase differences in existing database records.
    $sql .= " AND LOWER(TRIM(d.specialization)) = LOWER(?)";
}

$sql .= " AND NOT EXISTS (
              SELECT 1
              FROM appointment a
              WHERE a.doctor_id = ds.doctor_id
                AND a.appointment_date = ds.available_date
                AND a.appointment_time = ds.start_time
                AND a.appointment_status IN ('Pending', 'Confirmed')
          )
        ORDER BY ds.available_date, ds.start_time";

if ($selected_condition !== '') {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        die("Unable to load doctor schedules. Please check the database query.");
    }

    $specialization_filter = $condition_specializations[$selected_condition];
    $stmt->bind_param("s", $specialization_filter);
    $stmt->execute();
    $schedules = $stmt->get_result();
} else {
    $schedules = $conn->query($sql);
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>MediTrack - Appointment Booking</title>

    <link rel="stylesheet" href="../assets/css/style.css?v=2">

    <style>
        /* Appointment Booking Page */

        .booking-page {
            padding-bottom: 35px;
        }

        .booking-hero {
            background: linear-gradient(115deg, #203f79, #3c6fba);
            color: white;
            padding: 32px;
            border-radius: 14px;
            margin-bottom: 25px;
        }

        .booking-hero h1 {
            font-size: 27px;
            margin: 0 0 10px;
        }

        .booking-hero p {
            margin: 0;
            opacity: 0.9;
            line-height: 1.6;
        }

        .booking-info {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 25px;
        }

        .booking-info-item {
            background: white;
            padding: 19px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .booking-info-icon {
            width: 43px;
            height: 43px;
            border-radius: 10px;
            background: #edf3ff;
            color: #25477f;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
            flex-shrink: 0;
        }

        .booking-info-item strong {
            display: block;
            margin-bottom: 4px;
            color: #24334b;
            font-size: 14px;
        }

        .booking-info-item small {
            color: #7b8798;
            font-size: 12px;
        }

        .booking-card {
            background: white;
            padding: 30px;
            border-radius: 14px;
            box-shadow: 0 4px 18px rgba(0,0,0,0.045);
        }

        .booking-card-header {
            margin-bottom: 25px;
        }

        .booking-card-header h2 {
            color: #253c61;
            font-size: 21px;
            margin: 0 0 8px;
        }

        .booking-card-header p {
            color: #7b8798;
            font-size: 14px;
            margin: 0;
        }

        .booking-label {
            display: block;
            color: #34445c;
            font-weight: 600;
            margin-bottom: 10px;
            font-size: 14px;
        }

        .booking-select {
            appearance: none;
            -webkit-appearance: none;
            display: block;
            width: 100%;
            min-height: 60px;
            padding: 16px 54px 16px 18px;
            border: 1.5px solid #d7e1ef;
            border-radius: 13px;
            background-color: #f8faff;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='20' height='20' viewBox='0 0 24 24' fill='none' stroke='%2324477f' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 19px center;
            background-size: 19px;
            color: #263b5b;
            font-family: inherit;
            font-size: 15px;
            font-weight: 500;
            line-height: 1.5;
            cursor: pointer;
            outline: none;
            transition: border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
        }

        .booking-select:hover {
            border-color: #91a9cc;
            background-color: #f2f6fd;
        }

        .booking-select:focus {
            border-color: #315b9d;
            background-color: #ffffff;
            box-shadow: 0 0 0 4px rgba(49, 91, 157, 0.12);
        }

        .booking-select option {
            padding: 12px;
            background: #ffffff;
            color: #263b5b;
            font-size: 14px;
        }

        .booking-select option:first-child {
            color: #7b8798;
        }

        .booking-hint {
            margin-top: 10px;
            color: #7b8798;
            font-size: 12px;
            line-height: 1.6;
        }

        .booking-submit {
            width: 100%;
            margin-top: 23px;
            padding: 15px;
            border: none;
            border-radius: 9px;
            background: #24477f;
            color: white;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
        }

        .booking-submit:hover {
            background: #183663;
            transform: translateY(-1px);
        }

        .booking-message {
            padding: 14px 17px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .booking-error {
            background: #fff0f0;
            color: #b42318;
            border: 1px solid #ffd2d2;
        }

        .booking-success {
            background: #eaf8ef;
            color: #187443;
            border: 1px solid #c6ecd3;
        }

        .booking-empty {
            text-align: center;
            padding: 35px 15px;
            color: #718096;
            background: #f8faff;
            border-radius: 10px;
        }

        .booking-empty span {
            display: block;
            font-size: 35px;
            margin-bottom: 12px;
        }

        .booking-back {
            display: inline-block;
            margin-top: 22px;
            color: #24477f;
            font-weight: 600;
            text-decoration: none;
            font-size: 14px;
        }

        .booking-back:hover {
            text-decoration: underline;
        }

        @media (max-width: 850px) {
            .booking-info {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            .booking-hero,
            .booking-card {
                padding: 22px;
            }

            .booking-hero h1 {
                font-size: 23px;
            }
        }
    </style>

    <style>
        /* Patient sidebar matches the compact Admin Portal layout. */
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

        /* Match the Patient Dashboard logo size and alignment. */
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

        /* Keep links compact so Logout and the footer fit neatly. */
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

        /* Top-right patient profile and quick logout button */
        .topbar-user-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 16px;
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
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
            transition: background 0.2s ease, transform 0.2s ease;
        }

        .topbar-logout:hover {
            background: #183663;
            color: #ffffff;
            transform: translateY(-1px);
        }

        .topbar-logout span {
            font-size: 17px;
            line-height: 1;
        }

        @media (max-width: 600px) {
            .dashboard-topbar {
                align-items: flex-start;
                gap: 14px;
                flex-wrap: wrap;
            }

            .topbar-user-actions {
                width: 100%;
                justify-content: space-between;
            }

            .topbar-logout {
                padding: 9px 13px;
            }
        }

        /* Patient Portal branded heading — top-left only */
        .booking-page > .dashboard-topbar .patient-brand-heading {
            display: flex;
            align-items: center;
            gap: 17px;
            min-width: 0;
        }
        .booking-page > .dashboard-topbar .patient-brand-icon {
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
        .booking-page > .dashboard-topbar .patient-brand-divider {
            width: 2px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 2px;
            background: #c8d8ef;
        }
        .booking-page > .dashboard-topbar .patient-brand-copy {
            min-width: 0;
        }
        .booking-page > .dashboard-topbar .patient-brand-copy h2 {
            margin: 0 0 5px;
            color: #183b70;
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.55px;
            line-height: 1.2;
        }
        .booking-page > .dashboard-topbar .patient-brand-copy p {
            margin: 0;
            color: #62748f;
            font-size: 12px;
            line-height: 1.45;
        }
        .booking-page > .dashboard-topbar .patient-brand-decoration {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-left: 8px;
            color: #8ab5f0;
            opacity: .9;
            font-size: 28px;
            line-height: 1;
        }
        .booking-page > .dashboard-topbar .patient-brand-pulse {
            font-size: 38px;
            font-weight: 400;
            transform: scaleX(1.25);
        }
        @media (max-width: 900px) {
            .booking-page > .dashboard-topbar .patient-brand-decoration { display: none; }
        }
        @media (max-width: 650px) {
            .booking-page > .dashboard-topbar .patient-brand-heading { gap: 10px; }
            .booking-page > .dashboard-topbar .patient-brand-icon {
                width: 46px;
                height: 46px;
                min-width: 46px;
                border-radius: 13px;
                font-size: 25px;
            }
            .booking-page > .dashboard-topbar .patient-brand-divider { height: 40px; }
            .booking-page > .dashboard-topbar .patient-brand-copy h2 { font-size: 18px; }
            .booking-page > .dashboard-topbar .patient-brand-copy p { font-size: 11px; }
        }

    </style>


    <style id="booking-page-visual-refresh">
        /* Top-right profile card, matching the Patient Dashboard design. */
        .dashboard-topbar .topbar-user-actions {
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
        .dashboard-topbar .patient-profile-info {
            display: flex;
            flex-direction: column;
            gap: 3px;
            min-width: 0;
        }
        .dashboard-topbar .patient-profile-info strong {
            color: #1c2f4d;
            font-size: 14px;
            font-weight: 700;
            line-height: 1.25;
            white-space: nowrap;
        }
        .dashboard-topbar .patient-profile-info small {
            color: #8491a3;
            font-size: 12px;
            line-height: 1.2;
        }

        /* Appointment booking content only. Sidebar and logo remain unchanged. */
        .booking-page {
            background: #f4f7fb;
        }
        .booking-page > .dashboard-topbar {
            background: #ffffff;
            border-bottom: 1px solid #e8edf4;
            padding: 22px 30px;
        }
        .booking-page > .dashboard-topbar h2 {
            color: #18345b;
            font-weight: 750;
            letter-spacing: -.35px;
        }
        .booking-page > .dashboard-topbar p {
            color: #7a8799;
        }
        .booking-page > .booking-hero {
            position: relative;
            overflow: hidden;
            margin: 28px 30px 22px;
            padding: 34px 36px;
            border: 1px solid rgba(255,255,255,.15);
            border-radius: 18px;
            background:
                radial-gradient(circle at 90% 10%, rgba(255,255,255,.16), transparent 24%),
                linear-gradient(115deg, #1c3d75 0%, #315fa8 58%, #477bc0 100%);
            box-shadow: 0 12px 28px rgba(31,70,128,.14);
        }
        .booking-page > .booking-hero h1 {
            color: #ffffff;
            font-size: clamp(25px, 2.4vw, 32px);
            font-weight: 800;
            letter-spacing: -.55px;
        }
        .booking-page > .booking-hero p {
            max-width: 680px;
            color: rgba(255,255,255,.88);
            font-size: 14px;
        }
        .booking-page > .booking-info {
            margin: 0 30px 24px;
            gap: 16px;
        }
        .booking-page .booking-info-item {
            min-height: 88px;
            border: 1px solid #e7edf5;
            border-radius: 15px;
            box-shadow: 0 6px 20px rgba(24,52,88,.045);
            transition: transform .2s ease, box-shadow .2s ease;
        }
        .booking-page .booking-info-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 11px 24px rgba(24,52,88,.08);
        }
        .booking-page .booking-info-icon {
            width: 46px;
            height: 46px;
            border-radius: 13px;
            background: #edf4ff;
            color: #2457a7;
        }
        .booking-page .booking-card {
            margin: 0 30px;
            padding: 30px;
            border: 1px solid #e7edf5;
            border-radius: 17px;
            box-shadow: 0 8px 25px rgba(24,52,88,.05);
        }
        .booking-page .booking-card-header {
            padding-bottom: 19px;
            margin-bottom: 24px;
            border-bottom: 1px solid #edf1f6;
        }
        .booking-page .booking-card-header h2 {
            color: #19365f;
            font-size: 22px;
            font-weight: 750;
        }
        .booking-page .booking-card-header p {
            max-width: 850px;
            line-height: 1.65;
        }
        .booking-page .booking-label {
            color: #263d5d;
            font-weight: 700;
        }
        .booking-page .booking-select {
            min-height: 58px;
            border: 1px solid #d9e3f0;
            border-radius: 12px;
            background-color: #f9fbfe;
        }
        .booking-page .booking-select:focus {
            border-color: #315b9d;
            box-shadow: 0 0 0 4px rgba(49,91,157,.11);
        }
        .booking-page .booking-hint {
            color: #8290a3;
        }
        .booking-page .booking-submit {
            min-height: 48px;
            border-radius: 11px;
            background: linear-gradient(110deg, #24477f, #315fa8);
            box-shadow: 0 6px 14px rgba(36,71,127,.14);
        }
        .booking-page .booking-submit:hover {
            background: #183663;
            box-shadow: 0 9px 18px rgba(36,71,127,.2);
        }
        .booking-page .booking-message {
            margin-left: 30px;
            margin-right: 30px;
            border-radius: 11px;
        }
        .booking-page .booking-empty {
            padding: 42px 20px;
            border: 1px dashed #d7e2f0;
            background: #f8faff;
        }
        .booking-page .booking-empty span {
            color: #315fa8;
        }
        .booking-page .booking-back {
            margin-left: 30px;
            margin-top: 22px;
        }
        .booking-page > .dashboard-footer {
            margin-left: 30px;
            margin-right: 30px;
        }
        @media (max-width: 850px) {
            .booking-page > .booking-hero,
            .booking-page > .booking-info,
            .booking-page > .booking-card {
                margin-left: 18px;
                margin-right: 18px;
            }
            .booking-page .booking-message,
            .booking-page .booking-back,
            .booking-page > .dashboard-footer {
                margin-left: 18px;
                margin-right: 18px;
            }
        }
        @media (max-width: 600px) {
            .booking-page > .dashboard-topbar {
                padding: 18px 16px;
            }
            .booking-page > .booking-hero {
                padding: 24px 22px;
                margin-top: 18px;
            }
            .booking-page > .booking-info {
                grid-template-columns: 1fr;
            }
            .booking-page > .booking-card {
                padding: 21px;
            }
            .dashboard-topbar .topbar-user-actions {
                gap: 10px;
            }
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
            .dashboard-topbar .patient-profile-info strong {
                max-width: 120px;
                overflow: hidden;
                text-overflow: ellipsis;
            }
        }
        @media (prefers-reduced-motion: reduce) {
            .booking-page .booking-info-item,
            .booking-page .booking-submit,
            .dashboard-topbar .patient-profile-card {
                transition: none !important;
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

            <a href="appointments.php" class="nav-link active">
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
    <main class="dashboard-main booking-page">

        <!-- Topbar -->
        <header class="dashboard-topbar">

            <div class="patient-brand-heading">
                <div class="patient-brand-icon" aria-hidden="true">
                    <span>▣</span>
                </div>
                <div class="patient-brand-divider" aria-hidden="true"></div>
                <div class="patient-brand-copy">
                    <h2>Appointment Booking</h2>
                    <p>Find the right doctor and schedule your clinic visit.</p>
                </div>
                <div class="patient-brand-decoration" aria-hidden="true">
                    <span>♡</span>
                    <span class="patient-brand-pulse">⌁</span>
                </div>
            </div>

            <div class="topbar-user-actions">
                <div class="patient-profile patient-profile-card">

                    <div class="profile-avatar">
                        <?php
                        echo strtoupper(
                            substr($_SESSION['full_name'], 0, 1)
                        );
                        ?>
                    </div>

                    <div class="patient-profile-info">
                        <strong>
                            <?php echo htmlspecialchars($_SESSION['full_name']); ?>
                        </strong>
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
        <section class="booking-hero">

            <h1>Book Your Appointment</h1>

            <p>
                Schedule your clinic visit by selecting an available doctor
                and appointment time.
            </p>

        </section>

        <!-- Information Cards -->
        <section class="booking-info">

            <div class="booking-info-item">
                <div class="booking-info-icon">♙</div>
                <div>
                    <strong>Choose Your Doctor</strong>
                    <small>Select an available doctor.</small>
                </div>
            </div>

            <div class="booking-info-item">
                <div class="booking-info-icon">◷</div>
                <div>
                    <strong>Select Date &amp; Time</strong>
                    <small>Choose a suitable schedule.</small>
                </div>
            </div>

            <div class="booking-info-item">
                <div class="booking-info-icon">✓</div>
                <div>
                    <strong>Booking Confirmation</strong>
                    <small>Wait for clinic staff approval.</small>
                </div>
            </div>

        </section>

        <!-- Error Message -->
        <?php if (!empty($error)): ?>

            <div class="booking-message booking-error">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>

        <!-- Success Message -->
        <?php if (!empty($success)): ?>

            <div class="booking-message booking-success">
                <?php echo htmlspecialchars($success); ?>
            </div>

        <?php endif; ?>

        <!-- Booking Form -->
        <section class="booking-card">

            <div class="booking-card-header">
                <h2>Available Doctor Schedules</h2>

                <p>
                    Select your preferred doctor and available appointment slot.
                    The doctor list is filtered according to the specialization associated with your selected condition.
                </p>
            </div>

            <form method="GET" action="appointments.php" style="margin-bottom:22px;">
                <div class="form-group">
                    <label for="condition" class="booking-label">Select Your Health Condition</label>
                    <select name="condition" id="condition" class="booking-select" required>
                        <option value="">-- Select Health Condition --</option>
                        <?php foreach ($condition_specializations as $condition => $specialization): ?>
                            <option value="<?php echo htmlspecialchars($condition, ENT_QUOTES, 'UTF-8'); ?>"
                                <?php echo $selected_condition === $condition ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($condition, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="booking-hint">Choose the health condition to view schedules for the matching doctor specialization.</p>
                </div>
                <button type="submit" class="booking-submit" style="margin-top:12px;">Find Suitable Doctor</button>
            </form>

            <?php if ($selected_condition === ''): ?>
                <div class="booking-empty">
                    <span>✚</span>
                    <strong>Select a health condition first</strong>
                    <p>Available doctor schedules will appear after you select a health condition.</p>
                </div>
            <?php elseif ($schedules && $schedules->num_rows > 0): ?>

                <form method="POST" action="appointments.php">
                    <input type="hidden" name="condition" value="<?php echo htmlspecialchars($selected_condition, ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="form-group">

                        <label for="schedule_id" class="booking-label">
                            Select Doctor and Schedule
                        </label>

                        <select
                            name="schedule_id"
                            id="schedule_id"
                            class="booking-select"
                            required
                        >

                            <option value="">
                                -- Select Available Schedule --
                            </option>

                            <?php while ($row = $schedules->fetch_assoc()): ?>

                                <option value="<?php echo $row['schedule_id']; ?>">

                                    <?php
                                    echo htmlspecialchars($row['doctor_name']);
                                    ?>

                                    -
                                    <?php
                                    echo htmlspecialchars($row['specialization']);
                                    ?>

                                    |
                                    <?php
                                    echo date(
                                        "d M Y",
                                        strtotime($row['available_date'])
                                    );
                                    ?>

                                    |
                                    <?php
                                    echo date(
                                        "h:i A",
                                        strtotime($row['start_time'])
                                    );
                                    ?>

                                    -
                                    <?php
                                    echo date(
                                        "h:i A",
                                        strtotime($row['end_time'])
                                    );
                                    ?>

                                </option>

                            <?php endwhile; ?>

                        </select>

                        <p class="booking-hint">
                            Please ensure that you select the correct doctor,
                            appointment date and available time.
                        </p>

                    </div>

                    <button type="submit" class="booking-submit">
                        Confirm Appointment
                    </button>

                </form>

            <?php else: ?>

                <div class="booking-empty">
                    <span>◷</span>

                    <strong>No Available Schedules</strong>

                    <p>
                        There are currently no available schedules for this health condition.
                        Please check another condition or try again later.
                    </p>
                </div>

            <?php endif; ?>

        </section>

        <a href="dashboard.php" class="booking-back">
            ← Back to Dashboard
        </a>

        <footer class="dashboard-footer">
            <p>© 2026 MediTrack. All rights reserved.</p>
        </footer>

    </main>

</div>

</body>
</html>
