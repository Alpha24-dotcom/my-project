<?php
require_once '../config/config.php';
require_once '../modules/inspections/_schema.php';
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
if ($roleId === 4) {
    header('Location: ' . getStaffDashboardUrl(4));
    exit();
}
if ($roleId !== 3) {
    http_response_code(403);
    echo 'Access denied.';
    exit();
}

$db = (new Database())->getConnection();
if ($db instanceof PDO) {
    ensureInspectionReportingSchema($db);
    ensurePayrollSchema($db);
    ensureTableArchivable($db, 'inspections');
    ensureTableArchivable($db, 'quotations');
}

$stats = [
    'unpaid_invoices' => 0,
    'pending_quotations' => 0,
    'pending_payments' => 0,
    'recent_receipts' => 0,
    'reports_ready_for_quotation' => 0,
    'pending_attendance_supervisor' => 0,
    'pending_attendance_hr' => 0,
];
$inspectionReports = [];
if (!function_exists('dashboardShortText')) {
    function dashboardShortText(string $text, int $limit = 120): string {
        $clean = trim($text);
        if ($clean === '' || $limit <= 0) {
            return $clean;
        }
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            return mb_strlen($clean) > $limit ? (mb_substr($clean, 0, $limit - 3) . '...') : $clean;
        }
        return strlen($clean) > $limit ? (substr($clean, 0, $limit - 3) . '...') : $clean;
    }
}

