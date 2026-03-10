<?php
require_once '../../config/config.php';
requireRoles([1, 3]);
require_once '../../modules/payroll/_schema.php';

$db = (new Database())->getConnection();
ensurePayrollSchema($db);

$errors = [];
$currentUserId = (int)(getCurrentUserId() ?? 0);
$roleId = (int)(getCurrentUserRoleId() ?? 0);
$isHrUser = $roleId === 3;
$isAdminUser = $roleId === 1 || $roleId === 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'create_run' && $isHrUser) {
    $periodStart = trim((string)($_POST['period_start'] ?? ''));
    $periodEnd = trim((string)($_POST['period_end'] ?? ''));
    $notes = trim((string)($_POST['notes'] ?? ''));

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodStart) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodEnd)) {
        $errors[] = 'Period start and end must be valid dates.';
    } elseif ($periodStart > $periodEnd) {
        $errors[] = 'Period start cannot be later than period end.';
    }

    if (empty($errors)) {
        $attendanceStmt = $db->prepare("
            SELECT
                a.attendance_id,
                a.worker_id,
                a.project_id,
                a.worked_hours,
                a.overtime_hours,
                w.hourly_rate,
                w.overtime_multiplier
            FROM payroll_attendance a
            INNER JOIN payroll_workers w ON w.worker_id = a.worker_id
            WHERE a.status = 'approved_hr'
              AND a.payroll_run_id IS NULL
              AND a.work_date BETWEEN ? AND ?
              AND COALESCE(w.is_archived, 0) = 0
            ORDER BY a.work_date ASC, a.attendance_id ASC
        ");
        $attendanceStmt->execute([$periodStart, $periodEnd]);
        $attendanceRows = $attendanceStmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($attendanceRows)) {
            $errors[] = 'No HR-approved attendance records found in this period.';
        } else {
            $db->beginTransaction();
            try {
                $runIns = $db->prepare("
                    INSERT INTO payroll_runs (
                        period_start,
                        period_end,
                        status,
                        generated_by,
                        notes,
                        created_at,
                        updated_at
                    ) VALUES (?, ?, 'draft', ?, ?, NOW(), NOW())
                ");
                $runIns->execute([$periodStart, $periodEnd, $currentUserId ?: null, $notes !== '' ? $notes : null]);
                $runId = (int)$db->lastInsertId();

                $workerAgg = [];
                $projectAgg = [];
                $attendanceIds = [];
                $totalRegular = 0.0;
                $totalOt = 0.0;
                $totalGross = 0.0;

                foreach ($attendanceRows as $row) {
                    $attendanceId = (int)$row['attendance_id'];
                    $workerId = (int)$row['worker_id'];
                    $projectId = (int)$row['project_id'];
                    $regularHours = (float)$row['worked_hours'];
                    $otHours = (float)$row['overtime_hours'];
                    $hourlyRate = (float)$row['hourly_rate'];
                    $otRate = round($hourlyRate * (float)$row['overtime_multiplier'], 2);
                    $grossPay = round(($regularHours * $hourlyRate) + ($otHours * $otRate), 2);

                    $attendanceIds[] = $attendanceId;

                    if (!isset($workerAgg[$workerId])) {
                        $workerAgg[$workerId] = [
                            'attendance_count' => 0,
                            'regular_hours' => 0.0,
                            'overtime_hours' => 0.0,
                            'hourly_rate' => $hourlyRate,
                            'overtime_rate' => $otRate,
                            'gross_pay' => 0.0,
                        ];
                    }
                    $workerAgg[$workerId]['attendance_count']++;
                    $workerAgg[$workerId]['regular_hours'] += $regularHours;
                    $workerAgg[$workerId]['overtime_hours'] += $otHours;
                    $workerAgg[$workerId]['gross_pay'] += $grossPay;

                    if (!isset($projectAgg[$projectId])) {
                        $projectAgg[$projectId] = [
                            'regular_hours' => 0.0,
                            'overtime_hours' => 0.0,
                            'labor_cost' => 0.0,
                        ];
                    }
                    $projectAgg[$projectId]['regular_hours'] += $regularHours;
                    $projectAgg[$projectId]['overtime_hours'] += $otHours;
                    $projectAgg[$projectId]['labor_cost'] += $grossPay;

                    $totalRegular += $regularHours;
                    $totalOt += $otHours;
                    $totalGross += $grossPay;
                }

                $itemIns = $db->prepare("
                    INSERT INTO payroll_run_items (
                        run_id,
                        worker_id,
                        attendance_count,
                        regular_hours,
                        overtime_hours,
                        hourly_rate,
                        overtime_rate,
                        gross_pay,
                        created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                foreach ($workerAgg as $workerId => $agg) {
                    $itemIns->execute([
                        $runId,
                        $workerId,
                        (int)$agg['attendance_count'],
                        round((float)$agg['regular_hours'], 2),
                        round((float)$agg['overtime_hours'], 2),
                        round((float)$agg['hourly_rate'], 2),
                        round((float)$agg['overtime_rate'], 2),
                        round((float)$agg['gross_pay'], 2),
                    ]);
                }

                $allocIns = $db->prepare("
                    INSERT INTO payroll_run_project_allocations (
                        run_id,
                        project_id,
                        regular_hours,
                        overtime_hours,
                        labor_cost,
                        created_at
                    ) VALUES (?, ?, ?, ?, ?, NOW())
                ");
                foreach ($projectAgg as $projectId => $agg) {
                    $allocIns->execute([
                        $runId,
                        $projectId,
                        round((float)$agg['regular_hours'], 2),
                        round((float)$agg['overtime_hours'], 2),
                        round((float)$agg['labor_cost'], 2),
                    ]);
                }

                if (!empty($attendanceIds)) {
                    $placeholders = implode(',', array_fill(0, count($attendanceIds), '?'));
                    $upd = $db->prepare("UPDATE payroll_attendance SET payroll_run_id = ?, updated_at = NOW() WHERE attendance_id IN ($placeholders)");
                    $upd->execute(array_merge([$runId], $attendanceIds));
                }

                $runUpd = $db->prepare("
                    UPDATE payroll_runs
                    SET total_regular_hours = ?,
                        total_overtime_hours = ?,
                        total_gross_pay = ?,
                        updated_at = NOW()
                    WHERE run_id = ?
                ");
                $runUpd->execute([
                    round($totalRegular, 2),
                    round($totalOt, 2),
                    round($totalGross, 2),
                    $runId,
                ]);

                $db->commit();
                logAudit('create', 'Generated payroll run #' . $runId, 'payroll_runs', $runId);
                $_SESSION['success_message'] = 'Payroll run generated successfully.';
                header('Location: view.php?id=' . $runId);
                exit();
            } catch (Throwable $e) {
                $db->rollBack();
                $errors[] = 'Failed to generate payroll run.';
            }
        }
    }
}

if (isset($_GET['approve']) && is_numeric($_GET['approve']) && $isAdminUser) {
    $runId = (int)$_GET['approve'];
    $upd = $db->prepare("
        UPDATE payroll_runs
        SET status = 'approved',
            approved_by = ?,
            approved_at = NOW(),
            updated_at = NOW()
        WHERE run_id = ?
          AND status = 'draft'
    ");
    $upd->execute([$currentUserId ?: null, $runId]);
    $_SESSION[$upd->rowCount() > 0 ? 'success_message' : 'error_message'] = $upd->rowCount() > 0
        ? 'Payroll run approved.'
        : 'Only draft runs can be approved.';
    header('Location: list.php');
    exit();
}

if (isset($_GET['post']) && is_numeric($_GET['post']) && $isAdminUser) {
    $runId = (int)$_GET['post'];
    $db->beginTransaction();
    try {
        $runStmt = $db->prepare("SELECT status FROM payroll_runs WHERE run_id = ? LIMIT 1");
        $runStmt->execute([$runId]);
        $status = (string)($runStmt->fetchColumn() ?? '');
        if ($status !== 'approved') {
            throw new RuntimeException('Only approved runs can be posted.');
        }

        $updRun = $db->prepare("UPDATE payroll_runs SET status = 'posted', updated_at = NOW() WHERE run_id = ?");
        $updRun->execute([$runId]);

        $updAttendance = $db->prepare("
            UPDATE payroll_attendance
            SET status = 'payrolled',
                updated_at = NOW()
            WHERE payroll_run_id = ?
              AND status = 'approved_hr'
        ");
        $updAttendance->execute([$runId]);

        $db->commit();
        logAudit('update', 'Posted payroll run #' . $runId, 'payroll_runs', $runId);
        $_SESSION['success_message'] = 'Payroll run posted and attendance entries marked payrolled.';
    } catch (Throwable $e) {
        $db->rollBack();
        $_SESSION['error_message'] = 'Failed to post payroll run.';
    }
    header('Location: list.php');
    exit();
}

if (isset($_GET['cancel']) && is_numeric($_GET['cancel']) && $isAdminUser) {
    $runId = (int)$_GET['cancel'];
    $db->beginTransaction();
    try {
        $runStmt = $db->prepare("SELECT status FROM payroll_runs WHERE run_id = ? LIMIT 1");
        $runStmt->execute([$runId]);
        $status = (string)($runStmt->fetchColumn() ?? '');
        if (!in_array($status, ['draft', 'approved'], true)) {
            throw new RuntimeException('Only draft/approved runs can be cancelled.');
        }

        $updRun = $db->prepare("UPDATE payroll_runs SET status = 'cancelled', updated_at = NOW() WHERE run_id = ?");
        $updRun->execute([$runId]);

        $updAttendance = $db->prepare("
            UPDATE payroll_attendance
            SET payroll_run_id = NULL,
                updated_at = NOW()
            WHERE payroll_run_id = ?
              AND status = 'approved_hr'
        ");
        $updAttendance->execute([$runId]);

        $db->commit();
        logAudit('update', 'Cancelled payroll run #' . $runId, 'payroll_runs', $runId);
        $_SESSION['success_message'] = 'Payroll run cancelled and attendance released back to approved queue.';
    } catch (Throwable $e) {
        $db->rollBack();
        $_SESSION['error_message'] = 'Failed to cancel payroll run.';
    }
    header('Location: list.php');
    exit();
}

$runsStmt = $db->query("
    SELECT
        pr.*,
        COALESCE(items.worker_count, 0) AS worker_count,
        COALESCE(att.attendance_count, 0) AS attendance_count
    FROM payroll_runs pr
    LEFT JOIN (
        SELECT run_id, COUNT(*) AS worker_count
        FROM payroll_run_items
        GROUP BY run_id
    ) items ON items.run_id = pr.run_id
    LEFT JOIN (
        SELECT payroll_run_id AS run_id, COUNT(*) AS attendance_count
        FROM payroll_attendance
        WHERE payroll_run_id IS NOT NULL
        GROUP BY payroll_run_id
    ) att ON att.run_id = pr.run_id
    ORDER BY pr.created_at DESC, pr.run_id DESC
");
$runs = $runsStmt->fetchAll(PDO::FETCH_ASSOC);

function payrollRunBadgeClass(string $status): string {
    $value = strtolower(trim($status));
    if ($value === 'posted') return 'bg-success';
    if ($value === 'approved') return 'bg-primary';
    if ($value === 'cancelled') return 'bg-danger';
    return 'bg-secondary';
}

$page_title = 'Payroll Runs';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Payroll Runs</h1>
    <div class="d-flex gap-2">
        <?php if ($isHrUser): ?>
            <a href="<?php echo moduleUrl('payroll_workers', 'list'); ?>" class="btn btn-outline-primary"><i class="fas fa-users"></i> Worker Registry</a>
            <a href="<?php echo moduleUrl('payroll_attendance', 'list'); ?>" class="btn btn-outline-primary"><i class="fas fa-clock"></i> Attendance</a>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul class="mb-0"><?php foreach ($errors as $error): ?><li><?php echo htmlspecialchars($error); ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<?php if ($isHrUser): ?>
    <div class="card mb-3">
        <div class="card-body">
            <h5 class="mb-3"><i class="fas fa-calculator"></i> Generate New Payroll Run</h5>
            <form method="POST" class="row g-2">
                <input type="hidden" name="action" value="create_run">
                <div class="col-md-3">
                    <label class="form-label">Period Start</label>
                    <input type="date" name="period_start" class="form-control" required value="<?php echo htmlspecialchars($_POST['period_start'] ?? date('Y-m-01')); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Period End</label>
                    <input type="date" name="period_end" class="form-control" required value="<?php echo htmlspecialchars($_POST['period_end'] ?? date('Y-m-d')); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Notes (optional)</label>
                    <input type="text" name="notes" class="form-control" maxlength="255" value="<?php echo htmlspecialchars($_POST['notes'] ?? ''); ?>" placeholder="e.g. Semi-monthly payroll cutoff">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-plus"></i> Generate</button>
                </div>
            </form>
        </div>
    </div>
<?php else: ?>
    <div class="alert alert-info">Admin confirmation mode: review HR-submitted payroll runs below.</div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Run #</th>
                        <th>Period</th>
                        <th>Status</th>
                        <th class="text-end">Workers</th>
                        <th class="text-end">Entries</th>
                        <th class="text-end">Regular Hrs</th>
                        <th class="text-end">OT Hrs</th>
                        <th class="text-end">Gross</th>
                        <th>Created</th>
                        <th class="text-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($runs)): ?>
                        <tr><td colspan="10" class="text-center text-muted">No payroll runs yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($runs as $run): ?>
                            <?php $runId = (int)$run['run_id']; ?>
                            <tr>
                                <td><strong>#<?php echo $runId; ?></strong></td>
                                <td><?php echo date('M d, Y', strtotime((string)$run['period_start'])); ?> - <?php echo date('M d, Y', strtotime((string)$run['period_end'])); ?></td>
                                <td><span class="badge <?php echo payrollRunBadgeClass((string)$run['status']); ?>"><?php echo htmlspecialchars(ucfirst((string)$run['status'])); ?></span></td>
                                <td class="text-end"><?php echo (int)$run['worker_count']; ?></td>
                                <td class="text-end"><?php echo (int)$run['attendance_count']; ?></td>
                                <td class="text-end"><?php echo number_format((float)$run['total_regular_hours'], 2); ?></td>
                                <td class="text-end"><?php echo number_format((float)$run['total_overtime_hours'], 2); ?></td>
                                <td class="text-end"><?php echo number_format((float)$run['total_gross_pay'], 2); ?></td>
                                <td><?php echo date('M d, Y h:i A', strtotime((string)$run['created_at'])); ?></td>
                                <td class="text-nowrap">
                                    <div class="d-inline-flex align-items-center gap-1 flex-nowrap">
                                        <a href="view.php?id=<?php echo $runId; ?>" class="btn btn-sm btn-info" title="View"><i class="fas fa-eye"></i></a>
                                        <?php if ((string)$run['status'] === 'draft'): ?>
                                            <?php if ($isAdminUser): ?>
                                                <a href="?approve=<?php echo $runId; ?>" class="btn btn-sm btn-primary" title="Approve"><i class="fas fa-check"></i></a>
                                                <a href="?cancel=<?php echo $runId; ?>" class="btn btn-sm btn-danger" title="Cancel"><i class="fas fa-times"></i></a>
                                            <?php else: ?>
                                                <span class="text-muted small">Pending admin confirmation</span>
                                            <?php endif; ?>
                                        <?php elseif ((string)$run['status'] === 'approved'): ?>
                                            <?php if ($isAdminUser): ?>
                                                <a href="?post=<?php echo $runId; ?>" class="btn btn-sm btn-success" title="Post"><i class="fas fa-upload"></i></a>
                                                <a href="?cancel=<?php echo $runId; ?>" class="btn btn-sm btn-danger" title="Cancel"><i class="fas fa-times"></i></a>
                                            <?php else: ?>
                                                <span class="text-muted small">Pending admin posting</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted small">Locked</span>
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
