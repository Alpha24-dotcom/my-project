<?php
/**
 * Client Registration API
 */

header('Content-Type: application/json');
require_once '../../config/config.php';
require_once '../../config/email.php';
require_once '../../config/sms.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    $username = trim($data['username'] ?? '');
    $password = $data['password'] ?? '';
    $name = trim($data['name'] ?? '');
    $email = trim($data['email'] ?? '');
    $phone = trim($data['phone'] ?? '');
    $address = trim($data['address'] ?? '');
    
    // Validation
    if (empty($username) || empty($password) || empty($name) || empty($phone)) {
        echo json_encode(['success' => false, 'error' => 'Please fill in all required fields']);
        exit();
    }
    
    // Validate password
    $passwordError = validatePassword($password);
    if ($passwordError) {
        echo json_encode(['success' => false, 'error' => $passwordError]);
        exit();
    }
    
    $db = (new Database())->getConnection();
    
    // Check if username exists
    $stmt = $db->prepare("SELECT id FROM clients WHERE username = ?");
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'error' => 'Username already exists']);
        exit();
    }

    // Check if email exists
    if (!empty($email)) {
        $stmt = $db->prepare("SELECT id FROM clients WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'error' => 'Email already registered']);
            exit();
        }
    }
    
    // Check if phone exists
    if (!empty($phone)) {
        $stmt = $db->prepare("SELECT id FROM clients WHERE phone = ?");
        $stmt->execute([$phone]);
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'error' => 'Phone number already registered']);
            exit();
        }
    }
    
    // Generate phone verification code
    $verification_code = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
    $verification_expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
    
    // Insert client
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $db->prepare("
        INSERT INTO clients (username, password, name, email, phone, address, phone_verification_code, phone_verification_code_expires, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    
    try {
        $stmt->execute([$username, $hashed_password, $name, $email, $phone, $address, $verification_code, $verification_expires]);
        $client_id = $db->lastInsertId();
        
        // Send verification SMS
        if (REQUIRE_PHONE_VERIFICATION) {
            sendPhoneVerificationSMS($phone, $verification_code);
        }
        
        echo json_encode([
            'success' => true, 
            'message' => 'Registration successful! ' . (REQUIRE_PHONE_VERIFICATION ? 'Please verify your phone number.' : 'You can now login.'),
            'redirect' => REQUIRE_PHONE_VERIFICATION ? BASE_URL . 'client/verify_phone.html' : BASE_URL . 'client/index.html'
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'Registration failed: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
}
