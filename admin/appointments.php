
<?php
session_start();

require_once '../config/database.php';

// Check login session
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// Allow Admin role only
if ($_SESSION['role'] !== 'Admin') {
    header("Location: ../login.php");
    exit;
}

// Search and filter inputs
$search = trim($_GET['search'] ?? '');
$status_filter = trim($_GET['status'] ?? '');
$date_filter = trim($_GET['date'] ?? '');
$date_from = trim($_GET['date_from'] ?? '');
$date_to = trim($_GET['date_to'] ?? '');

// Validate date range inputs.
foreach (['date_from', 'date_to'] as $date_key) {
    if ($$date_key !== '') {
        $valid_date = DateTime::createFromFormat('Y-m-d', $$date_key);
        if (!$valid_date || $valid_date->format('Y-m-d') !== $$date_key) {
            $$date_key = '';
        }
    }
}
if ($date_from !== '' && $date_to !== '' && $date_from > $date_to) {
    [$date_from, $date_to] = [$date_to, $date_from];
}

// Summary counts
$summary_sql = "
    SELECT
        COUNT(*) AS total,
        SUM(appointment_status = 'Pending') AS pending,
        SUM(appointment_status = 'Confirmed') AS confirmed,
        SUM(appointment_status = 'Cancelled') AS cancelled,
        SUM(appointment_status = 'Completed') AS completed
    FROM APPOINTMENT
";

$summary_result = $conn->query($summary_sql);
$summary = $summary_result->fetch_assoc();

// Build appointment query
$sql = "
    SELECT
        a.appointment_id,
        a.appointment_date,
        a.appointment_time,
        a.appointment_status,
        a.created_at,
        u.full_name AS patient_name,
        d.doctor_name,
        d.specialization
    FROM APPOINTMENT a
    INNER JOIN PATIENT p ON a.patient_id = p.patient_id
    INNER JOIN USER u ON p.user_id = u.user_id
    INNER JOIN DOCTOR d ON a.doctor_id = d.doctor_id
    WHERE 1=1
";

$params = [];
$types = "";

// Search patient or doctor
if ($search !== '') {
    $sql .= " AND (u.full_name LIKE ? OR d.doctor_name LIKE ?)";
    $keyword = "%" . $search . "%";
    $params[] = $keyword;
    $params[] = $keyword;
    $types .= "ss";
}

// Filter by status
$allowed_statuses = ['Pending', 'Confirmed', 'Cancelled', 'Completed'];

