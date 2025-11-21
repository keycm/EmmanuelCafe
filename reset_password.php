<?php
session_start();
require_once 'config.php';
require_once 'audit.php';

// Redirect if no reset session
if (!isset($_SESSION['reset_user_id'])) {
    header("Location: forgot_password.php");
    exit;
}

$error_message = '';
$success_message = '';
$userId = $_SESSION['reset_user_id'];
$resetMethod = $_SESSION['reset_method'] ?? 'email';

// Handle password reset
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_password'])) {
    $reset_code = trim($_POST['reset_code'] ?? '');
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    if (empty($reset_code)) {
        $error_message = "Please enter the reset code.";
    } elseif (empty($new_password) || empty($confirm_password)) {
        $error_message = "Please enter and confirm your new password.";
    } elseif ($new_password !== $confirm_password) {
        $error_message = "Passwords do not match.";
    } elseif (!preg_match("/^(?=.*[A-Z]).{8,}$/", $new_password)) {
        $error_message = "Password must be at least 8 characters with one capital letter.";
    } else {
        // Verify reset code
        $stmt = $conn->prepare("SELECT id, expires_at, attempts, used_at FROM password_resets WHERE user_id = ? AND reset_code = ? AND reset_method = ? ORDER BY created_at DESC LIMIT 1");
        $stmt->bind_param("iss", $userId, $reset_code, $resetMethod);
        $stmt->execute();
        $result = $stmt->get_result();
        $resetRecord = $result->fetch_assoc();
        $stmt->close();
        
        if (!$resetRecord) {
            $error_message = "Invalid reset code.";
        } elseif ($resetRecord['used_at']) {
            $error_message = "This reset code has already been used.";
        } elseif (time() > strtotime($resetRecord['expires_at'])) {
            $error_message = "Reset code has expired. Please request a new one.";
        } elseif ((int)$resetRecord['attempts'] >= 5) {
            $error_message = "Too many attempts. Please request a new reset code.";
        } else {
            // Verify attempts and update password
            $hashedPassword = password_hash($new_password, PASSWORD_DEFAULT);
            $updateStmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $updateStmt->bind_param("si", $hashedPassword, $userId);
            
            if ($updateStmt->execute()) {
                // Mark reset code as used
                $markStmt = $conn->prepare("UPDATE password_resets SET used_at = NOW() WHERE id = ?");
                $markStmt->bind_param("i", $resetRecord['id']);
                $markStmt->execute();
                $markStmt->close();
                
                audit($userId, 'password_reset_completed', 'users', $userId, ['method' => $resetMethod]);
                
                // Clear reset session
                unset($_SESSION['reset_user_id'], $_SESSION['reset_method']);
                
                $success_message = "Password reset successfully! Redirecting to login...";
                header("refresh:3;url=index.php");
            } else {
                $error_message = "Failed to reset password. Please try again.";
            }
            $updateStmt->close();
        }
        
        // Increment attempts if code was wrong
        if ($resetRecord && !$success_message) {
            $incStmt = $conn->prepare("UPDATE password_resets SET attempts = attempts + 1 WHERE id = ?");
            $incStmt->bind_param("i", $resetRecord['id']);
            $incStmt->execute();
            $incStmt->close();
        }
    }
}

