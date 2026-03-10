<?php
/**
 * Check Client Authentication
 */

header('Content-Type: application/json');
require_once '../../config/config.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

echo json_encode([
    'authenticated' => isClientLoggedIn(),
    'client_id' => $_SESSION['client_id'] ?? null,
    'client_name' => $_SESSION['client_name'] ?? null
]);













