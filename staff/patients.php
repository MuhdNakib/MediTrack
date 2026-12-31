
<?php
session_start();
require_once "../config/database.php";

// Check user access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Clinic Staff') {
    header("Location: ../login.php");
    exit;
}

$staff_name = $_SESSION['full_name'];
$search = trim($_GET['search'] ?? '');
$selected_patient = null;

// Search patients
if ($search !== '') {
    $sql = "SELECT
                p.patient_id,
                u.full_name,
                u.email,
                u.phone_number,
                p.date_of_birth,
                p.gender,
                p.address
            FROM PATIENT p
            INNER JOIN USER u ON p.user_id = u.user_id
            WHERE u.full_name LIKE ? OR u.email LIKE ?
            ORDER BY p.patient_id DESC";

    $stmt = $conn->prepare($sql);
    $keyword = "%" . $search . "%";
    $stmt->bind_param("ss", $keyword, $keyword);
} else {
    $sql = "SELECT
                p.patient_id,
                u.full_name,
                u.email,
                u.phone_number,
                p.date_of_birth,
                p.gender,
                p.address
            FROM PATIENT p
            INNER JOIN USER u ON p.user_id = u.user_id
            ORDER BY p.patient_id DESC";

    $stmt = $conn->prepare($sql);
}

$stmt->execute();
$patients = $stmt->get_result();

// Total registered patients (independent of the current search).
$total_patient_result = $conn->query("SELECT COUNT(*) AS total FROM PATIENT");
$total_registered_patients = $total_patient_result
    ? (int) $total_patient_result->fetch_assoc()['total']
    : 0;


// View selected patient
if (isset($_GET['view'])) {
    $patient_id = filter_input(INPUT_GET, 'view', FILTER_VALIDATE_INT);

    if ($patient_id) {
        $view_sql = "SELECT
                        p.patient_id,
                        u.full_name,
                        u.email,
                        u.phone_number,
                        p.date_of_birth,
                        p.gender,
                        p.address
                     FROM PATIENT p
                     INNER JOIN USER u ON p.user_id = u.user_id
                     WHERE p.patient_id = ?";

        $view_stmt = $conn->prepare($view_sql);
        $view_stmt->bind_param("i", $patient_id);
        $view_stmt->execute();
        $selected_patient = $view_stmt->get_result()->fetch_assoc();
    }
}

