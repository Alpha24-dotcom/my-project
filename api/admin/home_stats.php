<?php
/**
 * Admin Homepage Statistics API
 */

header('Content-Type: application/json');
require_once '../../config/config.php';

try {
    $db = (new Database())->getConnection();
    if (!$db) {
        throw new RuntimeException('Database connection failed.');
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server connection error.']);
    exit();
}

$stats = [];

$stmt = $db->query("SELECT COUNT(*) as count FROM clients");
$stats['clients'] = (int)$stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM projects WHERE status = 'active'");
$stats['active_projects'] = (int)$stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM service_requests WHERE status = 'pending'");
$stats['pending_requests'] = (int)$stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM invoices WHERE status IN ('unpaid', 'partial')");
$stats['unpaid_invoices'] = (int)$stmt->fetch()['count'];

echo json_encode([
    'success' => true,
    'stats' => $stats
]);













