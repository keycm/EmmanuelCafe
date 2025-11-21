<?php
// verify_otp.php
// Step 2 of login: verify emailed OTP and complete session login

session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/audit.php';

if (!isset($_SESSION['otp_user_id'])) {
    header('Location: index.php?action=login');
    exit;
}

$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['code'] ?? '');
    $uid  = (int)$_SESSION['otp_user_id'];

    if ($code === '') {
        $err = 'Enter the code sent to your email.';
    } else {
        // Fetch latest unused OTP (no time filter to avoid DB timezone issues)
        $otp = $conn->prepare("SELECT id, code, expires_at, attempts FROM otp_codes WHERE user_id=? AND used_at IS NULL ORDER BY id DESC LIMIT 1");
        $otp->bind_param('i', $uid);
        $otp->execute();
        $res = $otp->get_result();
        $row = $res->fetch_assoc();
        $otp->close();

        if (!$row) {
            $err = 'Code expired. Please login again.';
            audit($uid, 'otp_missing_or_expired', 'users', $uid, null);
        } else {
            // If submitted code isn't the latest, try to find that specific unused code
            if (!hash_equals($row['code'], $code)) {
                $otp2 = $conn->prepare("SELECT id, code, expires_at, attempts FROM otp_codes WHERE user_id=? AND used_at IS NULL AND code=? ORDER BY id DESC LIMIT 1");
                $otp2->bind_param('is', $uid, $code);
                $otp2->execute();
                $r2 = $otp2->get_result()->fetch_assoc();
                $otp2->close();
                if ($r2) { $row = $r2; }
            }

            // Check expiry against PHP time to avoid DB timezone mismatch
            if (strtotime($row['expires_at']) < time()) {
                $err = 'Code expired. Please login again.';
                audit($uid, 'otp_expired', 'users', $uid, null);
            } else {
                // Increment attempts for this specific code
                $updA = $conn->prepare("UPDATE otp_codes SET attempts = attempts + 1 WHERE id=?");
                $updA->bind_param('i', $row['id']);
                $updA->execute();
                $updA->close();

                if ((int)$row['attempts'] >= 5) {
                    $err = 'Too many attempts. Please login again.';
                    audit($uid, 'otp_attempts_exceeded', 'users', $uid, null);
                } elseif (hash_equals($row['code'], $code)) {
                    // Mark used
                    $used = $conn->prepare("UPDATE otp_codes SET used_at = NOW() WHERE id=?");
                    $used->bind_param('i', $row['id']);
                    $used->execute();
                    $used->close();

                    // Load user and finalize login
                    $u = $conn->prepare("SELECT id, email, fullname, role FROM users WHERE id=? LIMIT 1");
                    $u->bind_param('i', $uid);
                    $u->execute();
                    $user = $u->get_result()->fetch_assoc();
                    $u->close();

                    if ($user) {
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['email'] = $user['email'];
                        $_SESSION['fullname'] = $user['fullname'] ?? '';
                        $_SESSION['role'] = $user['role'] ?? 'user';
                        unset($_SESSION['otp_user_id'], $_SESSION['otp_email']);

                        audit($user['id'], 'otp_verified', 'users', $user['id'], null);

                        if ($_SESSION['role'] === 'admin') {
                            header('Location: Dashboard.php');
                        } else {
                            header('Location: index.php');
                        }
                        exit;
                    } else {
                        $err = 'User not found.';
                    }
                } else {
                    $err = 'Invalid code.';
                    audit($uid, 'otp_invalid', 'users', $uid, null);
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Verify OTP</title>
  <style>
    body { font-family: system-ui, Arial; background:#fafafa; }
    .card { max-width:420px; margin:40px auto; background:#fff; padding:24px; border-radius:10px; box-shadow:0 2px 10px rgba(0,0,0,.06); }
    .err { color:#b00020; }
    input[type=text]{ width:100%; padding:12px; font-size:1rem; }
    button{ padding:10px 16px; background:#111; color:#fff; border:none; border-radius:6px; cursor:pointer; }
  </style>
</head>
<body>
  <div class="card">
    <h2>Two‑Step Verification</h2>
    <p>We sent a 6‑digit code to <?php echo htmlspecialchars($_SESSION['otp_email'] ?? 'your email'); ?>.</p>
    <?php if ($err): ?><p class="err"><?php echo htmlspecialchars($err); ?></p><?php endif; ?>
    <form method="POST">
      <input name="code" type="text" placeholder="Enter 6‑digit code" maxlength="6" pattern="\d{6}" required />
      <div style="margin-top:12px; display:flex; gap:10px; align-items:center;">
        <button type="submit">Verify</button>
        <a href="resend_otp.php">Resend code</a>
        <a href="index.php?action=login">Use a different account</a>
      </div>
    </form>
    <p style="margin-top:10px;color:#777">Didn’t get the email? Check spam or click Resend code.</p>
  </div>
</body>
</html>
