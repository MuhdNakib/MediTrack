
<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Admin') {
    header("Location: ../login.php");
    exit();
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Date filters (optional)
$startDate = $_GET['start_date'] ?? '';
$endDate = $_GET['end_date'] ?? '';

$datePattern = '/^\d{4}-\d{2}-\d{2}$/';
if ($startDate !== '' && !preg_match($datePattern, $startDate)) $startDate = '';
if ($endDate !== '' && !preg_match($datePattern, $endDate)) $endDate = '';
if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
}

$where = [];
$params = [];
$types = '';
if ($startDate !== '') {
    $where[] = "appointment_date >= ?";
    $params[] = $startDate;
    $types .= 's';
}
if ($endDate !== '') {
    $where[] = "appointment_date <= ?";
    $params[] = $endDate;
    $types .= 's';
}
$dateCondition = $where ? (' WHERE ' . implode(' AND ', $where)) : '';
$dateAnd = $where ? (' AND ' . implode(' AND ', $where)) : '';

function runReportQuery($conn, $sql, $types = '', $params = []) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return false;
    if ($types !== '') $stmt->bind_param($types, ...$params);
    if (!$stmt->execute()) {
        $stmt->close();
        return false;
    }
    $result = $stmt->get_result();
    $stmt->close();
    return $result;
}

// Overall clinic totals
$totalPatients = (int)($conn->query("SELECT COUNT(*) AS total FROM patient")->fetch_assoc()['total'] ?? 0);
$totalDoctors = (int)($conn->query("SELECT COUNT(*) AS total FROM doctor")->fetch_assoc()['total'] ?? 0);

// Period-based appointment totals
$totalAppointmentsResult = runReportQuery(
    $conn,
    "SELECT COUNT(*) AS total FROM appointment" . $dateCondition,
    $types,
    $params
);
$totalAppointments = $totalAppointmentsResult ? (int)$totalAppointmentsResult->fetch_assoc()['total'] : 0;

$completedResult = runReportQuery(
    $conn,
    "SELECT COUNT(*) AS total FROM appointment" .
    ($dateCondition ? $dateCondition . " AND appointment_status = ?" : " WHERE appointment_status = ?"),
    $types . 's',
    array_merge($params, ['Completed'])
);
$completedAppointments = $completedResult ? (int)$completedResult->fetch_assoc()['total'] : 0;
$completionRate = $totalAppointments > 0 ? round(($completedAppointments / $totalAppointments) * 100, 1) : 0;

// Appointment status summary
$statuses = ['Pending', 'Confirmed', 'Cancelled', 'Completed'];
$statusCounts = [];
foreach ($statuses as $status) {
    $result = runReportQuery(
        $conn,
        "SELECT COUNT(*) AS total FROM appointment" .
        ($dateCondition ? $dateCondition . " AND appointment_status = ?" : " WHERE appointment_status = ?"),
        $types . 's',
        array_merge($params, [$status])
    );
    $statusCounts[$status] = $result ? (int)$result->fetch_assoc()['total'] : 0;
}

// Appointments by doctor (within selected period)
// Keep date conditions in the LEFT JOIN so doctors with zero appointments remain visible.
$doctorSql = "
    SELECT d.doctor_name, d.specialization,
           COUNT(a.appointment_id) AS total_appointments,
           SUM(CASE WHEN a.appointment_status = 'Completed' THEN 1 ELSE 0 END) AS completed_appointments
    FROM doctor d
    LEFT JOIN appointment a ON d.doctor_id = a.doctor_id";
if ($where) {
    $joinConditions = [];
    if ($startDate !== '') $joinConditions[] = "a.appointment_date >= ?";
    if ($endDate !== '') $joinConditions[] = "a.appointment_date <= ?";
    $doctorSql .= " AND " . implode(" AND ", $joinConditions);
}
$doctorSql .= " GROUP BY d.doctor_id, d.doctor_name, d.specialization ORDER BY total_appointments DESC, d.doctor_name ASC";
$doctorReport = runReportQuery($conn, $doctorSql, $types, $params);

