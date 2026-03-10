<?php

header('Content-Type: application/json');
require_once '../../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($requestMethod !== 'POST') {
    if (isLoggedIn()) {
        $roleId = getCurrentUserRoleId();
        if ($roleId !== null && (int)$roleId !== 1) {
            echo json_encode(['success' => true, 'redirect' => getStaffDashboardUrl((int)$roleId)]);
            exit();
        }
        echo json_encode(['success' => true, 'redirect' => appendPortalParam(BASE_URL . 'admin/dashboard.html', 'admin')]);
        exit();
    }
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit();
}

if ($requestMethod === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = [];
    }
    $username = $_POST['username'] ?? ($data['username'] ?? '');
    $password = $_POST['password'] ?? ($data['password'] ?? '');
    
    if (empty($username) || empty($password)) {
        echo json_encode(['success' => false, 'error' => 'Please enter both username and password']);
        exit();
    }
    
    try {
        $db = (new Database())->getConnection();
        if (!$db) {
            throw new RuntimeException('Database connection failed.');
        }
        $stmt = $db->prepare("SELECT id, username, password, full_name, email, role_id FROM users WHERE username = ? AND status = 'active'");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            if ((int)($user['role_id'] ?? 0) !== 1) {
                echo json_encode(['success' => false, 'error' => 'You do not have Admin access.']);
                exit();
            }

            switchSessionPortal('admin');
            session_regenerate_id(true);
            $_SESSION = [];
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role_id'] = $user['role_id'] ?? null;
            
            logAudit('login', 'Admin logged in', 'users', $user['id']);
            
            echo json_encode(['success' => true, 'redirect' => appendPortalParam(BASE_URL . 'admin/dashboard.html', 'admin')]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Invalid username or password']);
        }
    } catch (Throwable $e) {
        error_log('Admin login error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Server connection error. Please try again later.']);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
}


