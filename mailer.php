<?php
// mailer.php
// Central email sender. Uses PHPMailer if available (vendor/autoload.php) and SMTP is configured; otherwise falls back to mail().

// Basic config (edit as needed)
const MAIL_FROM = 'your_gmail@gmail.com'; // set to your Gmail address
const MAIL_FROM_NAME = 'Cafe Emmanuel';
// Gmail SMTP via PHPMailer (requires Composer and a Gmail App Password)
const MAIL_USE_SMTP = true;           // enable SMTP
const MAIL_SMTP_HOST = 'smtp.gmail.com';
const MAIL_SMTP_PORT = 587;
const MAIL_SMTP_USER = 'your_gmail@gmail.com'; // same as MAIL_FROM
const MAIL_SMTP_PASS = 'YOUR_GMAIL_APP_PASSWORD'; // use a Gmail App Password, not your main password
const MAIL_SMTP_SECURE = 'tls';       // 'tls' for port 587; use 'ssl' for 465

function send_email($to, $subject, $body, $debug = false) {
    $html = false; // we send plain text by default

    // Try PHPMailer if available
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (file_exists($autoload)) {
        require_once $autoload;
    } else {
        // Manual include fallback if you copied PHPMailer into /PHPMailer
        $phpmailerDir = __DIR__ . '/PHPMailer';
        if (file_exists($phpmailerDir . '/src/PHPMailer.php')) {
            require_once $phpmailerDir . '/src/Exception.php';
            require_once $phpmailerDir . '/src/PHPMailer.php';
            require_once $phpmailerDir . '/src/SMTP.php';
        }
    }

    if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            if ($debug) { $mail->SMTPDebug = 2; $mail->Debugoutput = 'html'; }
            if (MAIL_USE_SMTP) {
                $mail->isSMTP();
                $mail->Host = MAIL_SMTP_HOST;
                $mail->SMTPAuth = true;
                $mail->Username = MAIL_SMTP_USER;
                $mail->Password = MAIL_SMTP_PASS;
                $mail->Port = MAIL_SMTP_PORT;
                $mail->SMTPSecure = MAIL_SMTP_SECURE; // tls or ssl
            }
            $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
            $mail->addAddress($to);
            if ($html) {
                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body = $body;
                $mail->AltBody = strip_tags($body);
            } else {
                $mail->Subject = $subject;
                $mail->Body = $body;
            }
            $mail->send();
            return true;
        } catch (Throwable $e) {
            if (MAIL_USE_SMTP) {
                // If SMTP is required, do not silently succeed
                if ($debug) { echo '<pre style="white-space:pre-wrap">PHPMailer error: '.htmlspecialchars($e->getMessage())."</pre>"; }
                return false;
            }
            // Otherwise, fall through to mail() fallback
        }
    } else if (MAIL_USE_SMTP) {
        // PHPMailer not found but SMTP requested
        if ($debug) { echo '<pre>PHPMailer not found. Install via Composer or copy to /PHPMailer/src</pre>'; }
        return false;
    }

    // Fallback to PHP mail()
    $headers = 'From: ' . MAIL_FROM . "\r\n" . 'Content-Type: text/plain; charset=UTF-8';
    return @mail($to, $subject, $body, $headers) === true;
}
