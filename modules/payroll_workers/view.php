<?php
require_once '../../config/config.php';
requireRoles([3]);
require_once '../../modules/payroll/_schema.php';

$db = (new Database())->getConnection();
ensurePayrollSchema($db);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'regenerate_qr') {
    $regenId = (int)($_POST['worker_id'] ?? 0);
    if ($regenId > 0) {
        try {
            $newToken = payrollGenerateRandomToken(48);
            $upd = $db->prepare("UPDATE payroll_workers SET qr_token = ?, qr_last_generated_at = NOW(), updated_at = NOW() WHERE worker_id = ?");
            $upd->execute([$newToken, $regenId]);
            logAudit('update', 'Regenerated worker QR token for worker ID: ' . $regenId, 'payroll_workers', $regenId);
            $_SESSION['success_message'] = 'QR token regenerated successfully.';
        } catch (Throwable $e) {
            $_SESSION['error_message'] = 'Failed to regenerate QR token.';
        }
    }
    header('Location: view.php?id=' . $regenId);
    exit();
}

$stmt = $db->prepare("
    SELECT
        w.*,
        COALESCE(u.full_name, u.username) AS supervisor_name
    FROM payroll_workers w
    LEFT JOIN users u ON u.id = w.assigned_supervisor_id
    WHERE w.worker_id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$worker = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$worker) {
    $_SESSION['error_message'] = 'Worker not found.';
    header('Location: list.php');
    exit();
}

$statsStmt = $db->prepare("
    SELECT
        COUNT(*) AS total_shifts,
        COALESCE(SUM(worked_hours + overtime_hours), 0) AS total_hours,
        SUM(CASE WHEN status = 'pending_supervisor' THEN 1 ELSE 0 END) AS pending_supervisor,
        SUM(CASE WHEN status = 'verified' THEN 1 ELSE 0 END) AS pending_hr,
        MAX(COALESCE(time_out, time_in)) AS last_activity
    FROM payroll_attendance
    WHERE worker_id = ?
");
$statsStmt->execute([$id]);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

$scanUrl = payrollGetWorkerScanUrl((string)$worker['qr_token']);
$qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=260x260&data=' . rawurlencode($scanUrl);

$page_title = 'Worker QR & Attendance Profile';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Worker QR & Attendance Profile</h1>
    <div class="d-flex gap-2">
        <a href="edit.php?id=<?php echo (int)$id; ?>" class="btn btn-warning"><i class="fas fa-edit"></i> Edit Worker</a>
        <a href="list.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left"></i> Back</a>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0"><i class="fas fa-qrcode"></i> Worker QR</h5></div>
            <div class="card-body text-center">
                <img src="<?php echo htmlspecialchars($qrUrl); ?>" alt="Worker QR Code" class="img-fluid rounded border mb-3" style="max-width: 280px;">
                <div class="small text-muted mb-2">Scan endpoint</div>
                <div class="input-group input-group-sm mb-3">
                    <input type="text" readonly class="form-control" id="scan-url" value="<?php echo htmlspecialchars($scanUrl); ?>">
                    <button class="btn btn-outline-secondary" type="button" id="copy-scan-url"><i class="fas fa-copy"></i></button>
                </div>
                <form method="POST" onsubmit="return confirm('Regenerate QR token? Old code will stop working.');">
                    <input type="hidden" name="action" value="regenerate_qr">
                    <input type="hidden" name="worker_id" value="<?php echo (int)$id; ?>">
                    <button type="submit" class="btn btn-secondary btn-sm"><i class="fas fa-sync"></i> Regenerate QR Token</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card mb-3">
            <div class="card-header"><h5 class="mb-0"><i class="fas fa-id-badge"></i> Worker Details</h5></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="small text-muted">Employee Code</div>
                        <div><strong><?php echo htmlspecialchars((string)$worker['employee_code']); ?></strong></div>
                    </div>
                    <div class="col-md-6">
                        <div class="small text-muted">Status</div>
                        <div>
                            <?php if ((int)($worker['is_active'] ?? 0) === 1): ?>
                                <span class="badge bg-success">Active</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Inactive</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="small text-muted">Name</div>
                        <div><?php echo htmlspecialchars((string)$worker['full_name']); ?></div>
                    </div>
                    <div class="col-md-6">
                        <div class="small text-muted">Job Title</div>
                        <div><?php echo htmlspecialchars((string)($worker['job_title'] ?? 'Worker')); ?></div>
                    </div>
                    <div class="col-md-6">
                        <div class="small text-muted">Hourly Rate</div>
                        <div><?php echo number_format((float)($worker['hourly_rate'] ?? 0), 2); ?></div>
                    </div>
                    <div class="col-md-6">
                        <div class="small text-muted">OT Multiplier</div>
                        <div><?php echo number_format((float)($worker['overtime_multiplier'] ?? 1.25), 2); ?>x</div>
                    </div>
                    <div class="col-md-6">
                        <div class="small text-muted">Assigned Supervisor</div>
                        <div><?php echo htmlspecialchars((string)($worker['supervisor_name'] ?? 'Any Inspector')); ?></div>
                    </div>
                    <div class="col-md-6">
                        <div class="small text-muted">Contact Number</div>
                        <div><?php echo htmlspecialchars((string)($worker['contact_number'] ?? '-')); ?></div>
                    </div>
                    <div class="col-md-12">
                        <div class="small text-muted">Notes</div>
                        <div><?php echo nl2br(htmlspecialchars((string)($worker['notes'] ?? '-'))); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="mb-0"><i class="fas fa-clock"></i> Attendance Summary</h5></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <div class="small text-muted">Total Shifts</div>
                        <div><strong><?php echo (int)($stats['total_shifts'] ?? 0); ?></strong></div>
                    </div>
                    <div class="col-md-3">
                        <div class="small text-muted">Total Hours</div>
                        <div><strong><?php echo number_format((float)($stats['total_hours'] ?? 0), 2); ?></strong></div>
                    </div>
                    <div class="col-md-3">
                        <div class="small text-muted">Pending Supervisor</div>
                        <div><strong><?php echo (int)($stats['pending_supervisor'] ?? 0); ?></strong></div>
                    </div>
                    <div class="col-md-3">
                        <div class="small text-muted">Pending HR</div>
                        <div><strong><?php echo (int)($stats['pending_hr'] ?? 0); ?></strong></div>
                    </div>
                    <div class="col-md-12">
                        <div class="small text-muted">Last Activity</div>
                        <div><?php echo !empty($stats['last_activity']) ? date('M d, Y h:i A', strtotime((string)$stats['last_activity'])) : 'No attendance records yet'; ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const copyBtn = document.getElementById('copy-scan-url');
    const input = document.getElementById('scan-url');
    if (!copyBtn || !input) return;

    copyBtn.addEventListener('click', async function () {
        try {
            await navigator.clipboard.writeText(input.value);
            copyBtn.innerHTML = '<i class="fas fa-check"></i>';
            setTimeout(function () {
                copyBtn.innerHTML = '<i class="fas fa-copy"></i>';
            }, 1200);
        } catch (error) {
            input.select();
            document.execCommand('copy');
        }
    });
});
</script>

<?php include '../../includes/footer.php'; ?>
