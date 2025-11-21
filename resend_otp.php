<?php
// resend_otp.php
session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/audit.php';

if (!isset($_SESSION['otp_user_id']) || !isset($_SESSION['otp_email'])) {
    header('Location: index.php?action=login');
    exit;
}

$uid = (int)$_SESSION['otp_user_id'];
$email = $_SESSION['otp_email'];

$code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
$expires = date('Y-m-d H:i:s', time() + 600);
$stmt = $conn->prepare("INSERT INTO otp_codes (user_id, code, expires_at) VALUES (?,?,?)");
$stmt->bind_param('iss', $uid, $code, $expires);
$stmt->execute();
$stmt->close();

require_once __DIR__ . '/mailer.php';
$subject = 'Your Cafe Emmanuel OTP (Resent)';
$body = "Your new one-time code is: $code\nThis code expires in 10 minutes.";
send_email($email, $subject, $body);

audit($uid, 'otp_send_resend', 'users', $uid, ['email'=>$email]);
$_SESSION['otp_resent'] = true;
header('Location: index.php?otp=resent');
exit;
