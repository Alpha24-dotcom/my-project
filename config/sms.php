<?php
/**
 * SMS Configuration and Helper Functions
 * WRPlumb - Plumbing Service Management System
 */

// SMS Service Configuration
// Option 1: Twilio (Recommended - https://www.twilio.com)
define('SMS_PROVIDER', 'twilio'); // 'twilio', 'nexmo', 'custom', or 'dev_mode'
define('SMS_DEV_MODE', true); // Set to false when using real SMS service

// Twilio Configuration (if using Twilio)
define('TWILIO_ACCOUNT_SID', 'your-account-sid');
define('TWILIO_AUTH_TOKEN', 'your-auth-token');
define('TWILIO_PHONE_NUMBER', '+1234567890'); // Your Twilio phone number

// SMS Settings
define('SMS_FROM_NAME', 'WRPlumb');
define('SMS_CODE_EXPIRY', 10); // Verification code expires in 10 minutes

/**
 * Send SMS verification code
 * Returns true on success, false on failure
 */
function sendSMSVerificationCode($phone, $code) {
    // Remove any non-numeric characters from phone
    $phone = preg_replace('/[^0-9+]/', '', $phone);
    
    // In development mode, store code in session for display
    if (defined('SMS_DEV_MODE') && SMS_DEV_MODE) {
        if (!isset($_SESSION)) {
            session_start();
        }
        $_SESSION['dev_sms_code'] = $code;
        $_SESSION['dev_sms_phone'] = $phone;
        return true;
    }
    
    // Format message
    $message = "Your WRPlumb verification code is: $code\n\nThis code will expire in " . SMS_CODE_EXPIRY . " minutes.";
    
    // Send via configured provider
    switch (SMS_PROVIDER) {
        case 'twilio':
            return sendSMSTwilio($phone, $message);
        case 'nexmo':
            return sendSMSNexmo($phone, $message);
        case 'custom':
            return sendSMSCustom($phone, $message);
        default:
            error_log("Unknown SMS provider: " . SMS_PROVIDER);
            return false;
    }
}

/**
 * Send SMS via Twilio
 */
function sendSMSTwilio($phone, $message) {
    if (!defined('TWILIO_ACCOUNT_SID') || TWILIO_ACCOUNT_SID === 'your-account-sid') {
        error_log("Twilio credentials not configured");
        return false;
    }
    
    $url = "https://api.twilio.com/2010-04-01/Accounts/" . TWILIO_ACCOUNT_SID . "/Messages.json";
    
    $data = [
        'From' => TWILIO_PHONE_NUMBER,
        'To' => $phone,
        'Body' => $message
    ];
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERPWD, TWILIO_ACCOUNT_SID . ":" . TWILIO_AUTH_TOKEN);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode === 201) {
        return true;
    } else {
        error_log("Twilio SMS failed: HTTP $httpCode - $response");
        return false;
    }
}

/**
 * Send SMS via Nexmo/Vonage (placeholder)
 */
function sendSMSNexmo($phone, $message) {
    // Implement Nexmo API integration here
    error_log("Nexmo SMS not yet implemented");
    return false;
}

/**
 * Custom SMS provider (placeholder)
 */
function sendSMSCustom($phone, $message) {
    // Implement your custom SMS provider here
    error_log("Custom SMS provider not configured");
    return false;
}

/**
 * Generate 6-digit verification code
 */
function generateVerificationCode() {
    return str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
}

/**
 * Format phone number for display
 */
function formatPhoneNumber($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    if (strlen($phone) === 10) {
        return '(' . substr($phone, 0, 3) . ') ' . substr($phone, 3, 3) . '-' . substr($phone, 6);
    }
    return $phone;
}

?>


