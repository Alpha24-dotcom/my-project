<?php
require_once '../../config/config.php';
requireRoles([3]);
require_once '../../modules/payroll/_schema.php';

$db = (new Database())->getConnection();
ensurePayrollSchema($db);

$view = (($_GET['view'] ?? 'active') === 'archived') ? 'archived' : 'active';
$isArchived = $view === 'archived' ? 1 : 0;

if (isset($_GET['archive']) && is_numeric($_GET['archive'])) {
    $id = (int)$_GET['archive'];
    $res = archiveRecord($db, 'payroll_workers', $id, 'worker_id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Worker archived successfully.'
        : ($res['error'] ?? 'Failed to archive worker.');
    header('Location: list.php?view=active');
    exit();
}

if (isset($_GET['restore']) && is_numeric($_GET['restore'])) {
    $id = (int)$_GET['restore'];
    $res = restoreArchivedRecord($db, 'payroll_workers', $id, 'worker_id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Worker restored successfully.'
        : ($res['error'] ?? 'Failed to restore worker.');
    header('Location: list.php?view=archived');
    exit();
}

if (isset($_GET['regen_qr']) && is_numeric($_GET['regen_qr'])) {
    $id = (int)$_GET['regen_qr'];
    try {
        $stmt = $db->prepare("SELECT worker_id FROM payroll_workers WHERE worker_id = ? AND COALESCE(is_archived, 0) = 0");
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            throw new RuntimeException('Worker not found.');
        }

        $newToken = payrollGenerateRandomToken(48);
        $upd = $db->prepare("UPDATE payroll_workers SET qr_token = ?, qr_last_generated_at = NOW(), updated_at = NOW() WHERE worker_id = ?");
        $upd->execute([$newToken, $id]);
        logAudit('update', 'Regenerated worker QR token for worker ID: ' . $id, 'payroll_workers', $id);
        $_SESSION['success_message'] = 'Worker QR code regenerated successfully.';
    } catch (Throwable $e) {
        $_SESSION['error_message'] = 'Failed to regenerate QR code.';
    }
    header('Location: list.php?view=' . urlencode($view));
    exit();
}

$stmt = $db->prepare("
    SELECT
        w.worker_id,
        w.employee_code,
        w.full_name,
        w.job_title,
        w.hourly_rate,
        w.overtime_multiplier,
        w.is_active,
        w.qr_last_generated_at,
        w.created_at,
        COALESCE(u.full_name, u.username) AS supervisor_name,
        COALESCE(att.total_hours, 0) AS total_hours,
        COALESCE(att.pending_count, 0) AS pending_count
    FROM payroll_workers w
    LEFT JOIN users u ON u.id = w.assigned_supervisor_id
    LEFT JOIN (
        SELECT
            worker_id,
            SUM(worked_hours + overtime_hours) AS total_hours,
            SUM(CASE WHEN status IN ('pending_supervisor', 'verified') THEN 1 ELSE 0 END) AS pending_count
        FROM payroll_attendance
        GROUP BY worker_id
    ) att ON att.worker_id = w.worker_id
    WHERE COALESCE(w.is_archived, 0) = ?
    ORDER BY w.is_active DESC, w.full_name ASC
");
$stmt->execute([$isArchived]);
$workers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Payroll Worker Registry';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Payroll Worker Registry</h1>
    <div class="d-flex gap-2">
        <div class="btn-group">
            <a href="list.php?view=active" class="btn btn-sm <?php echo $view === 'active' ? 'btn-primary' : 'btn-outline-primary'; ?>">Active</a>
            <a href="list.php?view=archived" class="btn btn-sm <?php echo $view === 'archived' ? 'btn-primary' : 'btn-outline-primary'; ?>">Archived</a>
        </div>
        <a href="add.php" class="btn btn-primary"><i class="fas fa-user-plus"></i> Register Worker</a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Worker</th>
                        <th>Supervisor</th>
                        <th class="text-end">Hourly Rate</th>
                        <th class="text-end">Total Hours</th>
                        <th class="text-center">Pending Check</th>
                        <th>Status</th>
                        <th>QR</th>
                        <th class="text-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($workers)): ?>
                        <tr><td colspan="9" class="text-center text-muted">No workers found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($workers as $worker): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($worker['employee_code']); ?></strong></td>
                                <td>
                                    <div><?php echo htmlspecialchars($worker['full_name']); ?></div>
                                    <div class="small text-muted"><?php echo htmlspecialchars((string)($worker['job_title'] ?? 'Worker')); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars((string)($worker['supervisor_name'] ?? 'Any Inspector')); ?></td>
                                <td class="text-end"><?php echo number_format((float)$worker['hourly_rate'], 2); ?></td>
                                <td class="text-end"><?php echo number_format((float)$worker['total_hours'], 2); ?></td>
                                <td class="text-center"><?php echo (int)$worker['pending_count']; ?></td>
                                <td>
                                    <?php if ((int)($worker['is_active'] ?? 0) === 1): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="view.php?id=<?php echo (int)$worker['worker_id']; ?>" class="btn btn-sm btn-outline-primary" title="View QR">
                                        <i class="fas fa-qrcode"></i> View
                                    </a>
                                </td>
                                <td class="text-nowrap">
                                    <div class="d-inline-flex align-items-center gap-1 flex-nowrap">
                                        <a href="view.php?id=<?php echo (int)$worker['worker_id']; ?>" class="btn btn-sm btn-info" title="View Worker"><i class="fas fa-eye"></i></a>
                                        <?php if ($view === 'archived'): ?>
                                            <a href="?restore=<?php echo (int)$worker['worker_id']; ?>" class="btn btn-sm btn-success" title="Restore"><i class="fas fa-undo"></i></a>
                                        <?php else: ?>
                                            <a href="edit.php?id=<?php echo (int)$worker['worker_id']; ?>" class="btn btn-sm btn-warning" title="Edit Worker"><i class="fas fa-edit"></i></a>
                                            <a href="?regen_qr=<?php echo (int)$worker['worker_id']; ?>&view=<?php echo htmlspecialchars($view); ?>" class="btn btn-sm btn-secondary" title="Regenerate QR Token"><i class="fas fa-sync"></i></a>
                                            <a href="?archive=<?php echo (int)$worker['worker_id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Archive Worker"><i class="fas fa-archive"></i></a>
                                        <?php endif; ?>
                                    </div>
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
