<?php
/**
 * Client Login API
 */

header('Content-Type: application/json');
require_once '../../config/config.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect if already logged in, but only for non-POST access.
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($requestMethod !== 'POST') {
    if (isClientLoggedIn()) {
        echo json_encode(['success' => true, 'redirect' => BASE_URL . 'client/dashboard.html']);
        exit();
    }
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit();
}

// Handle login
if ($requestMethod === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = [];
    }
    $username = trim((string)($_POST['username'] ?? ($data['username'] ?? '')));
    $password = $_POST['password'] ?? ($data['password'] ?? '');
    
    if (empty($username) || empty($password)) {
        echo json_encode(['success' => false, 'error' => 'Please enter your username/email and password']);
        exit();
    }
    
    $db = (new Database())->getConnection();
    if (!$db) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Server connection error. Please try again later.']);
        exit();
    }
    $stmt = $db->prepare("
        SELECT id, username, password, name, email, phone_verified
        FROM clients
        WHERE username = ? OR (email IS NOT NULL AND email = ?)
        LIMIT 1
    ");
    $stmt->execute([$username, $username]);
    $client = $stmt->fetch();
    
    if ($client && password_verify($password, $client['password'])) {
        // Check phone verification if required
        if (REQUIRE_PHONE_VERIFICATION && !$client['phone_verified']) {
            echo json_encode([
                'success' => false, 
                'error' => 'Please verify your phone number first',
                'redirect' => BASE_URL . 'client/verify_phone.html'
            ]);
            exit();
        }
        
        $_SESSION['client_id'] = $client['id'];
        $_SESSION['client_username'] = $client['username'];
        $_SESSION['client_name'] = $client['name'];
        
        echo json_encode(['success' => true, 'redirect' => BASE_URL . 'client/dashboard.html']);
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid username/email or password']);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
}
