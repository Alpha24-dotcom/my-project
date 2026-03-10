<?php
require_once '../../config/config.php';
requireRoles([3, 4]);
require_once '../../modules/payroll/_schema.php';

$db = (new Database())->getConnection();
ensurePayrollSchema($db);
ensureArchiveSchema($db);
ensureTableArchivable($db, 'projects');

$roleId = (int)(getCurrentUserRoleId() ?? 0);
$currentUserId = (int)(getCurrentUserId() ?? 0);
$isHrOrAdmin = $roleId === 3;
$isInspectorOrAdmin = $roleId === 4;

if (isset($_GET['verify']) && is_numeric($_GET['verify']) && $isInspectorOrAdmin) {
    $attendanceId = (int)$_GET['verify'];
    $stmt = $db->prepare("
        UPDATE payroll_attendance
        SET status = 'verified',
            supervisor_id = ?,
            supervisor_verified_at = NOW(),
            updated_at = NOW()
        WHERE attendance_id = ?
          AND status = 'pending_supervisor'
    ");
    $stmt->execute([$currentUserId ?: null, $attendanceId]);
    $_SESSION[$stmt->rowCount() > 0 ? 'success_message' : 'error_message'] = $stmt->rowCount() > 0
        ? 'Attendance verified by supervisor.'
        : 'Attendance is not pending supervisor verification.';
    header('Location: list.php');
    exit();
}

if (isset($_GET['approve']) && is_numeric($_GET['approve']) && $isHrOrAdmin) {
    $attendanceId = (int)$_GET['approve'];
    $stmt = $db->prepare("
        UPDATE payroll_attendance
        SET status = 'approved_hr',
            hr_approved_by = ?,
            hr_approved_at = NOW(),
            updated_at = NOW()
        WHERE attendance_id = ?
          AND status = 'verified'
    ");
    $stmt->execute([$currentUserId ?: null, $attendanceId]);
    $_SESSION[$stmt->rowCount() > 0 ? 'success_message' : 'error_message'] = $stmt->rowCount() > 0
        ? 'Attendance approved for payroll computation.'
        : 'Attendance must be verified before HR approval.';
    header('Location: list.php');
    exit();
}

if (isset($_GET['reject']) && is_numeric($_GET['reject']) && ($isHrOrAdmin || $isInspectorOrAdmin)) {
    $attendanceId = (int)$_GET['reject'];

    $fetch = $db->prepare("SELECT attendance_id, status FROM payroll_attendance WHERE attendance_id = ? LIMIT 1");
    $fetch->execute([$attendanceId]);
    $attendance = $fetch->fetch(PDO::FETCH_ASSOC);

    if (!$attendance) {
        $_SESSION['error_message'] = 'Attendance record not found.';
    } else {
        $status = (string)($attendance['status'] ?? '');
        $canReject = false;
        if ($isInspectorOrAdmin && $status === 'pending_supervisor') {
            $canReject = true;
        }
        if ($isHrOrAdmin && in_array($status, ['verified', 'approved_hr'], true)) {
            $canReject = true;
        }

        if (!$canReject) {
            $_SESSION['error_message'] = 'You cannot reject this attendance in its current state.';
        } else {
            $isSupervisorStage = $status === 'pending_supervisor';
            $note = 'Rejected by ' . ($isSupervisorStage ? 'supervisor' : 'HR') . ' on ' . date('M d, Y h:i A');
            $upd = $db->prepare("
                UPDATE payroll_attendance
                SET status = 'rejected',
                    fraud_flag = 1,
                    fraud_notes = CASE
                        WHEN fraud_notes IS NULL OR fraud_notes = '' THEN ?
                        ELSE CONCAT(fraud_notes, ' | ', ?)
                    END,
                    " . ($isSupervisorStage ? "supervisor_id = ?, supervisor_verified_at = NOW()," : "") . "
                    " . (!$isSupervisorStage ? "hr_approved_by = ?, hr_approved_at = NOW()," : "") . "
                    updated_at = NOW()
                WHERE attendance_id = ?
            ");

            $params = [$note, $note];
            if ($isSupervisorStage) {
                $params[] = $currentUserId ?: null;
            }
            if (!$isSupervisorStage) {
                $params[] = $currentUserId ?: null;
            }
            $params[] = $attendanceId;
            $upd->execute($params);
            $_SESSION['success_message'] = 'Attendance rejected and flagged for review.';
        }
    }
    header('Location: list.php');
    exit();
}

if (isset($_GET['reopen']) && is_numeric($_GET['reopen']) && $isHrOrAdmin) {
    $attendanceId = (int)$_GET['reopen'];
    $upd = $db->prepare("
        UPDATE payroll_attendance
        SET status = 'pending_supervisor',
            hr_approved_by = NULL,
            hr_approved_at = NULL,
            updated_at = NOW()
        WHERE attendance_id = ?
          AND status = 'rejected'
    ");
    $upd->execute([$attendanceId]);
    $_SESSION[$upd->rowCount() > 0 ? 'success_message' : 'error_message'] = $upd->rowCount() > 0
        ? 'Attendance reopened and moved back to supervisor verification.'
        : 'Only rejected attendance can be reopened.';
    header('Location: list.php');
    exit();
}

$dateFrom = trim((string)($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string)($_GET['date_to'] ?? date('Y-m-d')));
$status = strtolower(trim((string)($_GET['status'] ?? 'all')));
$projectId = (int)($_GET['project_id'] ?? 0);
$workerSearch = trim((string)($_GET['worker'] ?? ''));

$allowedStatuses = ['all', 'open', 'pending_supervisor', 'verified', 'approved_hr', 'rejected', 'payrolled'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'all';
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = date('Y-m-d');
}

$where = ['a.work_date BETWEEN ? AND ?'];
$params = [$dateFrom, $dateTo];

if ($status !== 'all') {
    $where[] = 'a.status = ?';
    $params[] = $status;
}

if ($projectId > 0) {
    $where[] = 'a.project_id = ?';
    $params[] = $projectId;
}

if ($workerSearch !== '') {
    $where[] = '(w.full_name LIKE ? OR w.employee_code LIKE ?)';
    $params[] = '%' . $workerSearch . '%';
    $params[] = '%' . $workerSearch . '%';
}

$query = "
    SELECT
        a.attendance_id,
        a.work_date,
        a.time_in,
        a.time_out,
        a.worked_hours,
        a.overtime_hours,
        a.status,
        a.fraud_flag,
        a.fraud_notes,
        w.worker_id,
        w.employee_code,
        w.full_name,
        w.hourly_rate,
        w.overtime_multiplier,
        p.id AS project_id,
        p.name AS project_name,
        COALESCE(sup.full_name, sup.username) AS supervisor_name,
        COALESCE(hr.full_name, hr.username) AS hr_name
    FROM payroll_attendance a
    INNER JOIN payroll_workers w ON w.worker_id = a.worker_id
    LEFT JOIN projects p ON p.id = a.project_id
    LEFT JOIN users sup ON sup.id = a.supervisor_id
    LEFT JOIN users hr ON hr.id = a.hr_approved_by
    WHERE " . implode(' AND ', $where) . "
    ORDER BY a.work_date DESC, a.attendance_id DESC
";
$stmt = $db->prepare($query);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$projectStmt = $db->query("SELECT id, name FROM projects WHERE COALESCE(is_archived, 0) = 0 ORDER BY name ASC");
$projects = $projectStmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Payroll Attendance Control';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Payroll Attendance Control</h1>
    <div class="d-flex gap-2">
        <a href="scan.php" class="btn btn-outline-primary"><i class="fas fa-qrcode"></i> Open Scan Page</a>
        <?php if ($isHrOrAdmin): ?>
            <a href="<?php echo moduleUrl('payroll_runs', 'list'); ?>" class="btn btn-primary"><i class="fas fa-calculator"></i> Payroll Runs</a>
        <?php endif; ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2">
            <div class="col-md-2">
                <label class="form-label mb-1">Date From</label>
                <input type="date" name="date_from" class="form-control" value="<?php echo htmlspecialchars($dateFrom); ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label mb-1">Date To</label>
                <input type="date" name="date_to" class="form-control" value="<?php echo htmlspecialchars($dateTo); ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label mb-1">Status</label>
                <select name="status" class="form-select">
                    <?php foreach ($allowedStatuses as $st): ?>
                        <option value="<?php echo htmlspecialchars($st); ?>" <?php echo $status === $st ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $st))); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label mb-1">Project</label>
                <select name="project_id" class="form-select">
                    <option value="0">All Projects</option>
                    <?php foreach ($projects as $project): ?>
                        <option value="<?php echo (int)$project['id']; ?>" <?php echo $projectId === (int)$project['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars((string)$project['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label mb-1">Worker</label>
                <input type="text" name="worker" class="form-control" placeholder="Name or code" value="<?php echo htmlspecialchars($workerSearch); ?>">
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-secondary"><i class="fas fa-filter"></i> Apply</button>
                <a href="list.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="alert alert-light border mb-3">
            <strong>Control flow:</strong> Worker scan -> <code>pending_supervisor</code> -> Inspector verifies -> <code>verified</code> -> HR approves -> <code>approved_hr</code> -> Payroll run posts -> <code>payrolled</code>.
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Worker</th>
                        <th>Project</th>
                        <th>Time In</th>
                        <th>Time Out</th>
                        <th class="text-end">Hours</th>
                        <th class="text-end">OT</th>
                        <th>Status</th>
                        <th>Verification</th>
                        <th>Flags</th>
                        <th class="text-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="11" class="text-center text-muted">No attendance records found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                                $attendanceId = (int)$row['attendance_id'];
                                $rowStatus = (string)($row['status'] ?? 'open');
                            ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime((string)$row['work_date'])); ?></td>
                                <td>
                                    <div><strong><?php echo htmlspecialchars((string)$row['employee_code']); ?></strong></div>
                                    <div><?php echo htmlspecialchars((string)$row['full_name']); ?></div>
                                </td>
                                <td><?php echo htmlspecialchars((string)($row['project_name'] ?? ('Project #' . (int)$row['project_id']))); ?></td>
                                <td><?php echo !empty($row['time_in']) ? date('h:i A', strtotime((string)$row['time_in'])) : '-'; ?></td>
                                <td><?php echo !empty($row['time_out']) ? date('h:i A', strtotime((string)$row['time_out'])) : '-'; ?></td>
                                <td class="text-end"><?php echo number_format((float)$row['worked_hours'], 2); ?></td>
                                <td class="text-end"><?php echo number_format((float)$row['overtime_hours'], 2); ?></td>
                                <td><span class="badge status-<?php echo htmlspecialchars(strtolower($rowStatus)); ?>"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $rowStatus))); ?></span></td>
                                <td>
                                    <div class="small"><strong>Supervisor:</strong> <?php echo htmlspecialchars((string)($row['supervisor_name'] ?? '-')); ?></div>
                                    <div class="small"><strong>HR:</strong> <?php echo htmlspecialchars((string)($row['hr_name'] ?? '-')); ?></div>
                                </td>
                                <td>
                                    <?php if ((int)($row['fraud_flag'] ?? 0) === 1): ?>
                                        <span class="badge bg-danger">Flagged</span>
                                        <?php if (!empty($row['fraud_notes'])): ?>
                                            <div class="small text-danger"><?php echo htmlspecialchars((string)$row['fraud_notes']); ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge bg-success">Clear</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap">
                                    <div class="d-inline-flex align-items-center gap-1 flex-nowrap">
                                        <?php if ($rowStatus === 'pending_supervisor' && $isInspectorOrAdmin): ?>
                                            <a href="?verify=<?php echo $attendanceId; ?>" class="btn btn-sm btn-success" title="Verify"><i class="fas fa-check"></i></a>
                                            <a href="?reject=<?php echo $attendanceId; ?>" class="btn btn-sm btn-danger" title="Reject"><i class="fas fa-times"></i></a>
                                        <?php elseif ($rowStatus === 'verified' && $isHrOrAdmin): ?>
                                            <a href="?approve=<?php echo $attendanceId; ?>" class="btn btn-sm btn-primary" title="Approve for Payroll"><i class="fas fa-thumbs-up"></i></a>
                                            <a href="?reject=<?php echo $attendanceId; ?>" class="btn btn-sm btn-danger" title="Reject"><i class="fas fa-times"></i></a>
                                        <?php elseif ($rowStatus === 'rejected' && $isHrOrAdmin): ?>
                                            <a href="?reopen=<?php echo $attendanceId; ?>" class="btn btn-sm btn-warning" title="Reopen"><i class="fas fa-undo"></i></a>
                                        <?php else: ?>
                                            <span class="text-muted small">No action</span>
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
