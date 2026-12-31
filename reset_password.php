<?php
session_start();
require_once 'config/database.php';

$error = "";
$success = "";
$token = trim($_GET["token"] ?? $_POST["token"] ?? "");
$tokenValid = false;
$tokenHash = "";

if ($token !== "" && preg_match('/^[a-f0-9]{64}$/i', $token)) {
    $tokenHash = hash("sha256", $token);
    $checkStmt = $conn->prepare(
        "SELECT reset_id FROM password_reset_tokens
         WHERE token_hash = ? AND expires_at > NOW()
         LIMIT 1"
    );

    if ($checkStmt) {
        $checkStmt->bind_param("s", $tokenHash);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        $tokenValid = ($checkResult && $checkResult->num_rows === 1);
        $checkStmt->close();
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $password = $_POST["new_password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if (!$tokenValid) {
        $error = "This reset link is invalid or has expired. Please request a new link.";
    } elseif (strlen($password) < 8) {
        $error = "Your new password must contain at least 8 characters.";
    } elseif ($password !== $confirmPassword) {
        $error = "The password confirmation does not match.";
    } else {
        $conn->begin_transaction();

        try {
            // Lock the matching token row to prevent it from being used twice.
            $lockStmt = $conn->prepare(
                "SELECT reset_id, user_id FROM password_reset_tokens
                 WHERE token_hash = ? AND expires_at > NOW()
                 LIMIT 1 FOR UPDATE"
            );

            if (!$lockStmt) {
                throw new Exception("Unable to validate the reset link.");
            }

            $lockStmt->bind_param("s", $tokenHash);
            $lockStmt->execute();
            $lockedResult = $lockStmt->get_result();

            if (!$lockedResult || $lockedResult->num_rows !== 1) {
                $lockStmt->close();
                throw new Exception("This reset link is invalid or has expired. Please request a new link.");
            }

            $resetRecord = $lockedResult->fetch_assoc();
            $lockStmt->close();

            $userId = (int)$resetRecord["user_id"];
            $newPasswordHash = password_hash($password, PASSWORD_DEFAULT);

            $updateStmt = $conn->prepare(
                "UPDATE `user` SET password_hash = ? WHERE user_id = ? LIMIT 1"
            );

            if (!$updateStmt) {
                throw new Exception("Unable to update your password. Please try again.");
            }

            $updateStmt->bind_param("si", $newPasswordHash, $userId);

            if (!$updateStmt->execute() || $updateStmt->affected_rows !== 1) {
                $updateStmt->close();
                throw new Exception("Unable to update your password. Please try again.");
            }
            $updateStmt->close();

            // Delete the token after successful password update (one-time use).
            $deleteStmt = $conn->prepare("DELETE FROM password_reset_tokens WHERE reset_id = ?");
            if (!$deleteStmt) {
                throw new Exception("Unable to complete the password reset.");
            }

            $resetId = (int)$resetRecord["reset_id"];
            $deleteStmt->bind_param("i", $resetId);

            if (!$deleteStmt->execute()) {
                $deleteStmt->close();
                throw new Exception("Unable to complete the password reset.");
            }
            $deleteStmt->close();

            $conn->commit();
            $success = "Your password has been reset successfully. You can now log in using your new password.";
            $tokenValid = false;
        } catch (Throwable $exception) {
            $conn->rollback();
            $error = $exception->getMessage();
        }
    }
} elseif (!$tokenValid) {
    $error = "This reset link is invalid or has expired. Please request a new link.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>MediTrack | Reset Password</title>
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
.form-heading{margin-bottom:27px}.welcome-label{margin-bottom:11px;color:#3158a6;font-size:10px;font-weight:800;letter-spacing:1.6px;text-transform:uppercase}
.form-heading h2{margin-bottom:10px;color:#182b4d;font-size:30px;letter-spacing:-.8px}.form-heading p{color:#75849a;font-size:12px;line-height:1.8}
.form-group{margin-bottom:17px}label{display:block;margin-bottom:9px;color:#2d405d;font-size:11px;font-weight:700}
.input-wrap{position:relative}
input{width:100%;height:52px;padding:0 46px 0 15px;border:1px solid #dce4ef;border-radius:11px;outline:none;background:rgba(255,255,255,.94);color:#263955;font:13px Inter,sans-serif;transition:.2s}
input:focus{border-color:#3158a6;box-shadow:0 0 0 4px rgba(49,88,166,.09)}
.toggle-password{position:absolute;top:50%;right:12px;transform:translateY(-50%);border:0;background:transparent;color:#71819b;font-size:17px;cursor:pointer;padding:5px}
.submit-btn{width:100%;height:53px;margin-top:5px;border:0;border-radius:11px;color:#fff;background:linear-gradient(100deg,#1d397f,#315eb3);font:700 13px Inter,sans-serif;cursor:pointer;box-shadow:0 7px 17px rgba(36,74,156,.19);transition:.2s}
.submit-btn:hover{transform:translateY(-2px);box-shadow:0 10px 23px rgba(36,74,156,.25)}
.message{margin-bottom:19px;padding:13px 15px;border-radius:10px;font-size:11px;line-height:1.7}
.success{color:#176044;background:#ecfdf3;border:1px solid #b7ebce}.error{color:#b42318;background:#fff1f0;border:1px solid #ffd5d2}
.password-hint{margin-top:7px;color:#8492a6;font-size:10px}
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
<div class="brand-message"><span class="eyebrow">Secure Account Recovery</span><h2>Create a new password.</h2><p>Choose a strong password to secure your MediTrack patient account and continue your healthcare journey.</p></div>
</div>
<div class="brand-footer">© <?php echo date("Y"); ?> MediTrack. All rights reserved.</div>
</section>
<section class="form-panel">
<div class="form-heading"><div class="welcome-label">MediTrack Account Support</div><h2>Reset Password</h2><p>Enter your new password below. Your reset link can only be used once and expires after 15 minutes.</p></div>

<?php if ($error !== ""): ?><div class="message error" role="alert"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
<?php if ($success !== ""): ?><div class="message success" role="status"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

<?php if ($tokenValid && $success === ""): ?>
<form method="POST" action="">
<input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">
<div class="form-group">
<label for="new_password">New Password</label>
<div class="input-wrap"><input type="password" id="new_password" name="new_password" placeholder="Enter your new password" minlength="8" autocomplete="new-password" required><button type="button" class="toggle-password" data-target="new_password" aria-label="Show password">👁</button></div>
<div class="password-hint">Use at least 8 characters.</div>
</div>
<div class="form-group">
<label for="confirm_password">Confirm New Password</label>
<div class="input-wrap"><input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter your new password" minlength="8" autocomplete="new-password" required><button type="button" class="toggle-password" data-target="confirm_password" aria-label="Show password">👁</button></div>
</div>
<button type="submit" class="submit-btn">Update Password&nbsp; →</button>
</form>
<?php endif; ?>

<div class="back-link"><a href="login.php">← Back to Login</a></div>
<div class="security-note">🔐 Passwords are protected using secure password hashing</div>
</section>
</main>
<script>
document.querySelectorAll(".toggle-password").forEach(function(button) {
    button.addEventListener("click", function() {
        const input = document.getElementById(this.dataset.target);
        if (!input) return;
        const showing = input.type === "password";
        input.type = showing ? "text" : "password";
        this.textContent = showing ? "🙈" : "👁";
        this.setAttribute("aria-label", showing ? "Hide password" : "Show password");
    });
});
</script>
</body>
</html>
