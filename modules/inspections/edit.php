<?php
require_once '../../config/config.php';
requireRoles([1]);
require_once '../../modules/inspections/_schema.php';
require_once '../../modules/users/_schema.php';

$page_title = 'Edit Inspection';

$db = (new Database())->getConnection();
ensureInspectionsSchema($db);
ensureInspectionReportingSchema($db);
ensureUsersAvailabilitySchema($db);
$id = $_GET['id'] ?? 0;

$stmt = $db->prepare("
    SELECT i.*, COALESCE(rep.full_name, rep.username) AS reported_by_name
    FROM inspections i
    LEFT JOIN users rep ON rep.id = i.reported_by
    WHERE i.id = ?
    LIMIT 1
");
$stmt->execute([$id]);
$inspection = $stmt->fetch();

if (!$inspection) {
    $_SESSION['error_message'] = 'Inspection not found';
    header('Location: list.php');
    exit();
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $client_id = $_POST['client_id'] ?? null;
    $project_id = $_POST['project_id'] ?? null;
    $inspection_type = trim($_POST['inspection_type'] ?? '');
    $inspection_date = $_POST['inspection_date'] ?? null;
    $status = $_POST['status'] ?? 'pending';
    $inspector_id = isset($_POST['inspector_id']) && $_POST['inspector_id'] !== '' ? (int)$_POST['inspector_id'] : null;
    $notes = trim($_POST['notes'] ?? '');
    
    if (empty($client_id) || empty($inspection_type)) {
        $errors[] = 'Client and inspection type are required';
    }

    if ($inspector_id !== null) {
        $inspectorCheck = $db->prepare("SELECT id FROM users WHERE id = ? AND role_id = 4 AND status = 'active' AND availability = 'available' LIMIT 1");
        $inspectorCheck->execute([$inspector_id]);
        if (!$inspectorCheck->fetch()) {
            $errors[] = 'Selected inspector is invalid, inactive, or unavailable.';
        }
    }
    
    if (empty($errors)) {
        $stmt = $db->prepare("UPDATE inspections SET client_id = ?, project_id = ?, inspection_type = ?, inspection_date = ?, status = ?, inspector_id = ?, notes = ?, updated_at = NOW() WHERE id = ?");
        if ($stmt->execute([$client_id, $project_id ?: null, $inspection_type, $inspection_date ?: null, $status, $inspector_id, $notes, $id])) {
            logAudit('update', "Updated inspection: $inspection_type", 'inspections', $id);
            $_SESSION['success_message'] = 'Inspection updated successfully';
            header('Location: list.php');
            exit();
        }
    }
} else {
    $_POST = $inspection;
}

$stmt = $db->query("SELECT id, name FROM clients ORDER BY name");
$clients = $stmt->fetchAll();

$stmt = $db->query("SELECT id, name FROM projects ORDER BY name");
$projects = $stmt->fetchAll();

$stmt = $db->query("SELECT id, full_name, username FROM users WHERE role_id = 4 AND status = 'active' AND availability = 'available' ORDER BY full_name, username");
$inspectors = $stmt->fetchAll();

$reportAttachments = [];
try {
    $attStmt = $db->prepare("
        SELECT id, original_name, file_path, mime_type, file_size, created_at
        FROM file_attachments
        WHERE entity_type = 'inspection' AND entity_id = ?
        ORDER BY id DESC
    ");
    $attStmt->execute([$id]);
    $reportAttachments = $attStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $reportAttachments = [];
}

include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Edit Inspection</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Client <span class="text-danger">*</span></label>
                        <select name="client_id" class="form-select" required>
                            <option value="">Select Client</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo ($_POST['client_id'] == $c['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Job Order</label>
                        <select name="project_id" class="form-select">
                            <option value="">Select Job Order (Optional)</option>
                            <?php foreach ($projects as $p): ?>
                                <option value="<?php echo $p['id']; ?>" <?php echo ($_POST['project_id'] == $p['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($p['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Inspection Type <span class="text-danger">*</span></label>
                        <input type="text" name="inspection_type" class="form-control" required value="<?php echo htmlspecialchars($_POST['inspection_type'] ?? ''); ?>">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Inspection Date</label>
                            <input type="date" name="inspection_date" class="form-control" value="<?php echo $_POST['inspection_date'] ?? ''; ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="pending" <?php echo ($_POST['status'] == 'pending') ? 'selected' : ''; ?>>Pending</option>
                                <option value="scheduled" <?php echo ($_POST['status'] == 'scheduled') ? 'selected' : ''; ?>>Scheduled</option>
                                <option value="completed" <?php echo ($_POST['status'] == 'completed') ? 'selected' : ''; ?>>Completed</option>
                                <option value="failed" <?php echo ($_POST['status'] == 'failed') ? 'selected' : ''; ?>>Failed</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Inspection Personnel</label>
                        <select name="inspector_id" class="form-select">
                            <option value="">Select inspector (optional)</option>
                            <?php foreach ($inspectors as $ins): ?>
                                <?php
                                    $insId = (int)$ins['id'];
                                    $insName = trim((string)($ins['full_name'] ?? ''));
                                    if ($insName === '') {
                                        $insName = trim((string)($ins['username'] ?? 'Inspector'));
                                    }
                                ?>
                                <option value="<?php echo $insId; ?>" <?php echo ((string)($_POST['inspector_id'] ?? '') === (string)$insId) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($insName); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="4"><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card mb-3">
            <div class="card-header"><h6 class="mb-0">Submitted Inspection Report</h6></div>
            <div class="card-body">
                <?php if (!empty($inspection['report_submitted_at'])): ?>
                    <p class="mb-2">
                        <strong>Submitted:</strong><br>
                        <?php echo date('M d, Y h:i A', strtotime((string)$inspection['report_submitted_at'])); ?>
                    </p>
                    <p class="mb-2">
                        <strong>Submitted By:</strong><br>
                        <?php echo htmlspecialchars($inspection['reported_by_name'] ?? 'Assigned Inspector'); ?>
                    </p>
                    <hr>
                    <p class="mb-1"><strong>Real Problem Found</strong></p>
                    <div class="small mb-3"><?php echo nl2br(htmlspecialchars((string)($inspection['problem_details'] ?? 'Not provided.'))); ?></div>

                    <p class="mb-1"><strong>Tools / Materials Needed</strong></p>
                    <div class="small mb-3"><?php echo nl2br(htmlspecialchars((string)($inspection['tools_required'] ?? 'Not provided.'))); ?></div>

                    <p class="mb-1"><strong>Additional Findings</strong></p>
                    <div class="small mb-0"><?php echo nl2br(htmlspecialchars((string)($inspection['inspection_report'] ?? 'Not provided.'))); ?></div>
                <?php else: ?>
                    <p class="text-muted mb-0">No inspection report submitted yet.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h6 class="mb-0">Report Attachments</h6></div>
            <div class="card-body">
                <?php if (empty($reportAttachments)): ?>
                    <p class="text-muted mb-0">No media attachments found.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($reportAttachments as $att): ?>
                            <?php
                                $mime = strtolower((string)($att['mime_type'] ?? ''));
                                $isVideo = strpos($mime, 'video/') === 0;
                                $icon = $isVideo ? 'fa-video' : 'fa-image';
                                $path = trim((string)($att['file_path'] ?? ''));
                            ?>
                            <li class="list-group-item px-0">
                                <i class="fas <?php echo $icon; ?> me-1"></i>
                                <a href="<?php echo BASE_URL . ltrim($path, '/\\'); ?>" target="_blank" rel="noopener">
                                    <?php echo htmlspecialchars($att['original_name'] ?? ('Attachment #' . (int)$att['id'])); ?>
                                </a>
                                <div class="small text-muted">
                                    <?php echo !empty($att['created_at']) ? date('M d, Y h:i A', strtotime((string)$att['created_at'])) : ''; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>





