<?php
/**
 * Admin Login API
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
    if (isLoggedIn()) {
        $roleId = (int)(getCurrentUserRoleId() ?? 0);
        $redirect = $roleId === 1
            ? appendPortalParam(BASE_URL . 'admin/dashboard.html', 'admin')
            : getStaffDashboardUrl($roleId);
        echo json_encode(['success' => true, 'redirect' => $redirect]);
        exit();
    }
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit();
}

// Handle login
if ($requestMethod === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    $username = $data['username'] ?? '';
    $password = $data['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        echo json_encode(['success' => false, 'error' => 'Please enter both username and password']);
        exit();
    }
    
    $db = (new Database())->getConnection();
    // Include role_id for compatibility with role-based checks
    $stmt = $db->prepare("SELECT id, username, password, full_name, email, role_id FROM users WHERE username = ? AND status = 'active'");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    
    if ($user && password_verify($password, $user['password'])) {
        $roleId = (int)($user['role_id'] ?? 0);
        if ($roleId === 3) {
            switchSessionPortal('hr');
        } elseif ($roleId === 4) {
            switchSessionPortal('inspector');
        } else {
            switchSessionPortal('admin');
        }
        session_regenerate_id(true);
        $_SESSION = [];
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['role_id'] = $user['role_id'] ?? null;
        
        logAudit('login', 'User logged in', 'users', $user['id']);
        
        $redirect = $roleId === 1
            ? appendPortalParam(BASE_URL . 'admin/dashboard.html', 'admin')
            : getStaffDashboardUrl($roleId);
        echo json_encode(['success' => true, 'redirect' => $redirect]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid username or password']);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
}
