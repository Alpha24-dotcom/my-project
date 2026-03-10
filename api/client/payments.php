<?php
/**
 * Client Payments API
 */

header('Content-Type: application/json');
require_once '../../config/config.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check authentication
if (!isClientLoggedIn()) {
    echo json_encode(['success' => false, 'redirect' => BASE_URL . 'client/index.html']);
    exit();
}

$db = (new Database())->getConnection();
$client_id = $_SESSION['client_id'];

try {
    // Schema-safe: invoices table has no invoice_number column.
    $stmt = $db->prepare("
        SELECT
            p.*,
            inv.total_amount AS invoice_total,
            inv.due_date AS invoice_due_date
        FROM payments p
        LEFT JOIN invoices inv ON p.invoice_id = inv.id
        WHERE p.client_id = ?
        ORDER BY p.created_at DESC
    ");
    $stmt->execute([$client_id]);
    $payments = $stmt->fetchAll();

    echo json_encode([
        'success' => true,
        'payments' => $payments
    ]);
} catch (Throwable $e) {
    error_log('Client payments API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Unable to load payments right now.'
    ]);
}













