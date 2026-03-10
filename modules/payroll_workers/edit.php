<?php
require_once '../../config/config.php';
requireRoles([3]);
require_once '../../modules/payroll/_schema.php';

$db = (new Database())->getConnection();
ensurePayrollSchema($db);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$stmt = $db->prepare("SELECT * FROM payroll_workers WHERE worker_id = ? LIMIT 1");
$stmt->execute([$id]);
$worker = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$worker) {
    $_SESSION['error_message'] = 'Worker not found.';
    header('Location: list.php');
    exit();
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $jobTitle = trim((string)($_POST['job_title'] ?? ''));
    $contactNumber = trim((string)($_POST['contact_number'] ?? ''));
    $hourlyRate = (float)($_POST['hourly_rate'] ?? 0);
    $overtimeMultiplier = (float)($_POST['overtime_multiplier'] ?? 1.25);
    $assignedSupervisorId = (int)($_POST['assigned_supervisor_id'] ?? 0);
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $notes = trim((string)($_POST['notes'] ?? ''));
    $regenerateQr = isset($_POST['regenerate_qr']);

    if ($fullName === '') {
        $errors[] = 'Worker name is required.';
    }
    if ($hourlyRate < 0) {
        $errors[] = 'Hourly rate must be zero or greater.';
    }
    if ($overtimeMultiplier < 1 || $overtimeMultiplier > 5) {
        $errors[] = 'Overtime multiplier must be between 1.00 and 5.00.';
    }

    if ($assignedSupervisorId > 0) {
        $supStmt = $db->prepare("SELECT id FROM users WHERE id = ? AND role_id = 4 AND status = 'active' LIMIT 1");
        $supStmt->execute([$assignedSupervisorId]);
        if (!$supStmt->fetch()) {
            $errors[] = 'Selected supervisor is invalid.';
        }
    } else {
        $assignedSupervisorId = null;
    }

    if (empty($errors)) {
        try {
            $qrToken = (string)($worker['qr_token'] ?? '');
            $qrGeneratedSql = '';
            if ($regenerateQr) {
                $qrToken = payrollGenerateRandomToken(48);
                $qrGeneratedSql = ', qr_last_generated_at = NOW()';
            }

            $upd = $db->prepare("
                UPDATE payroll_workers
                SET
                    full_name = ?,
                    job_title = ?,
                    contact_number = ?,
                    hourly_rate = ?,
                    overtime_multiplier = ?,
                    assigned_supervisor_id = ?,
                    qr_token = ?,
                    is_active = ?,
                    notes = ?,
                    updated_at = NOW()
                    $qrGeneratedSql
                WHERE worker_id = ?
            ");
            $upd->execute([
                $fullName,
                $jobTitle !== '' ? $jobTitle : null,
                $contactNumber !== '' ? $contactNumber : null,
                $hourlyRate,
                $overtimeMultiplier,
                $assignedSupervisorId,
                $qrToken,
                $isActive,
                $notes !== '' ? $notes : null,
                $id,
            ]);

            logAudit('update', 'Updated payroll worker: ' . $fullName, 'payroll_workers', $id);
            $_SESSION['success_message'] = $regenerateQr
                ? 'Worker updated and QR token regenerated.'
                : 'Worker updated successfully.';
            header('Location: view.php?id=' . $id);
            exit();
        } catch (Throwable $e) {
            $errors[] = 'Failed to update worker. Please try again.';
        }
    }
} else {
    $_POST = $worker;
}

$inspectorsStmt = $db->query("
    SELECT id, COALESCE(full_name, username) AS display_name
    FROM users
    WHERE role_id = 4 AND status = 'active'
    ORDER BY display_name ASC
");
$inspectors = $inspectorsStmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Edit Payroll Worker';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Edit Payroll Worker</h1>
    <a href="list.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left"></i> Back</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $error): ?><li><?php echo htmlspecialchars($error); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-2 text-muted small">
                        Employee Code: <strong><?php echo htmlspecialchars((string)$worker['employee_code']); ?></strong>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Worker Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="full_name" class="form-control" value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Job Title</label>
                            <input type="text" name="job_title" class="form-control" value="<?php echo htmlspecialchars($_POST['job_title'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Contact Number</label>
                            <input type="text" name="contact_number" class="form-control" value="<?php echo htmlspecialchars($_POST['contact_number'] ?? ''); ?>" maxlength="30">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Hourly Rate <span class="text-danger">*</span></label>
                            <input type="number" name="hourly_rate" class="form-control" min="0" step="0.01" value="<?php echo htmlspecialchars((string)($_POST['hourly_rate'] ?? '0')); ?>" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">OT Multiplier</label>
                            <input type="number" name="overtime_multiplier" class="form-control" min="1" max="5" step="0.01" value="<?php echo htmlspecialchars((string)($_POST['overtime_multiplier'] ?? '1.25')); ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Assigned Supervisor (Inspector)</label>
                        <select name="assigned_supervisor_id" class="form-select">
                            <option value="">Any available inspector</option>
                            <?php foreach ($inspectors as $inspector): ?>
                                <option value="<?php echo (int)$inspector['id']; ?>" <?php echo ((int)($_POST['assigned_supervisor_id'] ?? 0) === (int)$inspector['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars((string)$inspector['display_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="3"><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
                    </div>

                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" <?php echo !empty($_POST['is_active']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="is_active">Active worker (allowed to scan attendance)</label>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="regenerate_qr" id="regenerate_qr" value="1">
                        <label class="form-check-label" for="regenerate_qr">Regenerate QR token (old QR will stop working)</label>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Worker</button>
                    <a href="view.php?id=<?php echo (int)$id; ?>" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