// Handle resend code request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend_code'])) {
    // Get user info
    $userStmt = $conn->prepare("SELECT email, contact, fullname FROM users WHERE id = ?");
    $userStmt->bind_param("i", $userId);
    $userStmt->execute();
    $userResult = $userStmt->get_result();
    $user = $userResult->fetch_assoc();
    $userStmt->close();
    
    if ($user) {
        // Generate new reset code
        $reset_code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expires = date('Y-m-d H:i:s', time() + 600);
        
        $insertStmt = $conn->prepare("INSERT INTO password_resets (user_id, reset_code, reset_method, expires_at) VALUES (?, ?, ?, ?)");
        $insertStmt->bind_param("isss", $userId, $reset_code, $resetMethod, $expires);
        $insertStmt->execute();
        $insertStmt->close();
        
        // Send new code
        if ($resetMethod === 'email') {
            require_once __DIR__ . '/mailer.php';
            $subject = 'New Password Reset Code - Cafe Emmanuel';
            $body = "Hello " . htmlspecialchars($user['fullname']) . ",\n\n";
            $body .= "Your new password reset code is: $reset_code\n\n";
            $body .= "This code will expire in 10 minutes.\n\n";
            $body .= "- Cafe Emmanuel Team";
            
            send_email($user['email'], $subject, $body);
            $success_message = "New reset code sent to your email!";
        } else {
            $success_message = "New reset code sent to your phone!";
            // TODO: Integrate SMS API
        }
        
        audit($userId, 'password_reset_code_resent', 'users', $userId, ['method' => $resetMethod]);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Cafe Emmanuel</title>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Archivo+Black&family=Birthstone+Bounce:wght@500&family=Playfair+Display:wght@700&family=Lato:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        :root {
            --primary-color: #B95A4B;
            --secondary-color: #3C2A21;
            --text-color: #333;
            --white: #FFFFFF;
            --border-color: #EAEAEA;
            --font-logo-cafe: 'Archivo Black', sans-serif;
            --font-logo-emmanuel: 'Birthstone Bounce', cursive;
            --font-body-default: 'Lato', sans-serif;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: var(--font-body-default); background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        
        .container { background: white; border-radius: 20px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); max-width: 450px; width: 100%; padding: 40px; }
        .logo-container { text-align: center; margin-bottom: 30px; }
        .logo-cafe { font-family: var(--font-logo-cafe); font-size: 32px; color: var(--secondary-color); }
        .logo-emmanuel { font-family: var(--font-logo-emmanuel); font-size: 32px; color: var(--secondary-color); margin-left: 8px; }
        .first-letter { color: #932432; }
        
        h1 { font-family: 'Playfair Display', serif; font-size: 1.8rem; color: var(--text-color); margin-bottom: 10px; text-align: center; }
        .subtitle { text-align: center; color: #666; margin-bottom: 25px; font-size: 0.9rem; line-height: 1.5; }
        .subtitle .method-badge { display: inline-block; background: var(--primary-color); color: white; padding: 4px 12px; border-radius: 20px; font-size: 0.85rem; font-weight: 600; margin-top: 5px; }
        
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-size: 0.9rem; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: #555; font-size: 0.95rem; }
        .form-group input { width: 100%; padding: 12px 15px; border: 2px solid #e0e0e0; border-radius: 8px; font-size: 1rem; transition: border-color 0.3s; font-family: var(--font-body-default); }
        .form-group input:focus { outline: none; border-color: var(--primary-color); }
        .form-group input::placeholder { color: #999; }
        .form-group small { display: block; margin-top: 5px; color: #666; font-size: 0.85rem; }
        
        .code-input { text-align: center; font-size: 24px; letter-spacing: 8px; font-weight: bold; font-family: 'Courier New', monospace; }
        
        .btn { width: 100%; padding: 14px; border: none; border-radius: 8px; font-size: 1rem; font-weight: 600; cursor: pointer; transition: all 0.3s; font-family: var(--font-body-default); margin-bottom: 10px; }
        .btn-primary { background: var(--primary-color); color: white; }
        .btn-primary:hover { background: #a14436; transform: translateY(-2px); box-shadow: 0 5px 15px rgba(185, 90, 75, 0.3); }
        .btn-secondary { background: transparent; color: var(--primary-color); border: 2px solid var(--primary-color); }
        .btn-secondary:hover { background: var(--primary-color); color: white; }
        
        .back-link { text-align: center; margin-top: 15px; }
        .back-link a { color: var(--primary-color); text-decoration: none; font-weight: 600; font-size: 0.9rem; }
        .back-link a:hover { text-decoration: underline; }
        
        .password-requirements { background: #f9f9f9; padding: 12px; border-radius: 6px; margin-top: 10px; font-size: 0.85rem; color: #666; }
        .password-requirements ul { margin: 5px 0 0 20px; }
        
        @media (max-width: 480px) {
            .container { padding: 30px 20px; }
            .code-input { font-size: 20px; letter-spacing: 6px; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="logo-container">
        <span class="logo-cafe"><span class="first-letter">C</span>afe</span>
        <span class="logo-emmanuel"><span class="first-letter">E</span>mmanuel</span>
    </div>
    
    <h1>Reset Your Password</h1>
    <p class="subtitle">
        Enter the 6-digit code sent to your <?php echo $resetMethod === 'email' ? 'email' : 'phone'; ?><br>
        <span class="method-badge"><i class="fa fa-<?php echo $resetMethod === 'email' ? 'envelope' : 'mobile-alt'; ?>"></i> via <?php echo ucfirst($resetMethod); ?></span>
    </p>
    
    <?php if ($error_message): ?>
        <div class="alert alert-error">
            <i class="fa fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_message); ?>
        </div>
    <?php endif; ?>
    
    <?php if ($success_message): ?>
        <div class="alert alert-success">
            <i class="fa fa-check-circle"></i> <?php echo htmlspecialchars($success_message); ?>
        </div>
    <?php endif; ?>
    
    <form method="POST" action="reset_password.php">
        <div class="form-group">
            <label for="reset_code">
                <i class="fa fa-key"></i> Reset Code
            </label>
            <input type="text" name="reset_code" id="reset_code" class="code-input" placeholder="000000" required maxlength="6" pattern="[0-9]{6}">
        </div>
        
        <div class="form-group">
            <label for="new_password">
                <i class="fa fa-lock"></i> New Password
            </label>
            <input type="password" name="new_password" id="new_password" placeholder="Enter new password" required minlength="8">
            <div class="password-requirements">
                <strong>Password must contain:</strong>
                <ul>
                    <li>At least 8 characters</li>
                    <li>One uppercase letter</li>
                </ul>
            </div>
        </div>
        
        <div class="form-group">
            <label for="confirm_password">
                <i class="fa fa-lock"></i> Confirm Password
            </label>
            <input type="password" name="confirm_password" id="confirm_password" placeholder="Confirm new password" required>
        </div>
        
        <button type="submit" name="reset_password" class="btn btn-primary">
            <i class="fa fa-check"></i> Reset Password
        </button>
    </form>
    
    <form method="POST" action="reset_password.php" style="margin-top: 10px;">
        <button type="submit" name="resend_code" class="btn btn-secondary">
            <i class="fa fa-redo"></i> Resend Code
        </button>
    </form>
    
    <div class="back-link">
        <a href="forgot_password.php"><i class="fa fa-arrow-left"></i> Back to Forgot Password</a>
    </div>
</div>

</body>
</html>
