<?php
require_once '../config/config.php';
require_once '../modules/payroll/_schema.php';

if (!isLoggedIn()) {
    header('Location: ' . appendPortalParam(BASE_URL . 'staff/home.html'));
    exit();
}

$roleId = (int)(getCurrentUserRoleId() ?? 0);
if ($roleId === 1 || $roleId === 0) {
    header('Location: ' . appendPortalParam(BASE_URL . 'admin/dashboard.html', 'admin'));
    exit();
}
if ($roleId === 3) {
    header('Location: ' . getStaffDashboardUrl(3));
    exit();
}
if ($roleId !== 4) {
    http_response_code(403);
    echo 'Access denied.';
    exit();
}

$db = (new Database())->getConnection();
ensurePayrollSchema($db);
$userId = (int)(getCurrentUserId() ?? 0);
$stats = [
    'assigned_inspections' => 0,
    'submitted_reports' => 0,
    'scheduled_inspections' => 0,
    'pending_attendance_verification' => 0,
];

try {
    $stmt = $db->prepare("SELECT COUNT(*) FROM inspections WHERE inspector_id = ? AND status IN ('pending','scheduled')");
    $stmt->execute([$userId]);
    $stats['assigned_inspections'] = (int)$stmt->fetchColumn();
} catch (Throwable $e) {}
try {
    $stmt = $db->prepare("SELECT COUNT(*) FROM inspections WHERE inspector_id = ? AND report_submitted_at IS NOT NULL");
    $stmt->execute([$userId]);
    $stats['submitted_reports'] = (int)$stmt->fetchColumn();
} catch (Throwable $e) {}
try {
    $stmt = $db->prepare("SELECT COUNT(*) FROM inspections WHERE inspector_id = ? AND status = 'scheduled'");
    $stmt->execute([$userId]);
    $stats['scheduled_inspections'] = (int)$stmt->fetchColumn();
} catch (Throwable $e) {}
try {
    $stmt = $db->prepare("
        SELECT COUNT(*)
        FROM payroll_attendance a
        INNER JOIN payroll_workers w ON w.worker_id = a.worker_id
        WHERE a.status = 'pending_supervisor'
          AND (w.assigned_supervisor_id = ? OR w.assigned_supervisor_id IS NULL)
    ");
    $stmt->execute([$userId]);
    $stats['pending_attendance_verification'] = (int)$stmt->fetchColumn();
} catch (Throwable $e) {}

$page_title = 'Inspector Dashboard';
include '../includes/header.php';
?>

<div class="dashboard-header">
    <div class="row align-items-end">
        <div class="col-md-8">
            <h1 class="dashboard-title">Inspector Dashboard</h1>
            <p class="dashboard-subtitle mb-0">Inspection-only workspace for assigned inspections and reporting.</p>
        </div>
    </div>
</div>

<div class="alert alert-info">
    <i class="fas fa-money-bill-wave me-1"></i>
    Each submitted inspection report applies a fixed <strong>PHP 500.00</strong> fee to the client billing.
</div>

<div class="row g-4 mb-3">
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #e3f2fd; color: #1976d2;"><i class="fas fa-clipboard-check"></i></div>
            <div class="metric-value"><?php echo (int)$stats['assigned_inspections']; ?></div>
            <div class="metric-label">Assigned Inspections</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #e8f5e9; color: #388e3c;"><i class="fas fa-file-alt"></i></div>
            <div class="metric-value"><?php echo (int)$stats['submitted_reports']; ?></div>
            <div class="metric-label">Submitted Reports</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #fff3e0; color: #f57c00;"><i class="fas fa-calendar-check"></i></div>
            <div class="metric-value"><?php echo (int)$stats['scheduled_inspections']; ?></div>
            <div class="metric-label">Scheduled Inspections</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #e8eaf6; color: #3949ab;"><i class="fas fa-user-check"></i></div>
            <div class="metric-value"><?php echo (int)$stats['pending_attendance_verification']; ?></div>
            <div class="metric-label">Pending Attendance Verification</div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <h5 class="mb-3">Quick Access</h5>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-primary" href="<?php echo moduleUrl('inspections', 'list'); ?>">
                <i class="fas fa-clipboard-check"></i> Open Assigned Inspections
            </a>
            <a class="btn btn-outline-primary" href="<?php echo moduleUrl('payroll_attendance', 'list'); ?>">
                <i class="fas fa-user-check"></i> Verify Attendance
            </a>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
