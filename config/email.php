<?php
/**
 * Email Configuration and Helper Functions
 * WRPlumb - Plumbing Service Management System
 */

// Email configuration - UPDATE THESE WITH YOUR EMAIL SETTINGS
define('SMTP_HOST', 'smtp.gmail.com'); // Gmail: smtp.gmail.com, Outlook: smtp-mail.outlook.com
define('SMTP_PORT', 587); // Gmail: 587, Outlook: 587
define('SMTP_USERNAME', 'your-email@gmail.com'); // Your email address
define('SMTP_PASSWORD', 'your-app-password'); // Your email password or app password
define('SMTP_FROM_EMAIL', 'noreply@wrplumb.com'); // Email address to show as sender
define('SMTP_FROM_NAME', 'WRPlumb'); // Name to show as sender
define('SMTP_ENCRYPTION', 'tls'); // 'tls' or 'ssl'

// Development mode: Set to false to send real emails
define('EMAIL_DEV_MODE', false);

// Check if PHPMailer is available
$phpmailer_available = false;
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
    $phpmailer_available = class_exists('PHPMailer\PHPMailer\PHPMailer');
} elseif (file_exists(__DIR__ . '/../PHPMailer/PHPMailer.php')) {
    require_once __DIR__ . '/../PHPMailer/PHPMailer.php';
    require_once __DIR__ . '/../PHPMailer/SMTP.php';
    require_once __DIR__ . '/../PHPMailer/Exception.php';
    $phpmailer_available = class_exists('PHPMailer\PHPMailer\PHPMailer') || class_exists('PHPMailer');
}

// Store last error message
$last_email_error = '';

/**
 * Send email using SMTP
 * Uses PHPMailer if available, otherwise falls back to socket-based SMTP
 */
function sendEmail($to, $subject, $message, $isHTML = true) {
    global $last_email_error;
    $last_email_error = '';
    
    // Development mode: don't send emails
    if (defined('EMAIL_DEV_MODE') && EMAIL_DEV_MODE) {
        $last_email_error = 'Email sending is disabled (DEV_MODE is true)';
        return false;
    }
    
    // Check if credentials are configured
    if (SMTP_USERNAME === 'your-email@gmail.com' || SMTP_PASSWORD === 'your-app-password') {
        $last_email_error = 'Email credentials not configured. Please update config/email.php with your Gmail credentials.';
        return false;
    }
    
    global $phpmailer_available;
    
    if ($phpmailer_available) {
        return sendEmailPHPMailer($to, $subject, $message, $isHTML);
    } else {
        return sendEmailSMTP($to, $subject, $message, $isHTML);
    }
}

/**
 * Get last email error message
 */
function getLastEmailError() {
    global $last_email_error;
    return $last_email_error;
}

/**
 * Send email using PHPMailer (recommended)
 */
function sendEmailPHPMailer($to, $subject, $message, $isHTML = true) {
    global $last_email_error;
    
    try {
        // Support both namespaced and non-namespaced PHPMailer
        if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        } else {
            $mail = new PHPMailer(true);
        }
        
        // Enable verbose debug output (optional, for troubleshooting)
        // $mail->SMTPDebug = 2; // Uncomment for detailed debug info
        
        // Server settings
        $mail->isSMTP();
        $mail->Host = SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = SMTP_USERNAME;
        $mail->Password = SMTP_PASSWORD;
        $mail->SMTPSecure = SMTP_ENCRYPTION;
        $mail->Port = SMTP_PORT;
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 30;
        
        // Recipients
        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        $mail->addAddress($to);
        $mail->addReplyTo(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        
        // Content
        $mail->isHTML($isHTML);
        $mail->Subject = $subject;
        $mail->Body = $message;
        
        if (!$isHTML) {
            $mail->AltBody = strip_tags($message);
        }
        
        $mail->send();
        $last_email_error = '';
        return true;
    } catch (Exception $e) {
        $error_msg = $mail->ErrorInfo ?? $e->getMessage();
        $last_email_error = "PHPMailer Error: " . $error_msg;
        error_log("Email sending failed: " . $error_msg);
        return false;
    }
}

