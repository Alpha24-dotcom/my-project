<?php
require_once '../../config/config.php';
require_once '../../modules/payroll/_schema.php';

$db = (new Database())->getConnection();
ensurePayrollSchema($db);
ensureArchiveSchema($db);
ensureTableArchivable($db, 'projects');

$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$message = '';
$messageType = '';
$selectedProjectId = (int)($_POST['project_id'] ?? 0);

$worker = null;
if ($token !== '') {
    $stmt = $db->prepare("
        SELECT
            worker_id,
            employee_code,
            full_name,
            is_active,
            assigned_supervisor_id
        FROM payroll_workers
        WHERE qr_token = ?
          AND is_active = 1
          AND COALESCE(is_archived, 0) = 0
        LIMIT 1
    ");
    $stmt->execute([$token]);
    $worker = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token !== '') {
    $scanAction = strtolower(trim((string)($_POST['scan_action'] ?? '')));
    $ipAddress = payrollGetClientIpAddress();
    $userAgent = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

    if (!$worker) {
        $message = 'Invalid or inactive QR token.';
        $messageType = 'danger';
    } elseif (!in_array($scanAction, ['time_in', 'time_out'], true)) {
        $message = 'Invalid scan action.';
        $messageType = 'danger';
    } elseif ($selectedProjectId <= 0) {
        $message = 'Project selection is required.';
        $messageType = 'danger';
    } else {
        $projectCheck = $db->prepare("
            SELECT id, name, status
            FROM projects
            WHERE id = ?
              AND COALESCE(is_archived, 0) = 0
            LIMIT 1
        ");
        $projectCheck->execute([$selectedProjectId]);
        $project = $projectCheck->fetch(PDO::FETCH_ASSOC);

        if (!$project) {
            $message = 'Selected project does not exist.';
            $messageType = 'danger';
        } else {
            $workerId = (int)$worker['worker_id'];

            if ($scanAction === 'time_in') {
                $openShiftStmt = $db->prepare("
                    SELECT attendance_id, project_id, time_in
                    FROM payroll_attendance
                    WHERE worker_id = ?
                      AND status = 'open'
                      AND time_out IS NULL
                    ORDER BY attendance_id DESC
                    LIMIT 1
                ");
                $openShiftStmt->execute([$workerId]);
                $openShift = $openShiftStmt->fetch(PDO::FETCH_ASSOC);

                if ($openShift) {
                    $message = 'You already have an open shift. Please time out first.';
                    $messageType = 'warning';
                } else {
                    $dailyShiftCheck = $db->prepare("
                        SELECT COUNT(*) AS cnt
                        FROM payroll_attendance
                        WHERE worker_id = ?
                          AND work_date = CURDATE()
                          AND time_out IS NOT NULL
                    ");
                    $dailyShiftCheck->execute([$workerId]);
                    $shiftCountToday = (int)($dailyShiftCheck->fetchColumn() ?? 0);

                    if ($shiftCountToday >= 2) {
                        $message = 'Daily scan limit reached. Contact supervisor for manual review.';
                        $messageType = 'danger';
                    } else {
                        $ins = $db->prepare("
                            INSERT INTO payroll_attendance (
                                worker_id,
                                project_id,
                                work_date,
                                time_in,
                                status,
                                time_in_ip,
                                time_in_user_agent,
                                created_at,
                                updated_at
                            ) VALUES (?, ?, CURDATE(), NOW(), 'open', ?, ?, NOW(), NOW())
                        ");
                        $ins->execute([$workerId, $selectedProjectId, $ipAddress !== '' ? $ipAddress : null, $userAgent !== '' ? $userAgent : null]);

                        $message = 'Time-in recorded successfully for project "' . (string)$project['name'] . '".';
                        $messageType = 'success';
                    }
                }
            } else {
                $openShiftStmt = $db->prepare("
                    SELECT attendance_id, time_in, work_date
                    FROM payroll_attendance
                    WHERE worker_id = ?
                      AND project_id = ?
                      AND status = 'open'
                      AND time_out IS NULL
                    ORDER BY attendance_id DESC
                    LIMIT 1
                ");
                $openShiftStmt->execute([$workerId, $selectedProjectId]);
                $openShift = $openShiftStmt->fetch(PDO::FETCH_ASSOC);

                if (!$openShift) {
                    $message = 'No open time-in found for this project.';
                    $messageType = 'warning';
                } else {
                    $timeIn = new DateTime((string)$openShift['time_in']);
                    $timeOut = new DateTime('now');
                    $hoursData = payrollComputeHours($timeIn, $timeOut, 8.0, 16.0);

                    // Extra fraud control: very short shift indicates suspicious scan.
                    if ($hoursData['total_hours'] < 0.08) {
                        $hoursData['fraud_flag'] = 1;
                        $hoursData['fraud_notes'] = trim(($hoursData['fraud_notes'] ?? '') . ' Shift shorter than 5 minutes.');
                    }

                    $upd = $db->prepare("
                        UPDATE payroll_attendance
                        SET time_out = NOW(),
                            worked_hours = ?,
                            overtime_hours = ?,
                            status = 'pending_supervisor',
                            fraud_flag = ?,
                            fraud_notes = CASE
                                WHEN ? = '' THEN fraud_notes
                                WHEN fraud_notes IS NULL OR fraud_notes = '' THEN ?
                                ELSE CONCAT(fraud_notes, ' | ', ?)
                            END,
                            time_out_ip = ?,
                            time_out_user_agent = ?,
                            updated_at = NOW()
                        WHERE attendance_id = ?
                    ");
                    $note = trim((string)($hoursData['fraud_notes'] ?? ''));
                    $upd->execute([
                        (float)$hoursData['regular_hours'],
                        (float)$hoursData['overtime_hours'],
                        (int)$hoursData['fraud_flag'],
                        $note,
                        $note,
                        $note,
                        $ipAddress !== '' ? $ipAddress : null,
                        $userAgent !== '' ? $userAgent : null,
                        (int)$openShift['attendance_id'],
                    ]);

                    // Notify assigned supervisor or all inspectors.
                    $notifTitle = 'Attendance Needs Verification';
                    $notifMessage = 'Worker ' . (string)$worker['full_name'] . ' has a completed shift awaiting supervisor verification.';
                    $assignedSupervisorId = (int)($worker['assigned_supervisor_id'] ?? 0);
                    if ($assignedSupervisorId > 0) {
                        createNotification($db, 'staff', $assignedSupervisorId, $notifTitle, $notifMessage, 'attendance', 'payroll_attendance', (int)$openShift['attendance_id']);
                    } else {
                        notifyRoles($db, [4], $notifTitle, $notifMessage, 'attendance', 'payroll_attendance', (int)$openShift['attendance_id']);
                    }

                    $message = 'Time-out recorded. Regular: ' . number_format((float)$hoursData['regular_hours'], 2) . 'h, OT: ' . number_format((float)$hoursData['overtime_hours'], 2) . 'h.';
                    if ((int)$hoursData['fraud_flag'] === 1) {
                        $message .= ' Record was flagged for review.';
                    }
                    $messageType = 'success';
                }
            }
        }
    }
}

$projectsStmt = $db->query("
    SELECT id, name
    FROM projects
    WHERE COALESCE(is_archived, 0) = 0
      AND status IN ('active', 'on_hold')
    ORDER BY name ASC
");
$projects = $projectsStmt->fetchAll(PDO::FETCH_ASSOC);

$currentOpenShift = null;
if ($worker) {
    $openStmt = $db->prepare("
        SELECT a.attendance_id, a.time_in, p.name AS project_name
        FROM payroll_attendance a
        LEFT JOIN projects p ON p.id = a.project_id
        WHERE a.worker_id = ?
          AND a.status = 'open'
          AND a.time_out IS NULL
        ORDER BY a.attendance_id DESC
        LIMIT 1
    ");
    $openStmt->execute([(int)$worker['worker_id']]);
    $currentOpenShift = $openStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Worker Attendance Scan - WRPlumb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: #f4f7fb; }
        .scan-shell { max-width: 760px; margin: 36px auto; }
        .scan-card { border: 1px solid #dce6f3; border-radius: 14px; box-shadow: 0 10px 22px rgba(30, 41, 59, 0.08); }
    </style>
</head>
<body>
    <div class="container scan-shell">
        <div class="card scan-card">
            <div class="card-header bg-white">
                <h4 class="mb-0"><i class="fas fa-qrcode"></i> Worker Attendance Scan</h4>
            </div>
            <div class="card-body">
                <?php if ($message !== ''): ?>
                    <div class="alert alert-<?php echo htmlspecialchars($messageType !== '' ? $messageType : 'info'); ?>">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <?php if (!$worker): ?>
                    <div class="alert alert-warning">Scan token not recognized. Paste the QR URL/token and submit again.</div>
                    <form method="GET" class="row g-2">
                        <div class="col-md-10">
                            <input type="text" name="token" class="form-control" placeholder="Paste QR token here" value="<?php echo htmlspecialchars($token); ?>" required>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary w-100">Load</button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="small text-muted">Worker</div>
                            <div><strong><?php echo htmlspecialchars((string)$worker['full_name']); ?></strong></div>
                        </div>
                        <div class="col-md-6">
                            <div class="small text-muted">Employee Code</div>
                            <div><strong><?php echo htmlspecialchars((string)$worker['employee_code']); ?></strong></div>
                        </div>
                    </div>

                    <?php if ($currentOpenShift): ?>
                        <div class="alert alert-info">
                            Current open shift: <strong><?php echo htmlspecialchars((string)($currentOpenShift['project_name'] ?? 'Project')); ?></strong>,
                            started <?php echo date('M d, Y h:i A', strtotime((string)$currentOpenShift['time_in'])); ?>.
                        </div>
                    <?php endif; ?>

                    <form method="POST">
                        <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                        <div class="mb-3">
                            <label class="form-label">Project / Worksite</label>
                            <select name="project_id" class="form-select" required>
                                <option value="">Select project</option>
                                <?php foreach ($projects as $project): ?>
                                    <option value="<?php echo (int)$project['id']; ?>" <?php echo $selectedProjectId === (int)$project['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string)$project['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" name="scan_action" value="time_in" class="btn btn-success">
                                <i class="fas fa-sign-in-alt"></i> Time In
                            </button>
                            <button type="submit" name="scan_action" value="time_out" class="btn btn-danger">
                                <i class="fas fa-sign-out-alt"></i> Time Out
                            </button>
                        </div>
                    </form>

                    <hr>
                    <div class="small text-muted">
                        Internal controls: active worker validation, one open shift at a time, max shift cap, supervisor verification, HR approval workflow, and fraud flagging for suspicious scans.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>