if (in_array($status_filter, $allowed_statuses, true)) {
    $sql .= " AND a.appointment_status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

// Filter by date
if ($date_filter !== '') {
    $date_object = DateTime::createFromFormat('Y-m-d', $date_filter);

    if ($date_object && $date_object->format('Y-m-d') === $date_filter) {
        $sql .= " AND a.appointment_date = ?";
        $params[] = $date_filter;
        $types .= "s";
    }
}

// Optional appointment date range filter.
if ($date_from !== '') {
    $sql .= " AND a.appointment_date >= ?";
    $params[] = $date_from;
    $types .= "s";
}
if ($date_to !== '') {
    $sql .= " AND a.appointment_date <= ?";
    $params[] = $date_to;
    $types .= "s";
}

$sql .= " ORDER BY a.appointment_date DESC, a.appointment_time DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$appointments = $stmt->get_result();
$filteredAppointmentCount = $appointments ? $appointments->num_rows : 0;

$totalForBars = max(1, (int)($summary['total'] ?? 0));
$statusBarData = [
    'Pending' => (int)($summary['pending'] ?? 0),
    'Confirmed' => (int)($summary['confirmed'] ?? 0),
    'Cancelled' => (int)($summary['cancelled'] ?? 0),
    'Completed' => (int)($summary['completed'] ?? 0)
];

// Helper for status styling
function statusClass($status) {
    switch ($status) {
        case 'Pending':
            return 'pending';
        case 'Confirmed':
            return 'confirmed';
        case 'Cancelled':
            return 'cancelled';
        case 'Completed':
            return 'completed';
        default:
            return '';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>MediTrack - Manage Appointments</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .appointments-page {
            padding: 25px 30px;
        }

        .appointment-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 18px;
            margin: 25px 0;
        }

        .appointment-summary-card {
            background: #ffffff;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
        }

        .appointment-summary-card p {
            color: #7b8493;
            margin-bottom: 10px;
            font-size: 14px;
        }

        .appointment-summary-card h2 {
            color: #24477e;
            font-size: 28px;
        }

        .appointment-filter {
            background: #ffffff;
            padding: 22px;
            border-radius: 12px;
            margin-bottom: 22px;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: end;
        }

        .filter-field {
            display: flex;
            flex-direction: column;
            gap: 7px;
            flex: 1;
            min-width: 160px;
        }

        .filter-field label {
            font-size: 13px;
            font-weight: 600;
            color: #34445d;
        }

        .filter-field input,
        .filter-field select {
            padding: 11px;
            border: 1px solid #dce1e9;
            border-radius: 7px;
            width: 100%;
        }

        .filter-button {
            padding: 11px 20px;
            border: none;
            border-radius: 7px;
            background: #24477e;
            color: white;
            cursor: pointer;
            font-weight: 600;
        }

        .reset-button {
            padding: 11px 20px;
            border-radius: 7px;
            background: #e9edf4;
            color: #34445d;
            text-decoration: none;
            font-size: 14px;
        }

        .appointment-table-panel {
            background: #ffffff;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
            overflow-x: auto;
        }

        .appointment-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        .appointment-table th,
        .appointment-table td {
            padding: 15px 12px;
            text-align: left;
            border-bottom: 1px solid #edf0f4;
            font-size: 13px;
        }

        .appointment-table th {
            color: #657187;
            background: #f7f9fc;
            font-weight: 600;
        }

        .appointment-table td {
            color: #34445d;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-badge.pending {
            background: #fff3d6;
            color: #a66b00;
        }

        .status-badge.confirmed {
            background: #dff5e9;
            color: #16804a;
        }

        .status-badge.cancelled {
            background: #fde5e5;
            color: #c03939;
        }

        .status-badge.completed {
            background: #e5eaff;
            color: #4059a8;
        }

        .empty-message {
            text-align: center !important;
            padding: 35px !important;
            color: #8993a2 !important;
        }

        .appointment-page-heading {
            margin-bottom: 22px;
        }

        .appointment-page-heading h2 {
            color: #24477e;
            margin-bottom: 7px;
        }

        .appointment-page-heading p {
            color: #7b8493;
            font-size: 14px;
        }


        .appointment-insights {
            background: #fff;
            border: 1px solid #e8edf5;
            border-radius: 16px;
            padding: 21px 23px;
            margin: 0 0 22px;
            box-shadow: 0 7px 22px rgba(31,55,90,.045);
        }
        .appointment-insights h3 {
            color: #203b63;
            font-size: 17px;
            margin: 0 0 17px;
        }
        .status-breakdown {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
        }
        .status-breakdown-item { min-width: 0; }
        .status-breakdown-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            color: #657187;
            font-size: 12px;
            margin-bottom: 9px;
        }
        .status-breakdown-head strong { color: #24477f; font-size: 14px; }
        .status-track { height: 8px; background: #edf1f6; border-radius: 20px; overflow: hidden; }
        .status-track span { display: block; height: 100%; border-radius: 20px; }
        .status-track .bar-pending { background: #e7ae3b; }
        .status-track .bar-confirmed { background: #36a477; }
        .status-track .bar-cancelled { background: #d86c6c; }
        .status-track .bar-completed { background: #627bd1; }
        .records-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 17px;
        }
        .records-toolbar h3 { margin: 0 !important; }
        .records-toolbar-actions { display: flex; gap: 9px; align-items: center; }
        .records-count {
            color: #78869a;
            background: #f1f5fa;
            border-radius: 20px;
            padding: 7px 11px;
            font-size: 11px;
            font-weight: 700;
        }
        .print-records {
            border: 0;
            border-radius: 9px;
            padding: 9px 13px;
            background: #24477f;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
        }
        .print-records:hover { background: #183762; }
        .appointments-admin-page .appointment-filter {
            grid-template-columns: minmax(210px, 1.4fr) minmax(145px, .9fr) repeat(2, minmax(135px, .8fr)) auto auto;
        }
        @media (max-width: 1100px) {
            .appointments-admin-page .appointment-filter { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .status-breakdown { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 650px) {
            .appointments-admin-page .appointment-filter { grid-template-columns: 1fr; }
            .status-breakdown { grid-template-columns: 1fr; }
        }
        .print-report-brand {
            display: none;
        }

        /* Print layout: show only the appointment report and its records. */
        @page {
            size: A4 portrait;
            margin: 12mm;
        }

        @media print {
            html, body {
                width: 100% !important;
                height: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
                overflow: visible !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            /* The sidebar is a sibling of the main content, not its child. */
            .dashboard-layout > .sidebar,
            .appointments-admin-page .dashboard-topbar,
            .appointments-admin-page .appointment-summary,
            .appointments-admin-page .appointment-insights,
            .appointments-admin-page .appointment-filter,
            .appointments-admin-page .records-toolbar-actions,
            .appointments-admin-page .dashboard-footer {
                display: none !important;
            }

            .dashboard-layout {
                display: block !important;
                width: 100% !important;
                min-height: 0 !important;
                height: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
            }

            .appointments-admin-page,
            .appointments-admin-page .appointments-page {
                display: block !important;
                width: 100% !important;
                max-width: none !important;
                min-height: 0 !important;
                height: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
                background: #fff !important;
            }

            .appointments-admin-page .print-report-brand {
                display: flex !important;
                justify-content: center !important;
                align-items: center !important;
                width: 100% !important;
                margin: 0 0 14px !important;
                padding: 0 !important;
                text-align: center !important;
                break-after: avoid;
                page-break-after: avoid;
            }

            .appointments-admin-page .print-report-brand img {
                display: block !important;
                width: 165px !important;
                height: auto !important;
                max-height: 115px !important;
                object-fit: contain !important;
                margin: 0 auto !important;
            }

            .appointments-admin-page .appointment-page-heading {
                display: block !important;
                margin: 0 0 16px !important;
                break-after: avoid;
                page-break-after: avoid;
            }

            .appointments-admin-page .appointment-page-heading h2 {
                color: #183b70 !important;
                font-size: 20pt !important;
                margin: 0 0 5px !important;
            }

            .appointments-admin-page .appointment-page-heading p {
                color: #52647d !important;
                font-size: 10pt !important;
                margin: 0 !important;
            }

            .appointments-admin-page .appointment-table-panel {
                display: block !important;
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                padding: 0 !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                overflow: visible !important;
                break-inside: auto;
            }

            .appointments-admin-page .records-toolbar {
                display: block !important;
                margin: 0 0 12px !important;
                break-after: avoid;
                page-break-after: avoid;
            }

            .appointments-admin-page .records-toolbar h3 {
                color: #203b63 !important;
                font-size: 14pt !important;
                margin: 0 !important;
            }

            .appointments-admin-page .appointment-table {
                width: 100% !important;
                min-width: 0 !important;
                table-layout: fixed !important;
                border-collapse: collapse !important;
                font-size: 8pt !important;
            }

            /* Balanced column widths for the narrower A4 portrait page. */
            .appointments-admin-page .appointment-table th:nth-child(1),
            .appointments-admin-page .appointment-table td:nth-child(1) { width: 6%; }
            .appointments-admin-page .appointment-table th:nth-child(2),
            .appointments-admin-page .appointment-table td:nth-child(2) { width: 20%; }
            .appointments-admin-page .appointment-table th:nth-child(3),
            .appointments-admin-page .appointment-table td:nth-child(3) { width: 14%; }
            .appointments-admin-page .appointment-table th:nth-child(4),
            .appointments-admin-page .appointment-table td:nth-child(4) { width: 19%; }
            .appointments-admin-page .appointment-table th:nth-child(5),
            .appointments-admin-page .appointment-table td:nth-child(5) { width: 13%; }
            .appointments-admin-page .appointment-table th:nth-child(6),
            .appointments-admin-page .appointment-table td:nth-child(6) { width: 12%; }
            .appointments-admin-page .appointment-table th:nth-child(7),
            .appointments-admin-page .appointment-table td:nth-child(7) { width: 16%; }

            .appointments-admin-page .appointment-table th,
            .appointments-admin-page .appointment-table td {
                padding: 11px 5px !important;
                font-size: 8pt !important;
                line-height: 1.35 !important;
                white-space: normal !important;
                overflow-wrap: break-word;
                word-break: normal;
                color: #26364d !important;
                border-bottom: 1px solid #dce3ec !important;
            }

            .appointments-admin-page .appointment-table th {
                background: #edf2f8 !important;
                color: #344b69 !important;
            }

            .appointments-admin-page .appointment-table tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }

            .appointments-admin-page .status-badge {
                padding: 3px 7px !important;
                font-size: 8pt !important;
                border: 1px solid #d7deea !important;
            }
        }

        @media(max-width: 768px) {
            .appointments-page {
                padding: 18px;
            }

            .appointment-filter {
                flex-direction: column;
                align-items: stretch;
            }
        }

        /* Admin Portal branded heading — top-left only */
        .appointments-admin-page .dashboard-topbar .admin-brand-heading {
            display: flex;
            align-items: center;
            gap: 17px;
            min-width: 0;
        }
        .appointments-admin-page .dashboard-topbar .admin-brand-icon {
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
        .appointments-admin-page .dashboard-topbar .admin-brand-divider {
            width: 2px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 2px;
            background: #c8d8ef;
        }
        .appointments-admin-page .dashboard-topbar .admin-brand-copy { min-width: 0; }
        .appointments-admin-page .dashboard-topbar .admin-brand-copy h2 {
            margin: 0 0 5px;
            color: #183b70;
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -.55px;
            line-height: 1.2;
        }
        .appointments-admin-page .dashboard-topbar .admin-brand-copy p {
            margin: 0;
            color: #62748f;
            font-size: 12px;
            line-height: 1.45;
        }
        .appointments-admin-page .dashboard-topbar .admin-brand-decoration {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-left: 8px;
            color: #8ab5f0;
            opacity: .9;
            font-size: 28px;
            line-height: 1;
        }
        .appointments-admin-page .dashboard-topbar .admin-brand-pulse {
            font-size: 38px;
            font-weight: 400;
            transform: scaleX(1.25);
        }
        @media (max-width: 900px) {
            .appointments-admin-page .dashboard-topbar .admin-brand-decoration { display: none; }
        }
        @media (max-width: 650px) {
            .appointments-admin-page .dashboard-topbar .admin-brand-heading { gap: 10px; }
            .appointments-admin-page .dashboard-topbar .admin-brand-icon {
                width: 46px;
                height: 46px;
                min-width: 46px;
                border-radius: 13px;
                font-size: 23px;
            }
            .appointments-admin-page .dashboard-topbar .admin-brand-divider { height: 40px; }
            .appointments-admin-page .dashboard-topbar .admin-brand-copy h2 { font-size: 18px; }
            .appointments-admin-page .dashboard-topbar .admin-brand-copy p { font-size: 11px; }
        }
    </style>

    <style>
        /* Keep the Admin sidebar visible while the appointments page scrolls. */
        .dashboard-layout > .sidebar {
            position: sticky;
            top: 0;
            height: 100vh;
            align-self: flex-start;
            overflow: visible;
            flex-shrink: 0;
        }

        /* MediTrack sidebar branding */
        .sidebar .sidebar-brand {
            text-align: left;
        }
        .sidebar .sidebar-brand img {
            display: block;
            width: 108px;
            height: 108px;
            object-fit: contain;
            background: #ffffff;
            padding: 5px;
            box-sizing: border-box;
            border-radius: 5px;
            margin: 0 0 15px;
        }

        /* Appointments redesign: main content only. Sidebar is intentionally unchanged. */
        .appointments-admin-page .dashboard-topbar {
            margin-bottom: 22px;
            align-items: center;
        }
        .appointments-admin-page .dashboard-topbar h2 {
            color: #183b70;
            font-size: 28px;
            font-weight: 750;
            letter-spacing: -.6px;
            margin-bottom: 7px;
        }
        .appointments-admin-page .dashboard-topbar p {
            color: #718096;
            font-size: 14px;
        }
        .appointments-admin-page .patient-profile {
            background: #fff;
            border: 1px solid #e7edf6;
            border-radius: 14px;
            padding: 10px 16px;
            box-shadow: 0 5px 18px rgba(24,59,112,.05);
        }
        .appointments-admin-page .topbar-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 14px;
            flex-shrink: 0;
        }
        .appointments-admin-page .topbar-logout {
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
        .appointments-admin-page .topbar-logout:hover {
            background: #193563;
            transform: translateY(-1px);
        }
        .appointments-admin-page .appointments-page {
            padding: 4px 0 0;
        }
        .appointments-admin-page .appointment-page-heading {
            margin-bottom: 20px;
        }
        .appointments-admin-page .appointment-page-heading h2 {
            color: #203b63;
            font-size: 21px;
            font-weight: 750;
            margin-bottom: 6px;
        }
        .appointments-admin-page .appointment-page-heading p {
            color: #718096;
            font-size: 13px;
        }
        .appointments-admin-page .appointment-summary {
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 16px;
            margin: 0 0 22px;
        }
        .appointments-admin-page .appointment-summary-card {
            position: relative;
            overflow: hidden;
            background: #fff;
            border: 1px solid #e8edf5;
            border-radius: 16px;
            padding: 20px 21px;
            box-shadow: 0 7px 22px rgba(31,55,90,.045);
            transition: transform .2s, box-shadow .2s;
        }
        .appointments-admin-page .appointment-summary-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 11px 25px rgba(31,55,90,.08);
        }
        .appointments-admin-page .appointment-summary-card p {
            color: #718096;
            font-size: 12px;
            font-weight: 650;
            margin-bottom: 11px;
        }
        .appointments-admin-page .appointment-summary-card h2 {
            color: #24477f;
            font-size: 29px;
            font-weight: 800;
            line-height: 1.1;
        }
        .appointments-admin-page .appointment-summary-card::after {
            content: "";
            position: absolute;
            right: -17px;
            top: -20px;
            width: 68px;
            height: 68px;
            border-radius: 50%;
            background: rgba(49,95,159,.055);
        }
        .appointments-admin-page .appointment-filter {
            display: grid;
            grid-template-columns: minmax(220px, 1.5fr) repeat(2, minmax(150px, 1fr)) auto auto;
            gap: 14px;
            align-items: end;
            background: #fff;
            border: 1px solid #e8edf5;
            border-radius: 16px;
            padding: 21px;
            margin-bottom: 22px;
            box-shadow: 0 7px 22px rgba(31,55,90,.045);
        }
        .appointments-admin-page .filter-field {
            min-width: 0;
            gap: 8px;
        }
        .appointments-admin-page .filter-field label {
            color: #34445c;
            font-size: 12px;
            font-weight: 750;
        }
        .appointments-admin-page .filter-field input,
        .appointments-admin-page .filter-field select {
            box-sizing: border-box;
            min-height: 44px;
            padding: 10px 12px;
            border: 1px solid #dce4ef;
            border-radius: 9px;
            background: #fbfcfe;
            color: #26364d;
            font-size: 13px;
            outline: none;
            transition: border-color .2s, box-shadow .2s, background .2s;
        }
        .appointments-admin-page .filter-field input:focus,
        .appointments-admin-page .filter-field select:focus {
            border-color: #315f9f;
            background: #fff;
            box-shadow: 0 0 0 3px rgba(49,95,159,.11);
        }
        .appointments-admin-page .filter-button,
        .appointments-admin-page .reset-button {
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 17px;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 750;
            white-space: nowrap;
            transition: background .2s, transform .2s;
        }
        .appointments-admin-page .filter-button {
            background: #24477f;
        }
        .appointments-admin-page .filter-button:hover {
            background: #183762;
            transform: translateY(-1px);
        }
        .appointments-admin-page .reset-button {
            background: #eef2f7;
            color: #52647d;
        }
        .appointments-admin-page .reset-button:hover {
            background: #e2e9f2;
        }
        .appointments-admin-page .appointment-table-panel {
            background: #fff;
            border: 1px solid #e8edf5;
            border-radius: 16px;
            padding: 23px;
            box-shadow: 0 7px 22px rgba(31,55,90,.045);
        }
        .appointments-admin-page .appointment-table-panel h3 {
            color: #203b63 !important;
            font-size: 19px;
            font-weight: 750;
            margin: 0 0 18px !important;
        }
        .appointments-admin-page .appointment-table {
            min-width: 900px;
            border-collapse: separate;
            border-spacing: 0;
        }
        .appointments-admin-page .appointment-table th {
            padding: 14px 13px;
            background: #f3f6fb;
            color: #52647d;
            font-size: 11px;
            font-weight: 750;
            text-transform: uppercase;
            letter-spacing: .45px;
            border-bottom: 1px solid #e5ebf3;
            white-space: nowrap;
        }
        .appointments-admin-page .appointment-table th:first-child {
            border-radius: 9px 0 0 0;
        }
        .appointments-admin-page .appointment-table th:last-child {
            border-radius: 0 9px 0 0;
        }
        .appointments-admin-page .appointment-table td {
            padding: 15px 13px;
            color: #3d4d63;
            font-size: 12px;
            border-bottom: 1px solid #edf1f6;
            vertical-align: middle;
        }
        .appointments-admin-page .appointment-table tbody tr:last-child td {
            border-bottom: 0;
        }
        .appointments-admin-page .appointment-table tbody tr:hover {
            background: #f8faff;
        }
        .appointments-admin-page .appointment-table tbody td:first-child {
            color: #718096;
            font-weight: 750;
        }
        .appointments-admin-page .appointment-table tbody td:nth-child(2),
        .appointments-admin-page .appointment-table tbody td:nth-child(3) {
            color: #253b5a;
            font-weight: 700;
        }
        .appointments-admin-page .status-badge {
            padding: 6px 10px;
            font-size: 10px;
            font-weight: 750;
            letter-spacing: .2px;
            white-space: nowrap;
        }
        .appointments-admin-page .empty-message {
            padding: 38px 20px !important;
            color: #8491a3 !important;
            font-size: 13px !important;
        }
        .appointments-admin-page .dashboard-footer {
            color: #8491a3;
            font-size: 12px;
            padding: 24px 0 10px;
        }
        @media (max-width: 1100px) {
            .appointments-admin-page .appointment-summary {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
            .appointments-admin-page .appointment-filter {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 650px) {
            .appointments-admin-page .appointment-summary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .appointments-admin-page .appointment-filter {
                grid-template-columns: 1fr;
            }
            .appointments-admin-page .appointment-filter > * {
                width: 100%;
                box-sizing: border-box;
            }
            .appointments-admin-page .appointment-table-panel {
                padding: 17px 13px;
            }
            .appointments-admin-page .dashboard-topbar {
                gap: 16px;
                align-items: flex-start;
            }
            .appointments-admin-page .topbar-actions { gap: 9px; }
            .appointments-admin-page .topbar-logout { padding: 9px 11px; font-size: 12px; }
        }
    </style>

</head>

<body class="dashboard-body">

<div class="dashboard-layout">

    <!-- Sidebar -->
    <aside class="sidebar">

        <div class="sidebar-brand">
            <img src="../assets/images/meditrack_logo.png" alt="MediTrack Logo">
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

            <a href="schedules.php" class="nav-link">
                <span>▦</span>
                Doctor Schedules
            </a>

            <a href="appointments.php" class="nav-link active">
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

    <!-- Main Content -->
    <main class="dashboard-main appointments-admin-page">

        <header class="dashboard-topbar">
            <div class="admin-brand-heading">
                <div class="admin-brand-icon" aria-hidden="true"><span>▤</span></div>
                <div class="admin-brand-divider" aria-hidden="true"></div>
                <div class="admin-brand-copy">
                    <h2>Manage Appointments</h2>
                    <p>Monitor and review all patient appointments.</p>
                </div>
                <div class="admin-brand-decoration" aria-hidden="true">
                    <span>♡</span><span class="admin-brand-pulse">⌁</span>
                </div>
            </div>

            <div class="topbar-actions">
                <div class="patient-profile">
                    <div class="profile-avatar">M</div>
                    <div>
                        <strong>MediTrack Administrator</strong>
                        <small>Administrator</small>
                    </div>
                </div>
                <a href="logout.php" class="topbar-logout">
                    <span aria-hidden="true">⇥</span>
                    Logout
                </a>
            </div>
        </header>

        <section class="appointments-page">

            <div class="print-report-brand">
                <img src="../assets/images/meditrack_logo.png" alt="MediTrack Logo">
            </div>

            <div class="appointment-page-heading">
                <h2>Appointment Overview</h2>
                <p>View patient bookings and monitor appointment statuses.</p>
            </div>

            <!-- Summary Cards -->
            <div class="appointment-summary">

                <div class="appointment-summary-card">
                    <p>Total Appointments</p>
                    <h2><?php echo $summary['total'] ?? 0; ?></h2>
                </div>

                <div class="appointment-summary-card">
                    <p>Pending</p>
                    <h2><?php echo $summary['pending'] ?? 0; ?></h2>
                    <small style="color:#8995a7;font-size:11px;">Awaiting review</small>
                </div>

                <div class="appointment-summary-card">
                    <p>Confirmed</p>
                    <h2><?php echo $summary['confirmed'] ?? 0; ?></h2>
                    <small style="color:#8995a7;font-size:11px;">Scheduled visits</small>
                </div>

                <div class="appointment-summary-card">
                    <p>Cancelled</p>
                    <h2><?php echo $summary['cancelled'] ?? 0; ?></h2>
                </div>

                <div class="appointment-summary-card">
                    <p>Completed</p>
                    <h2><?php echo $summary['completed'] ?? 0; ?></h2>
                </div>

            </div>

            <!-- Appointment Status Distribution -->
            <section class="appointment-insights">
                <h3>Appointment Status Distribution</h3>
                <div class="status-breakdown">
                    <?php
                    $statusBarClasses = [
                        'Pending' => 'bar-pending',
                        'Confirmed' => 'bar-confirmed',
                        'Cancelled' => 'bar-cancelled',
                        'Completed' => 'bar-completed'
                    ];
                    foreach ($statusBarData as $statusName => $statusTotal):
                        $statusPercent = ((int)$statusTotal / $totalForBars) * 100;
                    ?>
                        <div class="status-breakdown-item">
                            <div class="status-breakdown-head">
                                <span><?php echo htmlspecialchars($statusName); ?></span>
                                <strong><?php echo (int)$statusTotal; ?></strong>
                            </div>
                            <div class="status-track">
                                <span class="<?php echo $statusBarClasses[$statusName]; ?>"
                                      style="width:<?php echo min(100, $statusPercent); ?>%;"></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- Search and Filter -->
            <form method="GET" class="appointment-filter">

                <div class="filter-field">
                    <label>Search Patient / Doctor</label>
                    <input
                        type="text"
                        name="search"
                        placeholder="Enter patient or doctor name"
                        value="<?php echo htmlspecialchars($search); ?>">
                </div>

                <div class="filter-field">
                    <label>Appointment Status</label>
                    <select name="status">
                        <option value="">All Statuses</option>

                        <?php foreach ($allowed_statuses as $status): ?>
                            <option
                                value="<?php echo htmlspecialchars($status); ?>"
                                <?php echo $status_filter === $status ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($status); ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="filter-field">
                    <label>From Date</label>
                    <input
                        type="date"
                        name="date_from"
                        value="<?php echo htmlspecialchars($date_from); ?>">
                </div>

                <div class="filter-field">
                    <label>To Date</label>
                    <input
                        type="date"
                        name="date_to"
                        value="<?php echo htmlspecialchars($date_to); ?>">
                </div>

                <button type="submit" class="filter-button">
                    Search / Filter
                </button>

                <a href="appointments.php" class="reset-button">
                    Reset
                </a>

            </form>

            <!-- Appointment Records -->
            <div class="appointment-table-panel">

                <div class="records-toolbar">
                    <h3>Appointment Records</h3>
                    <div class="records-toolbar-actions">
                        <span class="records-count"><?php echo (int)$filteredAppointmentCount; ?> records found</span>
                        <button type="button" class="print-records" onclick="window.print()">Print Records</button>
                    </div>
                </div>

                <table class="appointment-table">

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Patient Name</th>
                            <th>Doctor</th>
                            <th>Specialization</th>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($appointments->num_rows > 0): ?>

                        <?php while ($row = $appointments->fetch_assoc()): ?>

                            <tr>
                                <td>
                                    #<?php echo (int)$row['appointment_id']; ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row['patient_name']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row['doctor_name']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row['specialization']); ?>
                                </td>

                                <td>
                                    <?php echo date('d M Y', strtotime($row['appointment_date'])); ?>
                                </td>

                                <td>
                                    <?php echo date('h:i A', strtotime($row['appointment_time'])); ?>
                                </td>

                                <td>
                                    <span class="status-badge <?php echo statusClass($row['appointment_status']); ?>">
                                        <?php echo htmlspecialchars($row['appointment_status']); ?>
                                    </span>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="empty-message">
                                No appointment records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer class="dashboard-footer">
            <p>© 2026 MediTrack. All rights reserved.</p>
        </footer>

    </main>

</div>

</body>
</html>