/**
 * Send email using socket-based SMTP (fallback if PHPMailer not available)
 * Note: This is a basic implementation. PHPMailer is strongly recommended.
 */
function sendEmailSMTP($to, $subject, $message, $isHTML = true) {
    global $last_email_error;
    
    $host = SMTP_HOST;
    $port = SMTP_PORT;
    $username = SMTP_USERNAME;
    $password = SMTP_PASSWORD;
    $encryption = SMTP_ENCRYPTION;
    
    // For Gmail, we need TLS which requires more complex handling
    // This basic implementation may not work reliably with Gmail
    // Recommendation: Install PHPMailer for better Gmail support
    
    $last_email_error = "Basic SMTP function may not work with Gmail. Please install PHPMailer or use a different SMTP server.";
    
    // Try to use PHP's mail() function with proper headers as fallback
    $headers = [];
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-type: ' . ($isHTML ? 'text/html' : 'text/plain') . '; charset=UTF-8';
    $headers[] = 'From: ' . SMTP_FROM_NAME . ' <' . SMTP_FROM_EMAIL . '>';
    $headers[] = 'Reply-To: ' . SMTP_FROM_EMAIL;
    $headers[] = 'X-Mailer: PHP/' . phpversion();
    
    // Suppress warnings
    $old_error_reporting = error_reporting();
    error_reporting($old_error_reporting & ~E_WARNING);
    
    $result = @mail($to, $subject, $message, implode("\r\n", $headers));
    
    error_reporting($old_error_reporting);
    
    if (!$result) {
        $last_email_error = "PHP mail() function failed. Gmail requires SMTP authentication. Please install PHPMailer (see EMAIL_SETUP_INSTRUCTIONS.md) or configure your server's mail settings.";
    }
    
    return $result;
}

/**
 * Send verification email to client
 */
function sendVerificationEmail($email, $name, $token) {
    $verification_link = BASE_URL . 'client/verify_email.php?token=' . urlencode($token);
    
    // In development mode, store link in session instead of sending email
    if (defined('EMAIL_DEV_MODE') && EMAIL_DEV_MODE) {
        if (!isset($_SESSION)) {
            session_start();
        }
        $_SESSION['dev_verification_link'] = $verification_link;
        $_SESSION['dev_verification_email'] = $email;
        return true; // Return true so registration continues
    }
    
    $subject = 'Verify Your Email - WRPlumb';
    
    $message = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; text-align: center; }
            .content { padding: 20px; background: #f9f9f9; }
            .button { display: inline-block; padding: 12px 30px; background: #667eea; color: white; text-decoration: none; border-radius: 5px; margin: 20px 0; }
            .footer { text-align: center; padding: 20px; color: #666; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h1>WRPlumb</h1>
                <p>Email Verification</p>
            </div>
            <div class="content">
                <p>Hello ' . htmlspecialchars($name) . ',</p>
                <p>Thank you for registering with WRPlumb! Please verify your email address by clicking the button below:</p>
                <p style="text-align: center;">
                    <a href="' . $verification_link . '" class="button">Verify Email Address</a>
                </p>
                <p>Or copy and paste this link into your browser:</p>
                <p style="word-break: break-all; color: #667eea;">' . $verification_link . '</p>
                <p>This link will expire in 24 hours.</p>
                <p>If you did not create an account with WRPlumb, please ignore this email.</p>
            </div>
            <div class="footer">
                <p>&copy; ' . date('Y') . ' WRPlumb. All rights reserved.</p>
                <p>This is an automated email, please do not reply.</p>
            </div>
        </div>
    </body>
    </html>';
    
    return sendEmail($email, $subject, $message, true);
}

/**
 * Validate password strength
 * Requirements: At least 8 characters, 1 uppercase, 1 lowercase, 1 number, 1 special character
 */
function validatePassword($password) {
    $errors = [];
    
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long';
    }
    
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must contain at least one uppercase letter';
    }
    
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must contain at least one lowercase letter';
    }
    
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least one number';
    }
    
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'Password must contain at least one special character (!@#$%^&*()_+-=[]{}|;:,.<>?)';
    }
    
    return $errors;
}

?>
