<?php
/**
 * Public Homepage API
 * Returns data for the public homepage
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

// Get featured projects
$stmt = $db->query("
    SELECT p.*, c.name as client_name 
    FROM projects p 
    LEFT JOIN clients c ON p.client_id = c.id 
    WHERE p.status = 'completed' 
    ORDER BY p.created_at DESC 
    LIMIT 6
");
$featured_projects = $stmt->fetchAll();

// Format projects
foreach ($featured_projects as &$project) {
    $project['description_short'] = !empty($project['description']) 
        ? substr($project['description'], 0, 100) . (strlen($project['description']) > 100 ? '...' : '')
        : '';
    $project['created_date'] = date('M Y', strtotime($project['created_at']));
}

// Get statistics
$stats = [];

$stmt = $db->query("SELECT COUNT(*) as count FROM projects WHERE status = 'completed'");
$stats['completed_projects'] = (int)$stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM clients");
$stats['happy_clients'] = (int)$stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM service_requests WHERE status = 'completed'");
$stats['services_completed'] = (int)$stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM projects WHERE status = 'active'");
$stats['active_projects'] = (int)$stmt->fetch()['count'];

echo json_encode([
    'success' => true,
    'stats' => $stats,
    'featured_projects' => $featured_projects
]);













