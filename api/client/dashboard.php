<?php
/**
 * Client Dashboard API
 */

header('Content-Type: application/json');
require_once '../../config/config.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if client is logged in
if (!isClientLoggedIn()) {
    echo json_encode(['success' => false, 'redirect' => BASE_URL . 'client/index.html']);
    exit();
}

$db = (new Database())->getConnection();
if (!$db) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server connection error. Please try again later.']);
    exit();
}
$client_id = $_SESSION['client_id'];
if (function_exists('ensureNotificationsSchema')) {
    ensureNotificationsSchema($db);
}

try {
    $hasInvoiceArchivedColumn = false;
    try {
        $colStmt = $db->prepare("SHOW COLUMNS FROM invoices LIKE 'is_archived'");
        $colStmt->execute();
        $hasInvoiceArchivedColumn = (bool)$colStmt->fetch();
    } catch (Throwable $e) {
        $hasInvoiceArchivedColumn = false;
    }
    $invoiceArchiveFilter = $hasInvoiceArchivedColumn ? ' AND COALESCE(is_archived, 0) = 0' : '';

    // Get statistics
    $stats = [];

    $stmt = $db->prepare("SELECT COUNT(*) as count FROM service_requests WHERE client_id = ?");
    $stmt->execute([$client_id]);
    $stats['service_requests'] = (int)$stmt->fetch()['count'];

    $stmt = $db->prepare("SELECT COUNT(*) as count FROM projects WHERE client_id = ?");
    $stmt->execute([$client_id]);
    $stats['projects'] = (int)$stmt->fetch()['count'];

    $stmt = $db->prepare("SELECT COUNT(*) as count FROM invoices WHERE client_id = ?" . $invoiceArchiveFilter);
    $stmt->execute([$client_id]);
    $stats['invoices'] = (int)$stmt->fetch()['count'];

    $stmt = $db->prepare("SELECT SUM(amount) as total FROM payments WHERE client_id = ? AND status = 'completed'");
    $stmt->execute([$client_id]);
    $stats['total_paid'] = (float)($stmt->fetch()['total'] ?? 0);

    // Get client name
    $stmt = $db->prepare("SELECT name FROM clients WHERE id = ?");
    $stmt->execute([$client_id]);
    $client = $stmt->fetch();

    // Get recent service requests
    $stmt = $db->prepare("
        SELECT id, service_type, status, created_at 
        FROM service_requests 
        WHERE client_id = ? 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $stmt->execute([$client_id]);
    $recent_requests = $stmt->fetchAll();

    // Get recent projects
    $stmt = $db->prepare("
        SELECT id, name, status, created_at 
        FROM projects 
        WHERE client_id = ? 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $stmt->execute([$client_id]);
    $recent_projects = $stmt->fetchAll();

    // Get recent invoices (schema-safe: no invoice_number column assumed)
    $stmt = $db->prepare("
        SELECT id, total_amount, status, created_at, invoice_date
        FROM invoices 
        WHERE client_id = ? " . $invoiceArchiveFilter . "
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $stmt->execute([$client_id]);
    $recent_invoices = $stmt->fetchAll();

    // Client reminders/notifications (manual broadcast + targeted)
    $client_notifications = [];
    try {
        $stmt = $db->prepare("
            SELECT id, title, message, category, created_at
            FROM notifications
            WHERE recipient_type = 'client'
              AND (recipient_id IS NULL OR recipient_id = ?)
              AND is_read = 0
            ORDER BY created_at DESC
            LIMIT 6
        ");
        $stmt->execute([(int)$client_id]);
        $client_notifications = $stmt->fetchAll();
    } catch (Throwable $e) {
        // Ignore if notifications table is unavailable in this deployment.
        $client_notifications = [];
    }

    echo json_encode([
        'success' => true,
        'stats' => $stats,
        'client_name' => $client['name'] ?? 'Client',
        'recent_requests' => $recent_requests,
        'recent_projects' => $recent_projects,
        'recent_invoices' => $recent_invoices,
        'notifications' => $client_notifications
    ]);
} catch (Throwable $e) {
    error_log('Client dashboard API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Unable to load dashboard at the moment.']);
}
