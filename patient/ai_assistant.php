<?php
session_start();

require_once '../config/database.php';

// Check login session
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// Patient access only
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'Patient') {
    header("Location: ../login.php");
    exit;
}

$full_name = htmlspecialchars($_SESSION['full_name'] ?? 'Patient');
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>MediTrack - AI Assistant</title>

<link rel="stylesheet" href="../assets/css/style.css?v=2">

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --mt-navy: #102653;
    --mt-blue: #2456b3;
    --mt-blue-2: #3979df;
    --mt-cyan: #69c7f2;
    --mt-ink: #172b4d;
    --mt-muted: #8291a8;
    --mt-line: #e5ebf5;
    --mt-bg: #f3f6fc;
}
* { box-sizing: border-box; }
body {
    margin: 0;
    font-family: 'Inter', sans-serif;
    color: var(--mt-ink);
    background: var(--mt-bg);
}
.ai-layout {
    display: flex;
    min-height: 100vh;
    background:
        radial-gradient(ellipse at 78% 0%, rgba(84,144,235,.15), transparent 32%),
        radial-gradient(ellipse at 45% 100%, rgba(103,198,235,.08), transparent 38%),
        #f4f7fc;
}
.ai-sidebar {
    width: 258px;
    flex-shrink: 0;
    height: 100vh;
    min-height: 100vh;
    align-self: flex-start;
    position: sticky;
    top: 0;
    overflow: visible;
    box-sizing: border-box;
    background: linear-gradient(165deg, #193b7b 0%, #122a5c 54%, #10234e 100%);
    color: #fff;
    display: flex;
    flex-direction: column;
    padding: 27px 17px 21px;
    z-index: 2;
    box-shadow: 12px 0 36px rgba(13,34,76,.12);
}
.ai-sidebar::before {
    content: "";
    position: absolute;
    width: 210px;
    height: 210px;
    top: -115px;
    left: -105px;
    border: 1px solid rgba(255,255,255,.09);
    border-radius: 50%;
    box-shadow: 0 0 0 25px rgba(255,255,255,.025), 0 0 0 52px rgba(255,255,255,.02);
    pointer-events: none;
}
.ai-brand {
    position: relative;
    padding: 5px 12px 29px;
    border-bottom: 1px solid rgba(255,255,255,.13);
    margin-bottom: 25px;
}
.ai-brand img {
    width: 108px;
    height: 108px;
    object-fit: contain;
    display: block;
    background: #ffffff;
    border-radius: 5px;
    padding: 5px;
    margin-bottom: 15px;
}
.ai-brand p {
    margin: 0;
    font-size: 11px;
    color: #c5d7fb;
    letter-spacing: .25px;
}
.ai-nav { display: flex; flex: 0 0 auto; flex-direction: column; gap: 4px; }
.ai-nav a {
    display: flex;
    align-items: center;
    gap: 13px;
    min-height: 47px;
    padding: 0 14px;
    color: #dce7ff;
    text-decoration: none;
    border: 1px solid transparent;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 500;
    transition: .22s ease;
}
.ai-nav a span { width: 19px; text-align: center; font-size: 16px; }
.ai-nav a:hover {
    color: #fff;
    background: rgba(255,255,255,.09);
    border-color: rgba(255,255,255,.07);
    transform: translateX(3px);
}
.ai-nav a.active {
    color: #fff;
    background: linear-gradient(105deg, rgba(124,171,255,.28), rgba(255,255,255,.10));
    border-color: rgba(166,198,255,.18);
    box-shadow: inset 3px 0 #91c4ff, 0 7px 20px rgba(5,19,48,.12);
}
.ai-sidebar-footer {
    margin-top: auto;
    flex: 0 0 auto;
    padding: 19px 12px 0;
    border-top: 1px solid rgba(255,255,255,.13);
    font-size: 10px;
    color: #c5d7fb;
    line-height: 1.8;
}
.ai-main {
    flex: 1;
    min-width: 0;
    padding: 28px clamp(18px, 2.6vw, 40px);
    display: flex;
    flex-direction: column;
}
.ai-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin: 0 auto 20px;
    width: 100%;
    max-width: 1300px;
}
.ai-topbar h2 {
    margin: 0 0 6px;
    color: #172f59;
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -.8px;
}
.ai-topbar p { margin: 0; color: #8493aa; font-size: 12px; }
.ai-user {
    padding: 10px 16px;
    border: 1px solid rgba(224,232,244,.95);
    border-radius: 30px;
    background: rgba(255,255,255,.82);
    color: #52627a;
    font-size: 12px;
    font-weight: 600;
    box-shadow: 0 7px 22px rgba(27,53,99,.055);
    backdrop-filter: blur(12px);
}
.ai-chat-container {
    flex: 1;
    min-height: 570px;
    max-width: 1300px;
    width: 100%;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    background: rgba(255,255,255,.96);
    border: 1px solid rgba(222,231,245,.95);
    border-radius: 23px;
    box-shadow: 0 22px 65px rgba(26,53,105,.10), 0 3px 10px rgba(26,53,105,.035);
    backdrop-filter: blur(16px);
}
.ai-chat-header {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 20px 27px;
    min-height: 88px;
    color: white;
    background: linear-gradient(112deg, #173879 0%, #2455a8 52%, #3479d5 100%);
}
.ai-chat-header::before,
.ai-chat-header::after {
    content: "";
    position: absolute;
    z-index: -1;
    border: 1px solid rgba(255,255,255,.13);
    border-radius: 50%;
    pointer-events: none;
}
.ai-chat-header::before {
    width: 245px; height: 245px; right: 6%; top: -177px;
    box-shadow: 0 0 0 26px rgba(255,255,255,.035), 0 0 0 55px rgba(255,255,255,.025);
}
.ai-chat-header::after {
    width: 115px; height: 115px; right: 24%; bottom: -91px;
    border-color: rgba(255,255,255,.10);
}
.ai-avatar {
    width: 49px; height: 49px; flex: 0 0 49px;
    display: flex; align-items: center; justify-content: center;
    border: 1px solid rgba(255,255,255,.24);
    border-radius: 16px;
    background: linear-gradient(145deg, rgba(255,255,255,.25), rgba(255,255,255,.09));
    box-shadow: inset 0 1px 0 rgba(255,255,255,.18), 0 8px 20px rgba(9,31,75,.12);
    font-size: 23px;
}
.ai-chat-header h3 { margin: 0 0 5px; font-size: 14px; font-weight: 700; letter-spacing: .1px; }
.ai-chat-header p { margin: 0; color: #d9e8ff; font-size: 10px; }
.ai-chat-header .ai-status { margin-left: auto; box-shadow: 0 5px 15px rgba(8,33,71,.10); }
.ai-status {
    display: inline-flex; align-items: center; gap: 8px;
    padding: 8px 14px; border: 1px solid rgba(255,255,255,.65);
    border-radius: 30px; background: rgba(242,255,248,.97);
    color: #13845a; font-size: 10px; font-weight: 700; white-space: nowrap;
}
.ai-status span {
    width: 7px; height: 7px; border-radius: 50%; background: #20a56d;
    box-shadow: 0 0 0 4px rgba(32,165,109,.12);
}

/* Fill the chat canvas with a deliberate dashboard-style empty state */
.ai-chat-body {
    position: relative;
    isolation: isolate;
    flex: 1;
    min-height: 390px;
    padding: 27px clamp(22px, 4vw, 48px) 34px;
    overflow-y: auto;
    scroll-behavior: smooth;
    background:
        radial-gradient(ellipse at 50% 0%, rgba(220,234,255,.72), transparent 48%),
        radial-gradient(ellipse at 100% 100%, rgba(228,244,255,.48), transparent 35%),
        linear-gradient(135deg, #fbfcff 0%, #f7faff 55%, #fbfdff 100%);
}
.ai-chat-body::before {
    content: "YOUR HEALTHCARE COMPANION     •     APPOINTMENTS     •     QUEUE UPDATES     •     VISIT HISTORY";
    display: block;
    width: fit-content;
    max-width: 100%;
    margin: 0 auto 19px;
    padding: 9px 17px;
    border: 1px solid rgba(196,215,246,.72);
    border-radius: 30px;
    background: rgba(255,255,255,.72);
    color: #6d83a6;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 1.05px;
    text-align: center;
    box-shadow: 0 5px 18px rgba(35,76,145,.045);
}
.ai-welcome {
    max-width: 720px;
    margin: 5px auto 25px;
    padding: 23px 28px 21px;
    text-align: center;
    border: 1px solid rgba(224,233,247,.85);
    border-radius: 21px;
    background: linear-gradient(145deg, rgba(255,255,255,.94), rgba(246,249,255,.88));
    box-shadow: 0 10px 28px rgba(37,72,128,.055), inset 0 1px 0 #fff;
}
.ai-welcome-icon {
    width: 66px; height: 66px;
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto 15px;
    border: 1px solid #dce8ff;
    border-radius: 21px;
    background: linear-gradient(145deg, #f0f5ff, #dfeaff);
    color: #2456a7;
    font-size: 29px;
    box-shadow: 0 10px 23px rgba(47,91,167,.12), inset 0 1px 0 #fff;
}
.ai-welcome h2 {
    margin: 0 0 9px;
    color: #1b3155;
    font-size: 23px;
    font-weight: 800;
    letter-spacing: -.7px;
}
.ai-welcome p {
    margin: 0;
    color: #8291a8;
    font-size: 12px;
    line-height: 1.85;
}
.ai-suggestions {
    max-width: 850px;
    margin: 0 auto 8px;
    padding: 19px 21px 21px;
    border: 1px solid rgba(224,233,247,.9);
    border-radius: 19px;
    background: rgba(255,255,255,.78);
    box-shadow: 0 9px 25px rgba(37,72,128,.045);
}
.ai-suggestions h4 {
    margin: 0 0 15px;
    color: #526783;
    font-size: 11px;
    font-weight: 700;
    text-align: center;
}
.suggestion-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}
.suggestion-btn {
    min-height: 62px;
    padding: 14px 16px;
    border: 1px solid #e3eaf5;
    border-radius: 14px;
    background: linear-gradient(145deg, #fff, #f9fbff);
    color: #405571;
    cursor: pointer;
    text-align: left;
    font-size: 11px;
    line-height: 1.6;
    box-shadow: 0 4px 13px rgba(27,53,99,.025);
    transition: .22s ease;
}
.suggestion-btn:hover {
    border-color: #a9c5f2;
    background: #fff;
    color: #2456a7;
    transform: translateY(-3px);
    box-shadow: 0 11px 24px rgba(40,86,166,.10);
}
.ai-message { display: flex; align-items: flex-start; gap: 11px; margin-bottom: 20px; }
.ai-message.user { justify-content: flex-end; }
.message-avatar {
    width: 36px; height: 36px; flex: 0 0 36px;
    display: flex; align-items: center; justify-content: center;
    border: 1px solid #e1eaff; border-radius: 12px;
    background: linear-gradient(145deg, #f0f5ff, #e5eeff); color: #2456a7;
}
.message-content {
    max-width: 75%; padding: 14px 17px;
    border: 1px solid #e6ecf5; border-radius: 5px 16px 16px 16px;
    background: #fff; color: #34445d; font-size: 12px; line-height: 1.85;
    white-space: normal; overflow-wrap: anywhere;
    box-shadow: 0 5px 16px rgba(27,53,99,.045);
}
.message-content p { margin: 0 0 9px; }
.message-content p:last-child { margin-bottom: 0; }
.message-content ul, .message-content ol { margin: 5px 0 10px; padding-left: 22px; }
.message-content li { margin: 3px 0; padding-left: 2px; }
.message-content strong { color: #203d78; font-weight: 700; }
.message-content code { padding: 2px 5px; border-radius: 5px; background: rgba(36,74,156,.09); font-family: Consolas, monospace; }
.ai-message.user .message-content {
    border: 0; border-radius: 16px 5px 16px 16px;
    background: linear-gradient(135deg, #2456ad, #397bdc);
    color: #fff; box-shadow: 0 8px 20px rgba(36,86,179,.20);
}
.ai-input-area {
    padding: 18px 24px 16px;
    border-top: 1px solid #eaf0f7;
    background: rgba(255,255,255,.98);
}
.ai-input-wrapper {
    display: flex; align-items: center; gap: 11px;
    padding: 7px 8px 7px 18px;
    border: 1px solid #dfe7f3; border-radius: 16px;
    background: #fbfcff; box-shadow: 0 5px 17px rgba(27,53,99,.035);
    transition: border-color .2s ease, box-shadow .2s ease, background .2s ease;
}
.ai-input-wrapper:focus-within {
    border-color: #8fb2ed; background: #fff;
    box-shadow: 0 0 0 4px rgba(57,121,223,.10), 0 7px 20px rgba(27,53,99,.05);
}
.ai-input-wrapper input {
    flex: 1; min-width: 0; padding: 11px 0;
    border: 0; outline: 0; background: transparent;
    color: #263955; font-family: inherit; font-size: 12px;
}
.ai-input-wrapper input::placeholder { color: #9aa8bb; }
.ai-send-btn {
    width: 45px; height: 45px; flex: 0 0 45px;
    border: 0; border-radius: 13px;
    background: linear-gradient(145deg, #2456ad, #3c7ee0);
    color: #fff; font-size: 19px; cursor: pointer;
    box-shadow: 0 7px 16px rgba(36,86,179,.23);
    transition: transform .2s ease, box-shadow .2s ease, filter .2s ease;
}
.ai-send-btn:hover { transform: translateY(-2px); filter: brightness(1.06); box-shadow: 0 10px 21px rgba(36,86,179,.28); }
.ai-send-btn:disabled { opacity: .5; cursor: not-allowed; transform: none; }
.ai-disclaimer { margin: 11px 0 0; color: #9aa6b7; font-size: 9px; text-align: center; }
.ai-clear-btn {
    border: 1px solid #dfe6f0; background: white; color: #60718a;
    padding: 8px 12px; border-radius: 8px; font-size: 10px; cursor: pointer;
}
.ai-clear-btn:hover { border-color: #315eb3; color: #244a9c; }
@media (min-width: 1100px) and (min-height: 760px) {
    .ai-main { padding-top: 22px; padding-bottom: 22px; }
    .ai-topbar { margin-bottom: 15px; }
    .ai-chat-body { display: flex; flex-direction: column; justify-content: center; }
    .ai-chat-body::before { margin-bottom: 14px; }
    .ai-welcome { margin-top: 0; margin-bottom: 17px; padding-top: 19px; padding-bottom: 18px; }
    .ai-welcome-icon { width: 60px; height: 60px; margin-bottom: 11px; }
    .ai-suggestions { padding-top: 15px; padding-bottom: 17px; }
    .suggestion-btn { min-height: 58px; }
}
@media (max-width: 850px) {
    .ai-sidebar { width: 75px; padding: 20px 10px; }
    .ai-brand h2 { font-size: 15px; }
    .ai-brand p, .ai-nav a span, .ai-nav a:not(.active), .ai-sidebar-footer { display: none; }
    .ai-nav a { justify-content: center; padding: 13px 5px; font-size: 0; }
    .ai-nav a.active { font-size: 0; }
    .ai-main { padding: 18px; }
}
@media (max-width: 550px) {
    .ai-main { padding: 12px; }
    .ai-topbar { flex-wrap: wrap; }
    .ai-chat-container { min-height: 570px; border-radius: 17px; }
    .ai-chat-header { padding: 15px; }
    .ai-chat-body { padding: 17px 13px; }
    .ai-chat-body::before { font-size: 7px; letter-spacing: .45px; padding: 8px 10px; }
    .ai-welcome { margin: 4px auto 17px; padding: 19px 14px; }
    .ai-welcome h2 { font-size: 20px; }
    .ai-suggestions { padding: 15px 12px; }
    .suggestion-grid { grid-template-columns: 1fr; }
    .message-content { max-width: 86%; }
    .ai-input-area { padding: 14px 12px; }
}

/* Patient Portal branded heading — top-left only */
.ai-topbar .patient-brand-heading {
    display: flex;
    align-items: center;
    gap: 17px;
    min-width: 0;
}
.ai-topbar .patient-brand-icon {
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
.ai-topbar .patient-brand-divider {
    width: 2px;
    height: 48px;
    flex-shrink: 0;
    border-radius: 2px;
    background: #c8d8ef;
}
.ai-topbar .patient-brand-copy { min-width: 0; }
.ai-topbar .patient-brand-copy h2 {
    margin: 0 0 5px;
    color: #183b70;
    font-size: 23px;
    font-weight: 800;
    letter-spacing: -.55px;
    line-height: 1.2;
}
.ai-topbar .patient-brand-copy p {
    margin: 0;
    color: #62748f;
    font-size: 12px;
    line-height: 1.45;
}
.ai-topbar .patient-brand-decoration {
    display: flex;
    align-items: center;
    gap: 5px;
    margin-left: 8px;
    color: #8ab5f0;
    opacity: .9;
    font-size: 28px;
    line-height: 1;
}
.ai-topbar .patient-brand-pulse {
    font-size: 38px;
    font-weight: 400;
    transform: scaleX(1.25);
}
@media (max-width: 900px) {
    .ai-topbar .patient-brand-decoration { display: none; }
}
@media (max-width: 650px) {
    .ai-topbar .patient-brand-heading { gap: 10px; }
    .ai-topbar .patient-brand-icon {
        width: 46px;
        height: 46px;
        min-width: 46px;
        border-radius: 13px;
        font-size: 25px;
    }
    .ai-topbar .patient-brand-divider { height: 40px; }
    .ai-topbar .patient-brand-copy h2 { font-size: 18px; }
    .ai-topbar .patient-brand-copy p { font-size: 11px; }
}

/* Conversation notice modal */
.ai-notice-overlay {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(12, 29, 60, .58);
    backdrop-filter: blur(5px);
}
.ai-notice-overlay[hidden] { display: none; }
.ai-notice-modal {
    width: min(100%, 440px);
    padding: 28px;
    border: 1px solid #e1e9f6;
    border-radius: 20px;
    background: #fff;
    text-align: center;
    box-shadow: 0 24px 70px rgba(8, 25, 57, .25);
    animation: aiNoticeIn .22s ease-out;
}
@keyframes aiNoticeIn {
    from { opacity: 0; transform: translateY(10px) scale(.98); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}
.ai-notice-icon {
    width: 58px;
    height: 58px;
    display: grid;
    place-items: center;
    margin: 0 auto 15px;
    border-radius: 18px;
    background: #fff5df;
    color: #a66a08;
    font-size: 27px;
}
.ai-notice-modal h3 {
    margin: 0 0 10px;
    color: #193968;
    font-size: 20px;
}
.ai-notice-modal p {
    margin: 0;
    color: #66758d;
    font-size: 13px;
    line-height: 1.7;
}
.ai-notice-actions {
    display: flex;
    justify-content: center;
    margin-top: 22px;
}
.ai-notice-btn {
    border: 0;
    border-radius: 10px;
    padding: 11px 22px;
    background: linear-gradient(135deg, #2456ad, #397bdc);
    color: #fff;
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 7px 16px rgba(36, 86, 179, .2);
}
.ai-notice-btn:hover { filter: brightness(1.06); transform: translateY(-1px); }
@media (max-width: 550px) {
    .ai-notice-modal { padding: 23px 19px; }
    .ai-notice-modal h3 { font-size: 18px; }
}
</style>

</head>


<body>

<div class="ai-notice-overlay" id="aiNoticeOverlay" role="dialog" aria-modal="true" aria-labelledby="aiNoticeTitle">
    <div class="ai-notice-modal">
        <div class="ai-notice-icon" aria-hidden="true">⚠</div>
        <h3 id="aiNoticeTitle">Before You Start</h3>
        <p>
            Your AI Assistant conversation is temporary and may not be saved.
            If you navigate to another page or leave the AI Assistant, your
            current conversation may be lost. Please finish or note down any
            important information before leaving this page.
        </p>
        <div class="ai-notice-actions">
            <button type="button" class="ai-notice-btn" id="aiNoticeContinue">Got it, continue</button>
        </div>
    </div>
</div>


<div class="ai-layout">

    <!-- SIDEBAR -->

    <aside class="ai-sidebar">

        <div class="ai-brand">
            <img
                src="../assets/images/meditrack_logo.png"
                alt="MediTrack Logo"
            >
            <p>Patient Portal</p>
        </div>

        <nav class="ai-nav">

            <a href="dashboard.php">
                <span>⌂</span> Dashboard
            </a>

            <a href="appointments.php">
                <span>▣</span> Book Appointment
            </a>

            <a href="my_appointments.php">
                <span>▤</span> My Appointments
            </a>

            <a href="queue.php">
                <span>☷</span> Queue Status
            </a>

            <a href="visit_history.php">
                <span>◷</span> Visit History
            </a>

            <a href="notifications.php">
                <span>♧</span> Notifications
            </a>

            <a href="ai_assistant.php" class="active">
                <span>✦</span> AI Assistant
            </a>

            <a href="logout.php">
                <span>⇥</span> Logout
            </a>

        </nav>

        <div class="ai-sidebar-footer">
            Clinic Appointment and Queue Tracking System
        </div>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="ai-main">

        <header class="ai-topbar">

            <div class="patient-brand-heading">
                <div class="patient-brand-icon" aria-hidden="true"><span>✦</span></div>
                <div class="patient-brand-divider" aria-hidden="true"></div>
                <div class="patient-brand-copy">
                    <h2>AI Assistant</h2>
                    <p>Your virtual assistant for MediTrack.</p>
                </div>
                <div class="patient-brand-decoration" aria-hidden="true">
                    <span>♡</span><span class="patient-brand-pulse">⌁</span>
                </div>
            </div>

            <div class="ai-user">
                Welcome, <?php echo $full_name; ?>
            </div>

        </header>


        <!-- CHAT CONTAINER -->

        <section class="ai-chat-container">

            <div class="ai-chat-header">

                <div class="ai-avatar">✦</div>

                <div>
                    <h3>MediTrack AI Assistant</h3>
                    <p>Patient Support Assistant</p>
                </div>

                <div class="ai-status">
                    <span></span> Gemini AI
                </div>

            </div>


            <div class="ai-chat-body" id="chatBody">

                <div class="ai-welcome" id="welcomeMessage">

                    <div class="ai-welcome-icon">✦</div>

                    <h2>Hello, <?php echo $full_name; ?>!</h2>

                    <p>
                        Welcome to MediTrack AI Assistant.
                        I am here to help you understand how to use
                        MediTrack, manage appointments and check
                        your queue information.
                    </p>

                </div>


                <div class="ai-suggestions" id="suggestions">

                    <h4>How can I help you today?</h4>

                    <div class="suggestion-grid">

                        <button class="suggestion-btn"
                            onclick="useSuggestion('How do I book an appointment?')">
                            📅 How do I book an appointment?
                        </button>

                        <button class="suggestion-btn"
                            onclick="useSuggestion('How can I check my queue status?')">
                            🕒 How can I check my queue status?
                        </button>

                        <button class="suggestion-btn"
                            onclick="useSuggestion('What does Pending appointment mean?')">
                            ℹ What does Pending mean?
                        </button>

                        <button class="suggestion-btn"
                            onclick="useSuggestion('Where can I view my visit history?')">
                            📋 Where can I view my visit history?
                        </button>

                    </div>

                </div>

            </div>


            <!-- INPUT -->

            <div class="ai-input-area">

                <div class="ai-input-wrapper">

                    <input
                        type="text"
                        id="userInput"
                        placeholder="Ask MediTrack Assistant..."
                        maxlength="1000"
                        autocomplete="off"
                    >

                    <button
                        type="button"
                        class="ai-send-btn"
                        id="sendButton"
                        onclick="sendMessage()"
                        aria-label="Send message"
                    >
                        ➤
                    </button>

                </div>

                <p class="ai-disclaimer">
                    AI-powered support for MediTrack.
                    Do not enter sensitive personal or medical information.
                </p>

            </div>

        </section>

    </main>

</div>


<script>

const chatBody = document.getElementById("chatBody");
const userInput = document.getElementById("userInput");
const sendButton = document.getElementById("sendButton");

// Escape HTML first so AI responses cannot inject unsafe HTML or JavaScript.
function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, function(character) {
        const entities = {
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#39;"
        };
        return entities[character];
    });
}

// Convert a small, safe subset of Markdown into readable chat formatting.
function renderMarkdown(message) {
    const lines = escapeHtml(message).replace(/\r/g, "").split("\n");
    let html = "";
    let listType = null;
    let itemOpen = false;

    function closeList() {
        if (itemOpen) {
            html += "</li>";
            itemOpen = false;
        }

        if (listType) {
            html += listType === "ul" ? "</ul>" : "</ol>";
            listType = null;
        }
    }

    function formatInline(text) {
        return text
            .replace(/`([^`]+)`/g, "<code>$1</code>")
            .replace(/\*\*(.+?)\*\*/g, "<strong>$1</strong>")
            .replace(/\*(.+?)\*/g, "<em>$1</em>");
    }

    lines.forEach(function(line) {
        const trimmed = line.trim();
        const bullet = line.match(/^\s*[-*]\s+(.+)$/);
        const numbered = line.match(/^\s*\d+[.)]\s+(.+)$/);

        // Keep blank lines inside a list so descriptions stay with their item.
        if (trimmed === "") {
            if (!listType) {
                // Do not create empty paragraphs.
                return;
            }
            return;
        }

        if (bullet || numbered) {
            const nextType = bullet ? "ul" : "ol";

            if (listType !== nextType) {
                closeList();
                listType = nextType;
                html += nextType === "ul" ? "<ul>" : "<ol>";
            } else if (itemOpen) {
                html += "</li>";
                itemOpen = false;
            }

            html += "<li>" + formatInline((bullet || numbered)[1]);
            itemOpen = true;
            return;
        }

        // A paragraph immediately following a list item is its explanation.
        if (listType && itemOpen) {
            html += "<p class=\"list-description\">" + formatInline(trimmed) + "</p>";
            return;
        }

        closeList();
        html += "<p>" + formatInline(trimmed) + "</p>";
    });

    closeList();
    return html;
}

function addMessage(message, sender) {
    const row = document.createElement("div");
    row.className = "ai-message " + sender;

    if (sender === "bot") {
        const avatar = document.createElement("div");
        avatar.className = "message-avatar";
        avatar.textContent = "✦";
        row.appendChild(avatar);
    }

    const content = document.createElement("div");
    content.className = "message-content";

    if (sender === "bot") {
        content.innerHTML = renderMarkdown(message);
    } else {
        content.textContent = message;
    }

    row.appendChild(content);
    chatBody.appendChild(row);
    chatBody.scrollTop = chatBody.scrollHeight;
}

async function sendMessage() {
    const message = userInput.value.trim();

    if (message === "" || sendButton.disabled) {
        return;
    }

    // Hide the welcome message and suggested questions after the first message.
    const welcome = document.getElementById("welcomeMessage");
    const suggestions = document.getElementById("suggestions");

    if (welcome) welcome.style.display = "none";
    if (suggestions) suggestions.style.display = "none";

    addMessage(message, "user");
    userInput.value = "";
    sendButton.disabled = true;

    // Add a temporary loading message while Gemini generates a reply.
    addMessage("MediTrack AI is thinking...", "bot");
    const loadingMessage = chatBody.lastElementChild.querySelector(".message-content");

    try {
        const response = await fetch("../api/ai_chat.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify({ message: message })
        });

        const data = await response.json();

        if (!response.ok || !data.success) {
            loadingMessage.textContent = data.reply ||
                "The AI service is unavailable. Please try again.";
        } else {
            loadingMessage.innerHTML = renderMarkdown(data.reply);
        }

    } catch (error) {
        loadingMessage.textContent =
            "Unable to connect to MediTrack AI. Please try again.";

    } finally {
        sendButton.disabled = false;
        userInput.focus();
        chatBody.scrollTop = chatBody.scrollHeight;
    }
}

function useSuggestion(message) {
    userInput.value = message;
    sendMessage();
}

userInput.addEventListener("keydown", function(event) {
    if (event.key === "Enter") {
        event.preventDefault();
        sendMessage();
    }
});


// Show the first-visit notice and warn before leaving the AI Assistant page.
const aiNoticeOverlay = document.getElementById("aiNoticeOverlay");
const aiNoticeContinue = document.getElementById("aiNoticeContinue");

if (aiNoticeContinue && aiNoticeOverlay) {
    aiNoticeContinue.addEventListener("click", function() {
        aiNoticeOverlay.hidden = true;
        userInput.focus();
    });
}

document.querySelectorAll(".ai-nav a").forEach(function(link) {
    link.addEventListener("click", function(event) {
        const destination = link.getAttribute("href") || "";
        if (destination !== "ai_assistant.php") {
            const confirmed = window.confirm(
                "Your current AI Assistant conversation may be lost when you leave this page. Do you want to continue to another page?"
            );
            if (!confirmed) {
                event.preventDefault();
            }
        }
    });
});
</script>

</body>
</html>
