<?php
// test_email.php
require __DIR__ . '/mailer.php';

$to = isset($_GET['to']) ? $_GET['to'] : 'your_gmail@gmail.com'; // change or pass ?to=
$debug = isset($_GET['debug']);
$sent = send_email($to, 'Test from Cafe Emmanuel', "If you received this, PHPMailer SMTP works.", $debug);

echo $sent ? 'Sent (check inbox/spam) to: ' . htmlspecialchars($to) : 'Failed to send (check debug output above)';