// Monthly appointment trend for the latest six months
$trendResult = $conn->query("
    SELECT DATE_FORMAT(appointment_date, '%Y-%m') AS month_key,
           DATE_FORMAT(appointment_date, '%b %Y') AS month_label,
           COUNT(*) AS total
    FROM appointment
    WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH)
      AND appointment_date <= CURDATE()
    GROUP BY DATE_FORMAT(appointment_date, '%Y-%m'), DATE_FORMAT(appointment_date, '%b %Y')
    ORDER BY month_key ASC
");
$trendMap = [];
if ($trendResult) {
    while ($trendRow = $trendResult->fetch_assoc()) {
        $trendMap[$trendRow['month_key']] = [
            'label' => $trendRow['month_label'],
            'total' => (int)$trendRow['total']
        ];
    }
}
$monthlyTrend = [];
for ($i = 5; $i >= 0; $i--) {
    $monthDate = new DateTime("first day of -{$i} month");
    $key = $monthDate->format('Y-m');
    $monthlyTrend[] = [
        'label' => $monthDate->format('M'),
        'total' => $trendMap[$key]['total'] ?? 0
    ];
}
$maxMonthly = max(array_column($monthlyTrend, 'total') ?: [0]);
$maxMonthly = max(1, $maxMonthly);

// Appointment records (respect selected date range)
$appointmentSql = "
    SELECT a.appointment_id, u.full_name AS patient_name, d.doctor_name,
           a.appointment_date, a.appointment_time, a.appointment_status
    FROM appointment a
    JOIN patient p ON a.patient_id = p.patient_id
    JOIN user u ON p.user_id = u.user_id
    JOIN doctor d ON a.doctor_id = d.doctor_id";
