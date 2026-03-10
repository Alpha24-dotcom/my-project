<?php
/**
 * Admin Dashboard Statistics API
 */

header('Content-Type: application/json');
require_once '../../config/config.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

requireLogin();

$db = (new Database())->getConnection();

// Get statistics
$stats = [];

$stmt = $db->query("SELECT COUNT(*) as count FROM clients");
$stats['clients'] = (int)$stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM service_requests");
$stats['service_requests'] = (int)$stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM quotations WHERE status = 'pending'");
$stats['pending_quotations'] = (int)$stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM projects WHERE status = 'active'");
$stats['active_projects'] = (int)$stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM invoices WHERE status = 'unpaid'");
$stats['unpaid_invoices'] = (int)$stmt->fetch()['count'];

$stmt = $db->query("SELECT SUM(amount) as total FROM payments WHERE status = 'completed'");
$stats['total_revenue'] = (float)($stmt->fetch()['total'] ?? 0);

// Monthly Revenue (current month)
$stmt = $db->query("
    SELECT SUM(amount) as total 
    FROM payments 
    WHERE status = 'completed' 
    AND MONTH(payment_date) = MONTH(CURDATE()) 
    AND YEAR(payment_date) = YEAR(CURDATE())
");
$stats['monthly_revenue'] = (float)($stmt->fetch()['total'] ?? 0);

// Total Employees (from users table)
$stmt = $db->query("SELECT COUNT(*) as count FROM users WHERE status = 'active'");
$stats['total_employees'] = (int)$stmt->fetch()['count'];

// Total Customers
$stats['total_customers'] = $stats['clients'];

// Completed Projects
$stmt = $db->query("SELECT COUNT(*) as count FROM projects WHERE status = 'completed'");
$stats['completed_projects'] = (int)$stmt->fetch()['count'];

// Pending Projects
$stmt = $db->query("SELECT COUNT(*) as count FROM projects WHERE status = 'active' AND start_date IS NULL");
$pendingCount = (int)$stmt->fetch()['count'];
$stmt = $db->query("SELECT COUNT(*) as count FROM projects WHERE status = 'on_hold'");
$pendingCount += (int)$stmt->fetch()['count'];
$stats['pending_projects'] = $pendingCount;

// Low Stock Items (placeholder - would need inventory table)
$stats['low_stock_items'] = 0;

// Project Status Distribution
$project_status = [];
$stmt = $db->query("SELECT status, COUNT(*) as count FROM projects GROUP BY status");
$statusData = $stmt->fetchAll();
foreach ($statusData as $row) {
    $status = $row['status'];
    $count = (int)$row['count'];
    if ($status === 'active') {
        $project_status['active'] = $count;
    } elseif ($status === 'completed') {
        $project_status['completed'] = $count;
    } elseif ($status === 'on_hold') {
        $project_status['on_hold'] = $count;
    } elseif ($status === 'cancelled') {
        $project_status['cancelled'] = $count;
    }
}
// Count pending (active projects without start date)
$stmt = $db->query("SELECT COUNT(*) as count FROM projects WHERE status = 'active' AND start_date IS NULL");
$project_status['pending'] = (int)$stmt->fetch()['count'];

// Recent Service Requests
$stmt = $db->query("
    SELECT sr.*, c.name as client_name 
    FROM service_requests sr 
    LEFT JOIN clients c ON sr.client_id = c.id 
    ORDER BY sr.created_at DESC 
    LIMIT 5
");
$recent_requests = $stmt->fetchAll();

// Recent Projects
$stmt = $db->query("
    SELECT p.*, c.name as client_name 
    FROM projects p 
    LEFT JOIN clients c ON p.client_id = c.id 
    ORDER BY p.created_at DESC 
    LIMIT 5
");
$recent_projects = $stmt->fetchAll();

echo json_encode([
    'success' => true,
    'stats' => $stats,
    'project_status' => $project_status,
    'recent_requests' => $recent_requests,
    'recent_projects' => $recent_projects
]);