try {
    $stats['unpaid_invoices'] = (int)$db->query("SELECT COUNT(*) FROM invoices WHERE status IN ('unpaid','partial') AND COALESCE(is_archived, 0) = 0")->fetchColumn();
} catch (Throwable $e) {}
try {
    $stats['pending_quotations'] = (int)$db->query("SELECT COUNT(*) FROM quotations WHERE status = 'pending' AND COALESCE(is_archived, 0) = 0")->fetchColumn();
} catch (Throwable $e) {}
try {
    $stats['pending_payments'] = (int)$db->query("SELECT COUNT(*) FROM payments WHERE status = 'pending' AND COALESCE(is_archived, 0) = 0")->fetchColumn();
} catch (Throwable $e) {}
try {
    $stats['recent_receipts'] = (int)$db->query("SELECT COUNT(*) FROM receipts WHERE COALESCE(is_archived, 0) = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn();
} catch (Throwable $e) {}
try {
    $stats['reports_ready_for_quotation'] = (int)$db->query("
        SELECT COUNT(DISTINCT i.project_id)
        FROM inspections i
        LEFT JOIN quotations q
            ON q.project_id = i.project_id
           AND COALESCE(q.is_archived, 0) = 0
        WHERE i.project_id IS NOT NULL
          AND i.report_submitted_at IS NOT NULL
          AND COALESCE(i.is_archived, 0) = 0
          AND q.id IS NULL
    ")->fetchColumn();
} catch (Throwable $e) {}
try {
    $stats['pending_attendance_supervisor'] = (int)$db->query("SELECT COUNT(*) FROM payroll_attendance WHERE status = 'pending_supervisor'")->fetchColumn();
} catch (Throwable $e) {}
try {
    $stats['pending_attendance_hr'] = (int)$db->query("SELECT COUNT(*) FROM payroll_attendance WHERE status = 'verified'")->fetchColumn();
} catch (Throwable $e) {}

try {
    $stmt = $db->query("
        SELECT
            i.id,
            i.project_id,
            i.report_submitted_at,
            i.problem_details,
            i.tools_required,
            i.inspection_report,
            i.status AS inspection_status,
            c.name AS client_name,
            p.name AS project_name,
            COALESCE(u.full_name, u.username) AS inspector_name,
            q.id AS quotation_id,
            q.status AS quotation_status
        FROM inspections i
        INNER JOIN (
            SELECT project_id, MAX(id) AS latest_inspection_id
            FROM inspections
            WHERE project_id IS NOT NULL
              AND report_submitted_at IS NOT NULL
              AND COALESCE(is_archived, 0) = 0
            GROUP BY project_id
        ) latest ON latest.latest_inspection_id = i.id
        LEFT JOIN clients c ON c.id = i.client_id
        LEFT JOIN projects p ON p.id = i.project_id
        LEFT JOIN users u ON u.id = i.inspector_id
        LEFT JOIN quotations q
            ON q.project_id = i.project_id
           AND COALESCE(q.is_archived, 0) = 0
        WHERE i.report_submitted_at IS NOT NULL
          AND COALESCE(i.is_archived, 0) = 0
        ORDER BY i.report_submitted_at DESC
        LIMIT 20
    ");
    $inspectionReports = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
} catch (Throwable $e) {
    $inspectionReports = [];
}

$page_title = 'HR Dashboard';
include '../includes/header.php';
?>

<div class="dashboard-header">
    <div class="row align-items-end">
        <div class="col-md-8">
            <h1 class="dashboard-title">HR Dashboard</h1>
            <p class="dashboard-subtitle mb-0">Manage payroll and accounting workflows.</p>
        </div>
    </div>
</div>

<div class="row g-4 mb-3">
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #fff3e0; color: #f57c00;"><i class="fas fa-file-invoice"></i></div>
            <div class="metric-value"><?php echo (int)$stats['unpaid_invoices']; ?></div>
            <div class="metric-label">Unpaid Invoices</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #e3f2fd; color: #1976d2;"><i class="fas fa-file-signature"></i></div>
            <div class="metric-value"><?php echo (int)$stats['pending_quotations']; ?></div>
            <div class="metric-label">Pending Quotations</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #e8f5e9; color: #388e3c;"><i class="fas fa-credit-card"></i></div>
            <div class="metric-value"><?php echo (int)$stats['pending_payments']; ?></div>
            <div class="metric-label">Pending Payments</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #f3e5f5; color: #7b1fa2;"><i class="fas fa-file-invoice-dollar"></i></div>
            <div class="metric-value"><?php echo (int)$stats['recent_receipts']; ?></div>
            <div class="metric-label">Receipts (Last 7 Days)</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #e8f5e9; color: #2e7d32;"><i class="fas fa-clipboard-check"></i></div>
            <div class="metric-value"><?php echo (int)$stats['reports_ready_for_quotation']; ?></div>
            <div class="metric-label">Reports Ready For Quotation</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #fff3e0; color: #ef6c00;"><i class="fas fa-user-check"></i></div>
            <div class="metric-value"><?php echo (int)$stats['pending_attendance_supervisor']; ?></div>
            <div class="metric-label">Pending Supervisor Verification</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #e3f2fd; color: #1565c0;"><i class="fas fa-user-shield"></i></div>
            <div class="metric-value"><?php echo (int)$stats['pending_attendance_hr']; ?></div>
            <div class="metric-label">Pending HR Approval</div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h5 class="mb-3">Quick Access: Payroll & Accounting</h5>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-primary" href="<?php echo moduleUrl('messages', 'list'); ?>"><i class="fas fa-comments"></i> Client Messages</a>
            <a class="btn btn-primary" href="<?php echo moduleUrl('payroll_workers', 'list'); ?>"><i class="fas fa-users"></i> Worker Registry</a>
            <a class="btn btn-outline-primary" href="<?php echo moduleUrl('payroll_attendance', 'list'); ?>"><i class="fas fa-clock"></i> Attendance Control</a>
            <a class="btn btn-outline-primary" href="<?php echo moduleUrl('payroll_runs', 'list'); ?>"><i class="fas fa-calculator"></i> Payroll Runs</a>
            <a class="btn btn-outline-primary" href="<?php echo moduleUrl('payment_schedules', 'list'); ?>"><i class="fas fa-calendar-day"></i> Payment Schedules</a>
            <a class="btn btn-outline-primary" href="<?php echo moduleUrl('payments', 'list'); ?>"><i class="fas fa-credit-card"></i> Payments</a>
            <a class="btn btn-outline-primary" href="<?php echo moduleUrl('invoices', 'list'); ?>"><i class="fas fa-calculator"></i> Accounting</a>
            <a class="btn btn-outline-primary" href="<?php echo moduleUrl('receipts', 'list'); ?>"><i class="fas fa-file-invoice"></i> Receipts</a>
            <a class="btn btn-outline-primary" href="<?php echo moduleUrl('quotations', 'list'); ?>"><i class="fas fa-file-signature"></i> Quotations</a>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Inspector Reports For Final Quotation</h5>
        <a class="btn btn-sm btn-outline-primary" href="<?php echo htmlspecialchars(moduleUrl('quotations', 'list')); ?>">
            <i class="fas fa-file-signature"></i> View Quotations
        </a>
    </div>
    <div class="card-body">
        <?php if (empty($inspectionReports)): ?>
            <p class="text-muted mb-0">No submitted inspection reports yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Report</th>
                            <th>Submitted</th>
                            <th>Client / Project</th>
                            <th>Inspector Findings</th>
                            <th>Quotation Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($inspectionReports as $row): ?>
                            <?php
                                $reportId = (int)($row['id'] ?? 0);
                                $projectId = (int)($row['project_id'] ?? 0);
                                $quotationId = (int)($row['quotation_id'] ?? 0);
                                $problemDetails = trim((string)($row['problem_details'] ?? ''));
                                $toolsRequired = trim((string)($row['tools_required'] ?? ''));
                                $inspectionReport = trim((string)($row['inspection_report'] ?? ''));
                                $createQuotationUrl = appendPortalParam(
                                    BASE_URL . 'modules/quotations/add.php?project_id=' . $projectId . '&inspection_id=' . $reportId,
                                    'hr'
                                );
                                $viewQuotationUrl = appendPortalParam(BASE_URL . 'modules/quotations/view.php?id=' . $quotationId, 'hr');
                                $addItemsUrl = appendPortalParam(BASE_URL . 'modules/quotation_items/add.php?quotation_id=' . $quotationId, 'hr');
                            ?>
                            <tr>
                                <td>
                                    <div><strong>#<?php echo $reportId; ?></strong></div>
                                    <div class="small text-muted text-capitalize"><?php echo htmlspecialchars((string)($row['inspection_status'] ?? 'completed')); ?></div>
                                </td>
                                <td>
                                    <?php if (!empty($row['report_submitted_at'])): ?>
                                        <?php echo date('M d, Y h:i A', strtotime((string)$row['report_submitted_at'])); ?>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><strong><?php echo htmlspecialchars((string)($row['client_name'] ?? 'N/A')); ?></strong></div>
                                    <div class="small text-muted"><?php echo htmlspecialchars((string)($row['project_name'] ?? 'No project')); ?></div>
                                    <div class="small text-muted">Inspector: <?php echo htmlspecialchars((string)($row['inspector_name'] ?? 'N/A')); ?></div>
                                </td>
                                <td>
                                    <div class="small"><strong>Problem:</strong> <?php echo htmlspecialchars($problemDetails !== '' ? dashboardShortText($problemDetails, 120) : '-'); ?></div>
                                    <div class="small"><strong>Tools/Materials:</strong> <?php echo htmlspecialchars($toolsRequired !== '' ? dashboardShortText($toolsRequired, 120) : '-'); ?></div>
                                    <div class="small"><strong>Findings:</strong> <?php echo htmlspecialchars($inspectionReport !== '' ? dashboardShortText($inspectionReport, 120) : '-'); ?></div>
                                </td>
                                <td class="text-nowrap">
                                    <?php if ($quotationId > 0): ?>
                                        <span class="badge status-<?php echo strtolower((string)($row['quotation_status'] ?? 'pending')); ?>">
                                            <?php echo htmlspecialchars((string)($row['quotation_status'] ?? 'pending')); ?>
                                        </span>
                                        <div class="mt-2 d-flex gap-1">
                                            <a class="btn btn-sm btn-outline-primary" href="<?php echo htmlspecialchars($viewQuotationUrl); ?>">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                            <a class="btn btn-sm btn-outline-secondary" href="<?php echo htmlspecialchars($addItemsUrl); ?>">
                                                <i class="fas fa-list"></i> Add Items
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <a class="btn btn-sm btn-primary" href="<?php echo htmlspecialchars($createQuotationUrl); ?>">
                                            <i class="fas fa-file-signature"></i> Create Final Quotation
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