if ($where) {
    $appointmentConditions = [];
    if ($startDate !== '') $appointmentConditions[] = "a.appointment_date >= ?";
    if ($endDate !== '') $appointmentConditions[] = "a.appointment_date <= ?";
    $appointmentSql .= " WHERE " . implode(" AND ", $appointmentConditions);
}
$appointmentSql .= " ORDER BY a.appointment_date DESC, a.appointment_time DESC";
$appointmentRecords = runReportQuery($conn, $appointmentSql, $types, $params);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MediTrack - Reports</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f3f6fc;
            color: #26364a;
        }

        /* Existing Admin Portal sidebar - intentionally unchanged */
        .sidebar {
            width: 260px;
            height: 100vh;
            background: #203f78;
            position: fixed;
            top: 0;
            left: 0;
            padding: 30px 22px;
            color: white;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
        }

        .sidebar-logo {
            width: 108px;
            height: 108px;
            object-fit: contain;
            display: block;
            background: #ffffff;
            padding: 5px;
            border-radius: 5px;
            margin: 0 0 15px;
        }

        .sidebar .portal {
            color: #d5e0f5;
            margin-bottom: 35px;
            font-size: 14px;
        }

        .sidebar a {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: white;
            padding: 15px 18px;
            margin-bottom: 8px;
            border-radius: 12px;
            font-size: 15px;
        }

        .sidebar a span {
            width: 18px;
            min-width: 18px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: white;
            color: #203f78;
        }

        /* Sidebar footer card to balance the empty lower area */
        .sidebar-footer-card {
            margin-top: auto;
            padding: 17px 15px;
            border: 1px solid rgba(220, 234, 255, .22);
            border-radius: 15px;
            background: linear-gradient(145deg, rgba(255,255,255,.13), rgba(255,255,255,.055));
            box-shadow: inset 0 1px 0 rgba(255,255,255,.08);
        }

        .sidebar-footer-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 13px;
        }

        .sidebar-footer-icon {
            width: 37px;
            height: 37px;
            min-width: 37px;
            display: grid;
            place-items: center;
            border-radius: 11px;
            color: #fff;
            background: rgba(219, 235, 255, .17);
            border: 1px solid rgba(219, 235, 255, .18);
            font-size: 19px;
        }

        .sidebar-footer-brand strong {
            display: block;
            color: #fff;
            font-size: 13px;
            letter-spacing: .2px;
        }

        .sidebar-footer-brand small {
            display: block;
            color: #c5d6f1;
            font-size: 10px;
            line-height: 1.4;
            margin-top: 3px;
        }

        .sidebar-footer-divider {
            height: 1px;
            background: rgba(220, 234, 255, .18);
            margin-bottom: 11px;
        }

        .sidebar-footer-note {
            display: flex;
            align-items: center;
            gap: 7px;
            color: #d7e5fb;
            font-size: 10px;
            line-height: 1.45;
        }

        .sidebar-footer-note span {
            color: #9ec5ff;
            font-size: 14px;
        }

        /* Reports page content */
        .main {
            margin-left: 260px;
            padding: 34px 42px;
            min-height: 100vh;
            max-width: 1800px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 28px;
        }

        .topbar h1 {
            font-size: 29px;
            letter-spacing: -0.7px;
            color: #172f59;
        }

        .topbar p {
            color: #7b879b;
            margin-top: 8px;
            font-size: 14px;
        }

        .profile {
            font-weight: bold;
            color: #203f78;
            text-align: right;
            background: #fff;
            border: 1px solid #e7edf7;
            border-radius: 13px;
            padding: 11px 17px;
            box-shadow: 0 5px 18px rgba(31, 62, 112, .05);
        }

        .profile small {
            display: inline-block;
            color: #8491a6;
            font-size: 12px;
            font-weight: normal;
            margin-top: 4px;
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

        .topbar-logout:hover {
            background: #193563;
            transform: translateY(-1px);
        }

        .print-btn {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            background: #203f78;
            color: white;
            border: none;
            padding: 12px 19px;
            border-radius: 10px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 22px;
            box-shadow: 0 6px 14px rgba(32, 63, 120, .16);
            transition: .2s ease;
        }

        .print-btn:hover {
            background: #315a9d;
            transform: translateY(-1px);
        }

        .hero {
            position: relative;
            overflow: hidden;
            background: linear-gradient(115deg, #173365 0%, #24539a 58%, #477bc3 100%);
            color: white;
            padding: 30px 34px;
            border-radius: 19px;
            margin-bottom: 24px;
            box-shadow: 0 12px 28px rgba(32, 63, 120, .16);
        }

        .hero:after {
            content: "";
            position: absolute;
            width: 230px;
            height: 230px;
            border: 35px solid rgba(255,255,255,.07);
            border-radius: 50%;
            right: -55px;
            top: -105px;
        }

        .hero h2 {
            position: relative;
            z-index: 1;
            font-size: 25px;
            margin-bottom: 9px;
        }

        .hero p {
            position: relative;
            z-index: 1;
            color: #dce8fb;
            font-size: 14px;
            line-height: 1.6;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 17px;
            margin-bottom: 25px;
        }

        .stat-card {
            position: relative;
            background: #fff;
            padding: 22px 23px;
            border: 1px solid #e8edf6;
            border-radius: 16px;
            box-shadow: 0 6px 20px rgba(30, 58, 105, .045);
            min-height: 126px;
        }

        .stat-card:before {
            content: "";
            display: block;
            width: 35px;
            height: 4px;
            border-radius: 5px;
            background: #4d7fc5;
            margin-bottom: 17px;
        }

        .stat-card p {
            color: #7d899c;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 9px;
        }

        .stat-card h2 {
            color: #1e3e75;
            font-size: 30px;
            letter-spacing: -.6px;
        }

        .section {
            background: #fff;
            padding: 24px 25px;
            border: 1px solid #e8edf6;
            border-radius: 17px;
            margin-bottom: 22px;
            box-shadow: 0 6px 20px rgba(30, 58, 105, .045);
            overflow-x: auto;
        }

        .section h2 {
            color: #1e3e75;
            font-size: 18px;
            margin-bottom: 19px;
            padding-bottom: 14px;
            border-bottom: 1px solid #edf1f7;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section h2:before {
            content: "";
            display: inline-block;
            width: 4px;
            height: 20px;
            border-radius: 4px;
            background: #4d7fc5;
        }

        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            min-width: 650px;
        }

        th {
            background: #f2f6fc;
            color: #52647e;
            text-align: left;
            padding: 14px 15px;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .45px;
            font-weight: 700;
            border-top: 1px solid #e8eef7;
            border-bottom: 1px solid #e8eef7;
        }

        th:first-child {
            border-radius: 9px 0 0 9px;
        }

        th:last-child {
            border-radius: 0 9px 9px 0;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #edf1f6;
            font-size: 13px;
            color: #45546a;
            vertical-align: middle;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        tbody tr:hover td {
            background: #f8faff;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .2px;
        }

        .Pending {
            background: #fff4d8;
            color: #946900;
        }

        .Confirmed {
            background: #e0f3e7;
            color: #176b39;
        }

        .Cancelled {
            background: #fde7e7;
            color: #a52b2b;
        }

        .Completed {
            background: #dff5ec;
            color: #08734b;
        }


        .filter-panel {
            display: flex;
            align-items: end;
            flex-wrap: wrap;
            gap: 14px;
            background: #fff;
            border: 1px solid #e8edf6;
            border-radius: 15px;
            padding: 19px 22px;
            margin-bottom: 22px;
            box-shadow: 0 6px 20px rgba(30, 58, 105, .045);
        }
        .filter-field { display: flex; flex-direction: column; gap: 7px; }
        .filter-field label { color: #65758d; font-size: 12px; font-weight: 700; }
        .filter-field input {
            border: 1px solid #dce4f0; border-radius: 9px; padding: 10px 12px;
            color: #26364a; font: inherit; min-width: 155px;
        }
        .filter-submit, .filter-reset {
            display: inline-flex; align-items: center; justify-content: center;
            border: 0; border-radius: 9px; padding: 11px 16px;
            text-decoration: none; font-size: 13px; font-weight: 700; cursor: pointer;
        }
        .filter-submit { background: #203f78; color: #fff; }
        .filter-reset { background: #edf2f9; color: #385276; }
        .stat-note { color: #8794a8; font-size: 11px; margin-top: 7px; }
        .analytics-grid { display: grid; grid-template-columns: 1.25fr .75fr; gap: 20px; margin-bottom: 22px; }
        .analytics-grid .section { margin-bottom: 0; }
        .trend-chart { display: flex; align-items: end; justify-content: space-around; gap: 13px; height: 190px; padding: 15px 4px 0; }
        .trend-column { flex: 1; min-width: 0; display: flex; flex-direction: column; align-items: center; justify-content: end; height: 100%; gap: 8px; }
        .trend-value { color: #52647e; font-size: 11px; font-weight: 700; }
        .trend-bar-wrap { height: 135px; width: 100%; display: flex; align-items: end; justify-content: center; }
        .trend-bar { width: min(38px, 75%); min-height: 3px; border-radius: 7px 7px 2px 2px; background: linear-gradient(180deg, #6d9bdd, #244b88); }
        .trend-label { color: #7d899c; font-size: 11px; white-space: nowrap; }
        .completion-ring {
            width: 142px; height: 142px; margin: 12px auto 16px; border-radius: 50%;
            display: grid; place-items: center;
            background: conic-gradient(#2f9b70 <?php echo $completionRate; ?>%, #e9eef5 0);
            position: relative;
        }
        .completion-ring:before { content: ""; position: absolute; inset: 13px; background: #fff; border-radius: 50%; }
        .completion-ring strong { position: relative; color: #1e3e75; font-size: 25px; }
        .completion-caption { text-align: center; color: #7d899c; font-size: 12px; }
        .doctor-performance { display: flex; flex-direction: column; gap: 16px; }
        .doctor-row-head { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 7px; font-size: 13px; color: #45546a; }
        .doctor-row-head strong { color: #1e3e75; }
        .doctor-track { height: 8px; background: #edf1f7; border-radius: 20px; overflow: hidden; }
        .doctor-fill { height: 100%; background: linear-gradient(90deg, #4d7fc5, #244b88); border-radius: 20px; }
        .empty-state { text-align: center; color: #8995a8; padding: 22px; font-size: 13px; }
        @media (max-width: 1000px) { .analytics-grid { grid-template-columns: 1fr; } }
        @media (max-width: 700px) {
            .filter-panel { align-items: stretch; }
            .filter-field, .filter-field input { width: 100%; }
        }

        footer {
            text-align: center;
            color: #98a3b4;
            font-size: 12px;
            padding: 20px 0 8px;
        }

        @media (max-width: 1100px) {
            .main {
                padding: 28px 25px;
            }
            .stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
            .sidebar {
                width: 190px;
                padding: 20px 12px;
            }
            .main {
                margin-left: 190px;
                padding: 20px 15px;
            }
            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }
            .profile {
                text-align: left;
            }
            .topbar-actions {
                width: 100%;
                justify-content: flex-start;
                flex-wrap: wrap;
                gap: 9px;
            }
            .topbar-logout {
                padding: 9px 11px;
                font-size: 12px;
            }
            .stats {
                grid-template-columns: 1fr;
            }
            .hero {
                padding: 24px;
            }
        }

        .print-report-brand {
            display: none;
        }

        @page {
            size: A4 portrait;
            margin: 14mm;
        }

        @media print {
            /* Hide on-screen navigation and account controls from the report. */
            .sidebar,
            .topbar,
            .print-btn,
            .filter-panel {
                display: none !important;
            }

            html,
            body {
                width: 100% !important;
                height: auto !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
                color: #26364a !important;
                overflow: visible !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .main {
                display: block !important;
                width: 100% !important;
                max-width: none !important;
                min-height: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
            }

            /* Center the MediTrack logo above the report on the printed page. */
            .print-report-brand {
                display: flex !important;
                justify-content: center !important;
                align-items: center !important;
                width: 100% !important;
                margin: 0 0 16px !important;
                padding: 0 !important;
                text-align: center !important;
                break-after: avoid;
                page-break-after: avoid;
            }

            .print-report-brand img {
                display: block !important;
                width: 165px !important;
                height: auto !important;
                max-height: 115px !important;
                object-fit: contain !important;
                margin: 0 auto !important;
            }

            /* Keep the report title banner immediately below the logo. */
            .hero {
                margin-top: 0 !important;
                background: #203f78 !important;
                color: #fff !important;
                box-shadow: none !important;
                break-inside: avoid;
                page-break-inside: avoid;
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }

            .stats {
                break-inside: avoid;
                page-break-inside: avoid;
            }

            .section,
            .stat-card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
                break-inside: avoid;
                page-break-inside: avoid;
            }

            /* Prevent horizontal scrollbars and clipped tables in printed pages 3–4. */
            .section {
                width: 100% !important;
                max-width: 100% !important;
                overflow: visible !important;
            }

            .section table {
                display: table !important;
                width: 100% !important;
                min-width: 0 !important;
                max-width: 100% !important;
                table-layout: fixed !important;
                border-collapse: collapse !important;
                border-spacing: 0 !important;
            }

            .section table th,
            .section table td {
                min-width: 0 !important;
                padding: 9px 7px !important;
                font-size: 8.5pt !important;
                line-height: 1.35 !important;
                white-space: normal !important;
                overflow-wrap: anywhere !important;
                word-break: normal !important;
            }

            .section table th {
                letter-spacing: .2px !important;
            }

            .section table tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }

            .analytics-grid {
                break-inside: avoid;
                page-break-inside: avoid;
            }

            footer {
                color: #7d899c !important;
            }
        }

        /* Admin Portal branded heading — top-left only */
        .topbar .admin-brand-heading {
            display: flex;
            align-items: center;
            gap: 17px;
            min-width: 0;
        }
        .topbar .admin-brand-icon {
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
        .topbar .admin-brand-divider {
            width: 2px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 2px;
            background: #c8d8ef;
        }
        .topbar .admin-brand-copy { min-width: 0; }
        .topbar .admin-brand-copy h1 {
            margin: 0;
            color: #183b70;
            font-size: 26px;
            font-weight: 800;
            letter-spacing: -.55px;
            line-height: 1.2;
        }
        .topbar .admin-brand-copy p {
            margin-top: 5px;
            color: #62748f;
            font-size: 12px;
            line-height: 1.45;
        }
        .topbar .admin-brand-decoration {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-left: 8px;
            color: #8ab5f0;
            opacity: .9;
            font-size: 28px;
            line-height: 1;
        }
        .topbar .admin-brand-pulse {
            font-size: 38px;
            font-weight: 400;
            transform: scaleX(1.25);
        }
        @media (max-width: 900px) {
            .topbar .admin-brand-decoration { display: none; }
        }
        @media (max-width: 700px) {
            .topbar .admin-brand-heading { gap: 10px; }
            .topbar .admin-brand-icon {
                width: 46px;
                height: 46px;
                min-width: 46px;
                border-radius: 13px;
                font-size: 23px;
            }
            .topbar .admin-brand-divider { height: 40px; }
            .topbar .admin-brand-copy h1 { font-size: 20px; }
            .topbar .admin-brand-copy p { font-size: 11px; }
        }
    </style>
</head>

<body>

<aside class="sidebar">
    <img src="../assets/images/meditrack_logo.png" alt="MediTrack Logo" class="sidebar-logo">
    <p class="portal">Admin Portal</p>

    <a href="dashboard.php">
        <span>⌂</span>
        Dashboard
    </a>

    <a href="staff.php">
        <span>♙</span>
        Manage Clinic Staff
    </a>

    <a href="doctors.php">
        <span>✚</span>
        Manage Doctors
    </a>

    <a href="schedules.php">
        <span>▦</span>
        Doctor Schedules
    </a>

    <a href="appointments.php">
        <span>▤</span>
        Appointments
    </a>

    <a href="reports.php" class="active">
        <span>▥</span>
        Reports
    </a>

    <a href="logout.php">
        <span>⇥</span>
        Logout
    </a>

    <div class="sidebar-footer-card">
        <div class="sidebar-footer-brand">
            <div class="sidebar-footer-icon" aria-hidden="true">✚</div>
            <div>
                <strong>MediTrack</strong>
                <small>Clinic Appointment &amp; Queue Tracking System</small>
            </div>
        </div>
        <div class="sidebar-footer-divider"></div>
        <div class="sidebar-footer-note">
            <span aria-hidden="true">♡</span>
            Healthcare Management Portal
        </div>
    </div>
</aside>

<main class="main">

    <div class="topbar">
        <div class="admin-brand-heading">
            <div class="admin-brand-icon" aria-hidden="true"><span>▥</span></div>
            <div class="admin-brand-divider" aria-hidden="true"></div>
            <div class="admin-brand-copy">
                <h1>Reports</h1>
                <p>View clinic performance and appointment statistics.</p>
            </div>
            <div class="admin-brand-decoration" aria-hidden="true">
                <span>♡</span><span class="admin-brand-pulse">⌁</span>
            </div>
        </div>

        <div class="topbar-actions">
            <div class="profile">
                <?php echo e($_SESSION['full_name']); ?>
                <br>
                <small>Administrator</small>
            </div>
            <a href="logout.php" class="topbar-logout">
                <span aria-hidden="true">⇥</span>
                Logout
            </a>
        </div>
    </div>

    <button class="print-btn" onclick="window.print()">
        Print Report
    </button>

    <div class="print-report-brand">
        <img src="../assets/images/meditrack_logo.png" alt="MediTrack Logo">
    </div>

    <div class="hero">
        <h2>Clinic Reports</h2>
        <p>Monitor clinic operations and review appointment performance.</p>
    </div>

    <div class="stats">

        <div class="stat-card">
            <p>Total Patients</p>
            <h2><?php echo e($totalPatients); ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Doctors</p>
            <h2><?php echo e($totalDoctors); ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Appointments</p>
            <h2><?php echo e($totalAppointments); ?></h2>
            <div class="stat-note"><?php echo ($startDate || $endDate) ? 'Selected date range' : 'All recorded appointments'; ?></div>
        </div>

        <div class="stat-card">
            <p>Completed Appointments</p>
            <h2><?php echo e($completedAppointments); ?></h2>
            <div class="stat-note"><?php echo e($completionRate); ?>% completion rate</div>
        </div>

    </div>

    <form class="filter-panel" method="GET" action="reports.php">
        <div class="filter-field">
            <label for="start_date">From date</label>
            <input type="date" id="start_date" name="start_date" value="<?php echo e($startDate); ?>">
        </div>
        <div class="filter-field">
            <label for="end_date">To date</label>
            <input type="date" id="end_date" name="end_date" value="<?php echo e($endDate); ?>">
        </div>
        <button type="submit" class="filter-submit">Apply Filter</button>
        <a href="reports.php" class="filter-reset">Reset</a>
    </form>

    <div class="analytics-grid">
        <section class="section">
            <h2>Monthly Appointment Trend</h2>
            <p style="color:#8794a8;font-size:12px;margin-top:-8px;">Appointments recorded over the latest six months.</p>
            <div class="trend-chart">
                <?php foreach ($monthlyTrend as $month): ?>
                    <div class="trend-column">
                        <span class="trend-value"><?php echo e($month['total']); ?></span>
                        <div class="trend-bar-wrap">
                            <div class="trend-bar" style="height:<?php echo max(3, ($month['total'] / $maxMonthly) * 100); ?>%;"></div>
                        </div>
                        <span class="trend-label"><?php echo e($month['label']); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="section">
            <h2>Appointment Completion</h2>
            <div class="completion-ring">
                <strong><?php echo e($completionRate); ?>%</strong>
            </div>
            <p class="completion-caption">
                <?php echo e($completedAppointments); ?> completed out of <?php echo e($totalAppointments); ?> appointments
            </p>
        </section>
    </div>

    <section class="section">
        <h2>Doctor Performance Overview</h2>
        <?php
            $doctorRows = [];
            $doctorMax = 1;
            if ($doctorReport) {
                while ($doctor = $doctorReport->fetch_assoc()) {
                    $doctorRows[] = $doctor;
                    $doctorMax = max($doctorMax, (int)$doctor['total_appointments']);
                }
            }
        ?>
        <?php if (count($doctorRows) > 0): ?>
            <div class="doctor-performance">
                <?php foreach ($doctorRows as $doctor): ?>
                    <div>
                        <div class="doctor-row-head">
                            <span><?php echo e($doctor['doctor_name']); ?> <span style="color:#98a3b4;">· <?php echo e($doctor['specialization']); ?></span></span>
                            <strong><?php echo e($doctor['total_appointments']); ?> appointments</strong>
                        </div>
                        <div class="doctor-track">
                            <div class="doctor-fill" style="width:<?php echo ((int)$doctor['total_appointments'] / $doctorMax) * 100; ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">No doctor performance data available.</div>
        <?php endif; ?>
    </section>

    <section class="section">
        <h2>Appointment Status Summary</h2>

        <table>
            <thead>
                <tr>
                    <th>Status</th>
                    <th>Total Appointments</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($statuses as $status): ?>
                <tr>
                    <td>
                        <span class="status <?php echo e($status); ?>">
                            <?php echo e($status); ?>
                        </span>
                    </td>
                    <td><?php echo e($statusCounts[$status]); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section class="section">
        <h2>Appointments by Doctor</h2>

        <table>
            <thead>
                <tr>
                    <th>Doctor</th>
                    <th>Specialization</th>
                    <th>Total Appointments</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($doctorReport && $doctorReport->num_rows > 0): ?>
                    <?php while ($doctor = $doctorReport->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo e($doctor['doctor_name']); ?></td>
                        <td><?php echo e($doctor['specialization']); ?></td>
                        <td><?php echo e($doctor['total_appointments']); ?></td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="3">No doctor records available.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </section>

    <section class="section">
        <h2>Appointment Records</h2>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Patient</th>
                    <th>Doctor</th>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>
                <?php if ($appointmentRecords && $appointmentRecords->num_rows > 0): ?>
                    <?php while ($appointment = $appointmentRecords->fetch_assoc()): ?>
                    <tr>
                        <td><?php echo e($appointment['appointment_id']); ?></td>
                        <td><?php echo e($appointment['patient_name']); ?></td>
                        <td><?php echo e($appointment['doctor_name']); ?></td>
                        <td><?php echo e(date('d M Y', strtotime($appointment['appointment_date']))); ?></td>
                        <td><?php echo e(date('h:i A', strtotime($appointment['appointment_time']))); ?></td>
                        <td>
                            <span class="status <?php echo e($appointment['appointment_status']); ?>">
                                <?php echo e($appointment['appointment_status']); ?>
                            </span>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6">No appointment records available.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </section>

    <footer>
        © 2026 MediTrack. All rights reserved.
    </footer>

</main>

</body>
</html>
