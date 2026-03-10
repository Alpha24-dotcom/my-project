<?php
/**
 * Client Invoices API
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
    $hasArchivedColumn = false;
    try {
        $colStmt = $db->prepare("SHOW COLUMNS FROM invoices LIKE 'is_archived'");
        $colStmt->execute();
        $hasArchivedColumn = (bool)$colStmt->fetch();
    } catch (Throwable $e) {
        $hasArchivedColumn = false;
    }
    $archiveFilter = $hasArchivedColumn ? ' AND COALESCE(i.is_archived, 0) = 0' : '';

    $stmt = $db->prepare("
        SELECT
            i.*,
            COALESCE(SUM(CASE WHEN p.status = 'completed' THEN p.amount ELSE 0 END), 0) AS paid_amount
        FROM invoices i
        LEFT JOIN payments p ON p.invoice_id = i.id AND p.client_id = i.client_id
        WHERE i.client_id = ?
          {$archiveFilter}
        GROUP BY i.id
        ORDER BY i.created_at DESC
    ");
    $stmt->execute([$client_id]);
    $invoices = $stmt->fetchAll();

    foreach ($invoices as &$invoice) {
        $invoice['paid_amount'] = (float)($invoice['paid_amount'] ?? 0);
        $invoice['balance'] = max(0, (float)($invoice['total_amount'] ?? 0) - $invoice['paid_amount']);

        $itemStmt = $db->prepare("SELECT * FROM invoice_items WHERE invoice_id = ?");
        $itemStmt->execute([$invoice['id']]);
        $invoice['items'] = $itemStmt->fetchAll();
    }

    echo json_encode([
        'success' => true,
        'invoices' => $invoices
    ]);
} catch (Throwable $e) {
    error_log('Client invoices API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Unable to load invoices right now.'
    ]);
}













