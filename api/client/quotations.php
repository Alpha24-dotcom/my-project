<?php
/**
 * Client Quotations API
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
        $colStmt = $db->prepare("SHOW COLUMNS FROM quotations LIKE 'is_archived'");
        $colStmt->execute();
        $hasArchivedColumn = (bool)$colStmt->fetch();
    } catch (Throwable $e) {
        $hasArchivedColumn = false;
    }
    $archiveFilter = $hasArchivedColumn ? ' AND COALESCE(q.is_archived, 0) = 0' : '';

    // Schema-safe: use project link; service_request_id does not exist on quotations.
    $stmt = $db->prepare("
        SELECT
            q.*,
            p.name AS project_name,
            p.project_name AS legacy_project_name
        FROM quotations q
        LEFT JOIN projects p ON q.project_id = p.id
        WHERE q.client_id = ?
          {$archiveFilter}
        ORDER BY q.created_at DESC
    ");
    $stmt->execute([$client_id]);
    $quotations = $stmt->fetchAll();

    foreach ($quotations as &$quotation) {
        $itemStmt = $db->prepare("SELECT * FROM quotation_items WHERE quotation_id = ?");
        $itemStmt->execute([$quotation['id']]);
        $quotation['items'] = $itemStmt->fetchAll();

        $subtotal = 0.0;
        foreach ($quotation['items'] as $item) {
            $lineTotal = isset($item['total_price'])
                ? (float)$item['total_price']
                : ((float)($item['quantity'] ?? 0) * (float)($item['unit_price'] ?? 0));
            $subtotal += $lineTotal;
        }
        $subtotal = round($subtotal, 2);
        $taxRate = max(0.0, (float)($quotation['tax_rate'] ?? 0));
        $taxAmount = round(($subtotal * $taxRate) / 100, 2);
        $grandTotal = round($subtotal + $taxAmount, 2);

        $quotation['subtotal_amount'] = $subtotal;
        $quotation['tax_amount'] = $taxAmount;
        $quotation['total_amount'] = $grandTotal;
    }

    echo json_encode([
        'success' => true,
        'quotations' => $quotations
    ]);
} catch (Throwable $e) {
    error_log('Client quotations API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Unable to load quotations right now.'
    ]);
}













