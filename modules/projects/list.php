<?php
require_once '../../config/config.php';
requireLogin();
require_once '../../modules/projects/_schema.php';
require_once '../../modules/payroll/_schema.php';

$page_title = 'Job Orders';

$db = (new Database())->getConnection();
ensureProjectsServiceRequestLink($db);
ensureProjectsAppointmentLink($db);
ensurePayrollSchema($db);
ensureArchiveSchema($db);
ensureTableArchivable($db, 'projects');

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $res = archiveRecord($db, 'projects', $id, 'id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Job order archived successfully'
        : ($res['error'] ?? 'Failed to archive job order');
    header('Location: list.php');
    exit();
}

if (isset($_GET['restore']) && is_numeric($_GET['restore'])) {
    $id = (int)$_GET['restore'];
    $res = restoreArchivedRecord($db, 'projects', $id, 'id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Job order restored successfully'
        : ($res['error'] ?? 'Failed to restore job order');
    header('Location: list.php');
    exit();
}

$view = (($_GET['view'] ?? 'active') === 'archived') ? 'archived' : 'active';
$isArchived = $view === 'archived' ? 1 : 0;

$stmt = $db->query("
    SELECT
        p.*,
        c.name as client_name,
        a.appointment_id AS appointment_exists_id,
        a.status AS appointment_status,
        a.appointment_date,
        COALESCE(payroll_labor.labor_hours, 0) AS labor_hours,
        COALESCE(payroll_labor.labor_cost, 0) AS labor_cost
    FROM projects p 
    LEFT JOIN clients c ON p.client_id = c.id 
    LEFT JOIN appointments a ON a.appointment_id = p.appointment_id
    LEFT JOIN (
        SELECT
            pa.project_id,
            SUM(pa.worked_hours + pa.overtime_hours) AS labor_hours,
            SUM(
                (pa.worked_hours * pw.hourly_rate) +
                (pa.overtime_hours * (pw.hourly_rate * pw.overtime_multiplier))
            ) AS labor_cost
        FROM payroll_attendance pa
        INNER JOIN payroll_workers pw ON pw.worker_id = pa.worker_id
        WHERE pa.status IN ('approved_hr', 'payrolled')
        GROUP BY pa.project_id
    ) payroll_labor ON payroll_labor.project_id = p.id
    WHERE COALESCE(p.is_archived, 0) = " . (int)$isArchived . "
    ORDER BY p.created_at DESC
");
$projects = $stmt->fetchAll();
$activeProjectDisplayMap = getProjectDisplayMap($db, true);

$serviceRequestDisplayMap = [];
$nextServiceRequestDisplay = 1;
foreach ($projects as $projectRow) {
    $rawServiceRequestId = (int)($projectRow['service_request_id'] ?? 0);
    if ($rawServiceRequestId > 0 && !isset($serviceRequestDisplayMap[$rawServiceRequestId])) {
        $serviceRequestDisplayMap[$rawServiceRequestId] = $nextServiceRequestDisplay;
        $nextServiceRequestDisplay++;
    }
}

include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Job Orders</h1>
    <div class="btn-group">
        <a href="list.php?view=active" class="btn btn-sm <?php echo $view === 'active' ? 'btn-primary' : 'btn-outline-primary'; ?>">Active</a>
        <a href="list.php?view=archived" class="btn btn-sm <?php echo $view === 'archived' ? 'btn-primary' : 'btn-outline-primary'; ?>">Archived</a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Job Order</th>
                        <th>Client</th>
                        <th>Service Request</th>
                        <th>Appointment</th>
                        <th>Status</th>
                        <th class="text-end">Labor Hours</th>
                        <th class="text-end">Labor Cost</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($projects)): ?>
                        <tr><td colspan="11" class="text-center text-muted">No job orders found</td></tr>
                    <?php else: ?>
                        <?php foreach ($projects as $idx => $p): ?>
                            <?php $srId = (int)($p['service_request_id'] ?? 0); ?>
                            <?php
                                $projectId = (int)($p['id'] ?? 0);
                                $displayProjectId = (int)($activeProjectDisplayMap[$projectId] ?? ((int)$idx + 1));
                                $appointmentId = (int)($p['appointment_exists_id'] ?? 0);
                                $appointmentStatus = trim((string)($p['appointment_status'] ?? ''));
                                $appointmentDate = trim((string)($p['appointment_date'] ?? ''));
                                $scheduleReturnUrl = urlencode('../projects/list.php?view=' . $view);
                                $displayServiceRequestId = $srId > 0
                                    ? (int)($serviceRequestDisplayMap[$srId] ?? 0)
                                    : 0;
                                $projectName = (string)($p['name'] ?? '');
                                if (
                                    $displayProjectId > 0
                                    && preg_match('/^Service Request #\d+\s*-\s*/i', $projectName)
                                ) {
                                    $projectName = preg_replace(
                                        '/^Service Request #\d+\s*-\s*/i',
                                        'Job Order #' . $displayProjectId . ' - ',
                                        $projectName
                                    ) ?? $projectName;
                                } elseif (
                                    $displayProjectId > 0
                                    && preg_match('/^Job Order\s*-\s*/i', $projectName)
                                ) {
                                    $projectName = preg_replace(
                                        '/^Job Order\s*-\s*/i',
                                        'Job Order #' . $displayProjectId . ' - ',
                                        $projectName
                                    ) ?? $projectName;
                                }
                            ?>
                            <tr>
                                <td><?php echo $displayProjectId; ?></td>
                                <td><?php echo htmlspecialchars($projectName); ?></td>
                                <td><?php echo htmlspecialchars($p['client_name'] ?? 'N/A'); ?></td>
                                <td>
                                    <?php if ($srId > 0): ?>
                                        <a class="btn btn-sm btn-outline-primary" href="<?php echo BASE_URL; ?>modules/service_requests/edit.php?id=<?php echo $srId; ?>" title="Open Service Request">
                                            #<?php echo $displayServiceRequestId > 0 ? $displayServiceRequestId : $srId; ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap">
                                    <?php if ($appointmentId > 0): ?>
                                        <a href="<?php echo BASE_URL; ?>modules/appointments/edit.php?id=<?php echo $appointmentId; ?>&project_id=<?php echo (int)$p['id']; ?>&return_url=<?php echo $scheduleReturnUrl; ?>" class="btn btn-sm btn-outline-info" title="Manage Appointment">
                                            <i class="fas fa-calendar-check"></i>
                                            <?php echo $appointmentDate !== '' ? date('M d, Y H:i', strtotime($appointmentDate)) : ('#' . $appointmentId); ?>
                                        </a>
                                        <div class="small text-muted mt-1">
                                            <?php echo $appointmentStatus !== '' ? htmlspecialchars($appointmentStatus) : 'Scheduled'; ?>
                                        </div>
                                    <?php else: ?>
                                        <a href="<?php echo BASE_URL; ?>modules/appointments/add.php?project_id=<?php echo (int)$p['id']; ?>&client_id=<?php echo (int)($p['client_id'] ?? 0); ?>&return_url=<?php echo $scheduleReturnUrl; ?>" class="btn btn-sm btn-outline-secondary" title="Set Appointment">
                                            <i class="fas fa-calendar-plus"></i> Set Schedule
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge status-<?php echo strtolower($p['status'] ?? 'active'); ?>"><?php echo htmlspecialchars($p['status'] ?? 'Active'); ?></span></td>
                                <td class="text-end"><?php echo number_format((float)($p['labor_hours'] ?? 0), 2); ?></td>
                                <td class="text-end"><?php echo number_format((float)($p['labor_cost'] ?? 0), 2); ?></td>
                                <td><?php echo $p['start_date'] ? date('M d, Y', strtotime($p['start_date'])) : 'N/A'; ?></td>
                                <td><?php echo $p['end_date'] ? date('M d, Y', strtotime($p['end_date'])) : 'N/A'; ?></td>
                                <td class="d-flex gap-1">
                                    <a href="contract.php?id=<?php echo $p['id']; ?>" class="btn btn-sm btn-info" title="Generate Contract">
                                        <i class="fas fa-file-signature"></i>
                                    </a>
                                    <a href="edit.php?id=<?php echo $p['id']; ?>" class="btn btn-sm btn-warning" title="Edit Job Order">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($view === 'archived'): ?>
                                        <a href="?restore=<?php echo $p['id']; ?>" class="btn btn-sm btn-success" title="Restore Job Order"><i class="fas fa-undo"></i></a>
                                    <?php else: ?>
                                        <a href="?delete=<?php echo $p['id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Archive Job Order"><i class="fas fa-archive"></i></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
