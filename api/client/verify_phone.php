<?php
/**
 * Client Phone Verification API
 */

header('Content-Type: application/json');
require_once '../../config/config.php';
require_once '../../config/sms.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$db = (new Database())->getConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $action = $data['action'] ?? '';
    
    if ($action === 'verify') {
        // Verify phone code
        $phone = $data['phone'] ?? '';
        $code = $data['code'] ?? '';
        
        if (empty($phone) || empty($code)) {
            echo json_encode(['success' => false, 'error' => 'Phone and code are required']);
            exit();
        }
        
        $stmt = $db->prepare("
            SELECT id, phone_verification_code, phone_verification_code_expires 
            FROM clients 
            WHERE phone = ? AND phone_verified = 0
        ");
        $stmt->execute([$phone]);
        $client = $stmt->fetch();
        
        if (!$client) {
            echo json_encode(['success' => false, 'error' => 'Invalid phone number or already verified']);
            exit();
        }
        
        // Check if code matches and not expired
        if ($client['phone_verification_code'] === $code) {
            $expires = strtotime($client['phone_verification_code_expires']);
            if ($expires > time()) {
                // Code is valid, verify phone
                $stmt = $db->prepare("
                    UPDATE clients 
                    SET phone_verified = 1, 
                        phone_verification_code = NULL, 
                        phone_verification_code_expires = NULL 
                    WHERE id = ?
                ");
                $stmt->execute([$client['id']]);
                
                echo json_encode([
                    'success' => true,
                    'message' => 'Phone verified successfully',
                    'redirect' => BASE_URL . 'client/index.html'
                ]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Verification code has expired']);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid verification code']);
        }
    } elseif ($action === 'resend') {
        // Resend verification code
        $phone = $data['phone'] ?? '';
        
        if (empty($phone)) {
            echo json_encode(['success' => false, 'error' => 'Phone number is required']);
            exit();
        }
        
        $stmt = $db->prepare("SELECT id FROM clients WHERE phone = ? AND phone_verified = 0");
        $stmt->execute([$phone]);
        $client = $stmt->fetch();
        
        if (!$client) {
            echo json_encode(['success' => false, 'error' => 'Phone number not found or already verified']);
            exit();
        }
        
        // Generate new code
        $verification_code = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $verification_expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
        
        $stmt = $db->prepare("
            UPDATE clients 
            SET phone_verification_code = ?, phone_verification_code_expires = ? 
            WHERE id = ?
        ");
        $stmt->execute([$verification_code, $verification_expires, $client['id']]);
        
        // Send SMS
        sendPhoneVerificationSMS($phone, $verification_code);
        
        echo json_encode([
            'success' => true,
            'message' => 'Verification code sent successfully'
        ]);
    }
}