function patientInitial($name) {
    return strtoupper(substr($name, 0, 1));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>MediTrack | Patient Management</title>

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
    position: sticky;
    top: 0;
    height: 100vh;
    align-self: flex-start;
    overflow: visible;
    box-sizing: border-box;

    width: 260px;
    background: linear-gradient(180deg, #172f61, #203f78);
    color: white;
    padding: 30px 20px;
    display: flex;
    flex-direction: column;
    flex-shrink: 0;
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
    flex: 0 0 auto;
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

/* WELCOME */
.welcome-section {
    background: linear-gradient(115deg, #1b376f, #3268bd);
    border-radius: 20px;
    padding: 35px;
    color: white;
    margin-bottom: 28px;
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

/* CONTENT PANEL */
.content-panel {
    background: white;
    border: 1px solid #edf0f6;
    padding: 25px;
    border-radius: 17px;
    margin-bottom: 24px;
    box-shadow: 0 5px 20px rgba(30, 55, 95, 0.045);
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

.panel-heading h2 {
    font-size: 17px;
    color: #293c59;
}

.patient-count {
    background: #eaf1ff;
    color: #3268bd;
    padding: 7px 13px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

/* SEARCH */
.search-form {
    display: flex;
    gap: 10px;
    margin: 22px 0;
}

.search-input {
    flex: 1;
    min-width: 0;
    padding: 13px 16px;
    border: 1px solid #e0e6f0;
    border-radius: 10px;
    background: #fafbfe;
    font-size: 13px;
    outline: none;
    transition: 0.2s;
}

.search-input:focus {
    border-color: #4c7fd0;
    background: white;
    box-shadow: 0 0 0 3px rgba(76, 127, 208, 0.1);
}

.search-btn,
.reset-btn,
.view-btn,
.back-btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    text-decoration: none;
    border: none;
    border-radius: 9px;
    padding: 12px 18px;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: 0.2s;
}

.search-btn {
    background: #244987;
    color: white;
}

.search-btn:hover {
    background: #3768b8;
}

.reset-btn {
    background: #edf1f7;
    color: #52627a;
}

.reset-btn:hover {
    background: #dfe6f1;
}

/* TABLE */
.table-container {
    width: 100%;
    overflow-x: auto;
}

.patient-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 700px;
}

.patient-table th {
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

.patient-table td {
    padding: 16px 13px;
    font-size: 12px;
    color: #526078;
    border-bottom: 1px solid #f0f2f6;
}

.patient-table tbody tr {
    transition: 0.2s;
}

.patient-table tbody tr:hover {
    background: #f8faff;
}

.patient-id {
    font-weight: 700;
    color: #3268bd !important;
}

.patient-name {
    font-weight: 650;
    color: #293c59 !important;
}

.gender-badge {
    display: inline-block;
    background: #edf3ff;
    color: #416bb2;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 650;
}

.view-btn {
    background: #eaf1ff;
    color: #3268bd;
    padding: 8px 14px;
}

.view-btn:hover {
    background: #3268bd;
    color: white;
}

/* PATIENT DETAILS */
.details-header {
    display: flex;
    align-items: center;
    gap: 17px;
    padding-bottom: 22px;
    border-bottom: 1px solid #edf0f6;
    margin-bottom: 22px;
}

.patient-avatar {
    width: 58px;
    height: 58px;
    border-radius: 17px;
    background: linear-gradient(135deg, #dce9ff, #bcd3ff);
    color: #244987;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 23px;
    font-weight: 750;
}

.details-header h2 {
    font-size: 19px;
    color: #293c59;
    margin-bottom: 5px;
}

.details-header p {
    font-size: 12px;
    color: #8995a8;
}

.details-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px;
}

.detail-item {
    background: #f7f9fd;
    border: 1px solid #edf0f6;
    padding: 17px;
    border-radius: 12px;
    min-width: 0;
}

.detail-item strong {
    display: block;
    margin-bottom: 8px;
    font-size: 11px;
    color: #8995a8;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}

.detail-item span {
    font-size: 13px;
    color: #293c59;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.back-btn {
    background: #244987;
    color: white;
    margin-top: 22px;
}

.back-btn:hover {
    background: #3768b8;
}

/* EMPTY STATE */
.empty-message {
    padding: 30px 15px !important;
    text-align: center;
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
    .dashboard-main {
        padding: 25px;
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

    .welcome-section {
        padding: 25px;
    }

    .welcome-section h1 {
        font-size: 22px;
    }
}

@media (max-width: 500px) {
    .search-form {
        flex-direction: column;
    }

    .details-grid {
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
.patient-directory-page .dashboard-topbar {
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

.patient-directory-page .staff-brand-copy h3 {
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
    .patient-directory-page .dashboard-topbar {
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

    .patient-directory-page .staff-brand-copy h3 {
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

@media (max-width: 500px) {
    .staff-topbar-actions { gap: 8px; }
    .staff-topbar-logout { padding: 9px 10px; font-size: 11px; }
}


/* Patient directory refinements */
.patient-directory-page .dashboard-topbar {
    padding: 2px 0 20px;
    margin-bottom: 24px;
    border-bottom: 1px solid #e7edf5;
}
.patient-directory-page .dashboard-topbar h3 {
    color: #183b70;
    font-size: 23px;
    font-weight: 750;
    letter-spacing: -.4px;
}
.patient-directory-page .staff-profile {
    background: #fff;
    border: 1px solid #e7edf6;
    border-radius: 13px;
    padding: 8px 14px 8px 8px;
    box-shadow: 0 5px 18px rgba(24,59,112,.045);
}
.patient-directory-page .welcome-section {
    position: relative;
    overflow: hidden;
    background: linear-gradient(115deg, #172f61 0%, #244987 58%, #3976c9 100%);
    border: 1px solid rgba(255,255,255,.12);
}
.patient-directory-page .welcome-section:after {
    content: "";
    position: absolute;
    width: 210px;
    height: 210px;
    right: 5%;
    top: -125px;
    border: 30px solid rgba(255,255,255,.075);
    border-radius: 50%;
    pointer-events: none;
}
.patient-directory-page .directory-stats {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin: 0 0 24px;
}
.patient-directory-page .directory-stat {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 19px 21px;
    background: #fff;
    border: 1px solid #e8edf5;
    border-radius: 15px;
    box-shadow: 0 6px 20px rgba(30,55,95,.045);
}
.patient-directory-page .directory-stat-icon {
    width: 44px;
    height: 44px;
    display: grid;
    place-items: center;
    flex: 0 0 44px;
    border-radius: 13px;
    background: #eaf1ff;
    color: #3268bd;
    font-size: 20px;
    font-weight: 800;
}
.patient-directory-page .directory-stat small {
    display: block;
    color: #7b8799;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .35px;
    text-transform: uppercase;
    margin-bottom: 5px;
}
.patient-directory-page .directory-stat strong {
    color: #243b60;
    font-size: 24px;
    font-weight: 800;
    line-height: 1.1;
}
.patient-directory-page .content-panel {
    border-radius: 17px;
    border-color: #e7edf5;
    box-shadow: 0 8px 26px rgba(30,55,95,.05);
}
.patient-directory-page .search-form {
    padding: 14px;
    background: #f7f9fd;
    border: 1px solid #edf1f7;
    border-radius: 12px;
}
.patient-directory-page .patient-table th {
    background: #f2f6fc;
    color: #52647d;
    font-size: 10px;
    letter-spacing: .55px;
}
.patient-directory-page .patient-table td {
    padding-top: 17px;
    padding-bottom: 17px;
}
.patient-directory-page .patient-table tbody tr:hover {
    background: #f6f9ff;
}
.patient-directory-page .patient-name {
    color: #203b63 !important;
}
.patient-directory-page .patient-count {
    background: #eaf1ff;
    border: 1px solid #dce8fb;
}
.patient-directory-page .details-header {
    align-items: center;
}
.patient-directory-page .patient-avatar {
    box-shadow: 0 5px 13px rgba(36,73,135,.12);
}
.patient-directory-page .detail-item {
    background: #f8faff;
}
.patient-directory-page .dashboard-footer {
    border-top: 1px solid #e9eef5;
    padding-top: 20px;
}
@media (max-width: 750px) {
    .patient-directory-page .directory-stats { grid-template-columns: 1fr; }
    .patient-directory-page .dashboard-topbar { flex-wrap: wrap; }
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

            <a href="dashboard.php" class="nav-link">
                <span>⌂</span>
                Dashboard
            </a>

            <a href="patients.php" class="nav-link active">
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

    <!-- MAIN -->
    <main class="dashboard-main patient-directory-page">

        <header class="dashboard-topbar">

            <div class="staff-brand-heading">
                <div class="staff-brand-icon" aria-hidden="true">✚</div>
                <div class="staff-brand-divider" aria-hidden="true"></div>
                <div class="staff-brand-copy">
                    <h3>Manage Patients</h3>
                    <p>View and manage registered patient information securely.</p>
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
                        <?php echo htmlspecialchars(patientInitial($staff_name)); ?>
                    </div>
                    <span><?php echo htmlspecialchars($staff_name); ?></span>
                </div>

                <a href="logout.php" class="staff-topbar-logout">
                    <span aria-hidden="true">⇥</span>
                    Logout
                </a>

            </div>

        </header>

        <!-- WELCOME -->
        <section class="welcome-section">

            <h1>Patient Management</h1>

            <p>
                View, search and manage registered patient information
                securely through MediTrack.
            </p>

        </section>

        <section class="directory-stats" aria-label="Patient directory statistics">
            <div class="directory-stat">
                <div class="directory-stat-icon">♙</div>
                <div>
                    <small>Total Registered Patients</small>
                    <strong><?php echo number_format($total_registered_patients); ?></strong>
                </div>
            </div>
            <div class="directory-stat">
                <div class="directory-stat-icon">⌕</div>
                <div>
                    <small>Patients Matching Search</small>
                    <strong><?php echo number_format($patients->num_rows); ?></strong>
                </div>
            </div>
        </section>

        <!-- SELECTED PATIENT DETAILS -->
        <?php if ($selected_patient): ?>

            <section class="content-panel">

                <div class="details-header">

                    <div class="patient-avatar">
                        <?php echo htmlspecialchars(patientInitial($selected_patient['full_name'])); ?>
                    </div>

                    <div>
                        <h2>
                            <?php echo htmlspecialchars($selected_patient['full_name']); ?>
                        </h2>

                        <p>
                            Patient ID:
                            #<?php echo htmlspecialchars($selected_patient['patient_id']); ?>
                        </p>
                    </div>

                </div>

                <div class="section-heading">
                    <h2>Personal Information</h2>
                    <p>Registered patient details</p>
                </div>

                <div class="details-grid">

                    <div class="detail-item">
                        <strong>Full Name</strong>
                        <span><?php echo htmlspecialchars($selected_patient['full_name']); ?></span>
                    </div>

                    <div class="detail-item">
                        <strong>Patient ID</strong>
                        <span>#<?php echo htmlspecialchars($selected_patient['patient_id']); ?></span>
                    </div>

                    <div class="detail-item">
                        <strong>Email Address</strong>
                        <span><?php echo htmlspecialchars($selected_patient['email']); ?></span>
                    </div>

                    <div class="detail-item">
                        <strong>Phone Number</strong>
                        <span><?php echo htmlspecialchars($selected_patient['phone_number'] ?? 'Not provided'); ?></span>
                    </div>

                    <div class="detail-item">
                        <strong>Date of Birth</strong>
                        <span><?php echo htmlspecialchars($selected_patient['date_of_birth'] ?? 'Not provided'); ?></span>
                    </div>

                    <div class="detail-item">
                        <strong>Gender</strong>
                        <span><?php echo htmlspecialchars($selected_patient['gender'] ?? 'Not provided'); ?></span>
                    </div>

                    <div class="detail-item">
                        <strong>Address</strong>
                        <span><?php echo htmlspecialchars($selected_patient['address'] ?? 'Not provided'); ?></span>
                    </div>

                </div>

                <a href="patients.php" class="back-btn">
                    ← Back to Patient List
                </a>

            </section>

        <?php elseif (isset($_GET['view'])): ?>

            <section class="content-panel">
                <p class="empty-message">Patient record not found.</p>

                <a href="patients.php" class="back-btn">
                    ← Back to Patient List
                </a>
            </section>

        <?php endif; ?>

        <!-- PATIENT LIST -->
        <section class="content-panel">

            <div class="panel-heading">

                <div>
                    <h2>Registered Patients</h2>
                    <p style="font-size:12px; color:#8995a8; margin-top:6px;">
                        View and search all patients registered in MediTrack.
                    </p>
                </div>

                <span class="patient-count">
                    <?php echo $patients->num_rows; ?> RECORDS FOUND
                </span>

            </div>

            <!-- SEARCH -->
            <form method="GET" action="patients.php" class="search-form">

                <input
                    type="text"
                    name="search"
                    class="search-input"
                    placeholder="Search by patient name or email..."
                    value="<?php echo htmlspecialchars($search); ?>"
                >

                <button type="submit" class="search-btn">
                    Search
                </button>

                <a href="patients.php" class="reset-btn">
                    Reset
                </a>

            </form>

            <!-- TABLE -->
            <div class="table-container">

                <table class="patient-table">

                    <thead>
                        <tr>
                            <th>Patient ID</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Phone Number</th>
                            <th>Gender</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($patients->num_rows > 0): ?>

                        <?php while ($patient = $patients->fetch_assoc()): ?>

                            <tr>

                                <td class="patient-id">
                                    #<?php echo htmlspecialchars($patient['patient_id']); ?>
                                </td>

                                <td class="patient-name">
                                    <?php echo htmlspecialchars($patient['full_name']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($patient['email']); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($patient['phone_number'] ?? '-'); ?>
                                </td>

                                <td>
                                    <span class="gender-badge">
                                        <?php echo htmlspecialchars($patient['gender'] ?? '-'); ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        href="patients.php?view=<?php echo (int)$patient['patient_id']; ?>"
                                        class="view-btn"
                                    >
                                        View Details →
                                    </a>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="empty-message">
                                No patient records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer class="dashboard-footer">
            © 2026 MediTrack. All rights reserved.
        </footer>

    </main>

</div>

</body>
</html>
