<?php
session_start();
require_once 'config/database.php';

$error = "";
$message = "";
$email = "";
$resetLink = "";

// Demo-only recovery: the temporary link is displayed on screen instead of emailed.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? "");

    if ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid registered email address.";
    } else {
        $stmt = $conn->prepare("SELECT user_id FROM `user` WHERE email = ? AND role = 'Patient' AND account_status = 'Active' LIMIT 1");

        if (!$stmt) {
            $error = "Unable to process your request. Please try again.";
        } else {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result && $result->num_rows === 1) {
                $user = $result->fetch_assoc();
                $userId = (int)$user["user_id"];
                $token = bin2hex(random_bytes(32));
                $tokenHash = hash("sha256", $token);
                // Let MySQL calculate expiry using the same clock as reset_password.php (NOW()).
                $deleteStmt = $conn->prepare("DELETE FROM password_reset_tokens WHERE user_id = ?");
                if ($deleteStmt) {
                    $deleteStmt->bind_param("i", $userId);
                    $deleteStmt->execute();
                    $deleteStmt->close();

                    $insertStmt = $conn->prepare("INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))");
                    if ($insertStmt) {
                        $insertStmt->bind_param("is", $userId, $tokenHash);
                        if ($insertStmt->execute()) {
                            $resetLink = "reset_password.php?token=" . urlencode($token);
                            $message = "A reset link has been generated for this FYP demonstration. It expires in 15 minutes.";
                        } else {
                            $error = "Unable to generate a reset link. Please try again.";
                        }
                        $insertStmt->close();
                    } else {
                        $error = "Unable to generate a reset link. Please try again.";
                    }
                } else {
                    $error = "Unable to generate a reset link. Please try again.";
                }
            } else {
                $message = "If an active Patient account matches that email, a reset link can be generated.";
            }
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>MediTrack | Forgot Password</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:28px;font-family:Inter,sans-serif;color:#1b2f50;background:linear-gradient(135deg,#f7faff,#edf3fb)}
.reset-shell{width:100%;max-width:1040px;min-height:570px;display:grid;grid-template-columns:.9fr 1.1fr;overflow:hidden;border:1px solid #e1e9f4;border-radius:24px;background:#fff;box-shadow:0 28px 80px rgba(25,47,86,.12)}
.brand-panel{position:relative;display:flex;flex-direction:column;justify-content:space-between;padding:48px;overflow:hidden;color:#fff;background:linear-gradient(148deg,#172f70 0%,#244a9c 58%,#3476bd 100%)}
.brand-panel:before,.brand-panel:after{content:"";position:absolute;border-radius:50%;background:rgba(255,255,255,.055);pointer-events:none}
.brand-panel:before{width:330px;height:330px;top:-135px;right:-140px}.brand-panel:after{width:250px;height:250px;bottom:-120px;left:-110px}
.brand-content,.brand-footer{position:relative;z-index:1}
.brand-logo{display:flex;align-items:center;gap:17px}
.brand-logo img{width:105px;height:105px;flex:0 0 105px;object-fit:contain;padding:6px;border-radius:16px;background:#fff;box-shadow:0 12px 28px rgba(5,20,55,.2)}
.brand-kicker{display:block;margin-bottom:8px;color:#bfeaff;font-size:9px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}
.brand-copy h1{margin-bottom:7px;font-size:22px;line-height:1.2}.brand-copy p{color:#dceaff;font-size:11px;line-height:1.65}
.brand-message{margin-top:55px;max-width:390px}
.eyebrow{display:inline-block;margin-bottom:19px;padding:8px 12px;border:1px solid rgba(255,255,255,.15);border-radius:30px;background:rgba(255,255,255,.12);font-size:10px;font-weight:700;letter-spacing:1px;text-transform:uppercase}
.brand-message h2{margin-bottom:14px;font-size:34px;line-height:1.2;letter-spacing:-1px}.brand-message p{color:#dce7ff;font-size:13px;line-height:1.85}
.brand-footer{color:#cbdafa;font-size:10px}
.form-panel{display:flex;flex-direction:column;justify-content:center;padding:62px 68px;background-color:#f8fbff;background-image:linear-gradient(90deg,rgba(255,255,255,.88) 0%,rgba(255,255,255,.76) 52%,rgba(255,255,255,.48) 100%),url('assets/images/meditrack_login_visual.png');background-size:cover;background-position:center right}
.form-heading{margin-bottom:30px}.welcome-label{margin-bottom:11px;color:#3158a6;font-size:10px;font-weight:800;letter-spacing:1.6px;text-transform:uppercase}
.form-heading h2{margin-bottom:10px;color:#182b4d;font-size:30px;letter-spacing:-.8px}.form-heading p{color:#75849a;font-size:12px;line-height:1.8}
.form-group{margin-bottom:19px}label{display:block;margin-bottom:9px;color:#2d405d;font-size:11px;font-weight:700}
input{width:100%;height:52px;padding:0 15px;border:1px solid #dce4ef;border-radius:11px;outline:none;background:rgba(255,255,255,.94);color:#263955;font:13px Inter,sans-serif;transition:.2s}
input:focus{border-color:#3158a6;box-shadow:0 0 0 4px rgba(49,88,166,.09)}
.submit-btn{width:100%;height:53px;border:0;border-radius:11px;color:#fff;background:linear-gradient(100deg,#1d397f,#315eb3);font:700 13px Inter,sans-serif;cursor:pointer;box-shadow:0 7px 17px rgba(36,74,156,.19);transition:.2s}
.submit-btn:hover{transform:translateY(-2px);box-shadow:0 10px 23px rgba(36,74,156,.25)}
.message{margin-bottom:19px;padding:13px 15px;border-radius:10px;font-size:11px;line-height:1.7}
.success{color:#176044;background:#ecfdf3;border:1px solid #b7ebce}.error{color:#b42318;background:#fff1f0;border:1px solid #ffd5d2}
.demo-link{margin-top:14px;padding:14px;border:1px dashed #8db3e8;border-radius:11px;background:rgba(239,246,255,.94);overflow-wrap:anywhere}
.demo-link strong{display:block;margin-bottom:10px;color:#244a9c;font-size:11px}
.demo-link .open-reset-btn{
    display:inline-flex;align-items:center;justify-content:center;gap:9px;
    min-height:42px;padding:0 17px;border:0;border-radius:9px;
    color:#fff;background:linear-gradient(100deg,#1d397f,#315eb3);
    font:700 11px Inter,sans-serif;text-decoration:none;
    box-shadow:0 6px 14px rgba(36,74,156,.18);transition:.2s ease;
}
.demo-link .open-reset-btn:hover{transform:translateY(-2px);box-shadow:0 9px 18px rgba(36,74,156,.24)}
.demo-link .reset-expiry{display:block;margin-top:9px;color:#718096;font-size:10px;line-height:1.5}
.back-link{margin-top:24px;text-align:center;font-size:11px}.back-link a{color:#315eb3;font-weight:800;text-decoration:none}.back-link a:hover{text-decoration:underline}
.security-note{margin-top:25px;color:#94a0b2;text-align:center;font-size:10px}
@media(max-width:850px){body{padding:16px}.reset-shell{max-width:560px;grid-template-columns:1fr}.brand-panel{padding:30px}.brand-message{margin-top:28px}.brand-message h2{font-size:28px}.brand-footer{margin-top:28px}.form-panel{padding:42px 34px}}
@media(max-width:480px){.brand-panel{padding:25px 22px}.brand-logo img{width:82px;height:82px;flex-basis:82px}.brand-copy h1{font-size:18px}.brand-message h2{font-size:25px}.form-panel{padding:34px 22px}.form-heading h2{font-size:26px}}
</style>
</head>
<body>
<main class="reset-shell">
<section class="brand-panel">
<div class="brand-content">
<div class="brand-logo">
<img src="assets/images/meditrack_logo.png" alt="MediTrack logo">
<div class="brand-copy"><span class="brand-kicker">Smarter Healthcare</span><h1>Care, Connected.</h1><p>Technology that makes every clinic visit simpler and smoother.</p></div>
</div>
<div class="brand-message"><span class="eyebrow">Account Recovery</span><h2>Get back to your healthcare journey.</h2><p>Reset your MediTrack password and regain access to your patient account.</p></div>
</div>
<div class="brand-footer">© <?php echo date("Y"); ?> MediTrack. All rights reserved.</div>
</section>
<section class="form-panel">
<div class="form-heading"><div class="welcome-label">MediTrack Account Support</div><h2>Forgot Password?</h2><p>Enter the email address registered to your Patient account. A temporary reset link will be generated for this demonstration.</p></div>
<?php if ($error !== ""): ?><div class="message error" role="alert"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
<?php if ($message !== ""): ?><div class="message success" role="status"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
<form method="POST" action="">
<div class="form-group"><label for="email">Registered Email Address</label><input type="email" id="email" name="email" placeholder="Enter your registered email" value="<?php echo htmlspecialchars($email); ?>" autocomplete="email" required></div>
<button type="submit" class="submit-btn">Generate Reset Link&nbsp; →</button>
</form>
<?php if ($resetLink !== ""): ?>
<div class="demo-link">
    <strong>YOUR PASSWORD RESET LINK IS READY</strong>
    <a class="open-reset-btn" href="<?php echo htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8'); ?>">
        Open Reset Password <span aria-hidden="true">→</span>
    </a>
    <span class="reset-expiry">This button is valid for 15 minutes and can only be used once.</span>
</div>
<?php endif; ?>
<div class="back-link"><a href="login.php">← Back to Login</a></div>
<div class="security-note">🔐 Temporary, single-use password reset link</div>
</section>
</main>
</body>
</html>
