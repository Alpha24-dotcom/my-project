<?php
/**
 * Client Job Orders API
 */

header('Content-Type: application/json');
require_once '../../config/config.php';
require_once '../../modules/payroll/_schema.php';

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
ensurePayrollSchema($db);
$client_id = $_SESSION['client_id'];

try {
    $stmt = $db->prepare("
        SELECT
            p.*,
            COALESCE(labor.labor_hours, 0) AS labor_hours,
            COALESCE(labor.labor_cost, 0) AS labor_cost
        FROM projects p
        LEFT JOIN (
            SELECT
                a.project_id,
                SUM(a.worked_hours + a.overtime_hours) AS labor_hours,
                SUM(
                    (a.worked_hours * w.hourly_rate) +
                    (a.overtime_hours * (w.hourly_rate * w.overtime_multiplier))
                ) AS labor_cost
            FROM payroll_attendance a
            INNER JOIN payroll_workers w ON w.worker_id = a.worker_id
            WHERE a.status IN ('approved_hr', 'payrolled')
            GROUP BY a.project_id
        ) labor ON labor.project_id = p.id
        WHERE p.client_id = ?
        ORDER BY p.created_at DESC
    ");
    $stmt->execute([$client_id]);
    $projects = $stmt->fetchAll();

    echo json_encode([
        'success' => true,
        'projects' => $projects
    ]);
} catch (Throwable $e) {
    error_log('Client job orders API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Unable to load job orders right now.'
    ]);
}













