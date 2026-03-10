<?php
/**
 * Check Admin Authentication
 */

header('Content-Type: application/json');
require_once '../../config/config.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

echo json_encode([
    'authenticated' => isLoggedIn(),
    'user_id' => $_SESSION['user_id'] ?? null,
    'username' => $_SESSION['username'] ?? null,
    'role_id' => $_SESSION['role_id'] ?? null,
    'portal' => getCurrentPortalContext(),
    'session_cookie' => session_name()
]);













