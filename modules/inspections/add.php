<?php
require_once '../../config/config.php';
requireRoles([1]);
require_once '../../modules/inspections/_schema.php';
require_once '../../modules/users/_schema.php';

$db = (new Database())->getConnection();
ensureInspectionsSchema($db);
ensureInspectionReportingSchema($db);
ensureUsersAvailabilitySchema($db);

$errors = [];

// Handle POST - MUST be before header include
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
        $stmt = $db->prepare("INSERT INTO inspections (client_id, project_id, inspection_type, inspection_date, status, inspector_id, notes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        if ($stmt->execute([$client_id, $project_id ?: null, $inspection_type, $inspection_date ?: null, $status, $inspector_id, $notes])) {
            $id = $db->lastInsertId();
            logAudit('create', "Created inspection: $inspection_type", 'inspections', $id);
            $_SESSION['success_message'] = 'Inspection added successfully';
            header('Location: list.php');
            exit();
        }
    }
}

$stmt = $db->query("SELECT id, name FROM clients ORDER BY name");
$clients = $stmt->fetchAll();

$stmt = $db->query("SELECT id, name FROM projects ORDER BY name");
$projects = $stmt->fetchAll();

$stmt = $db->query("SELECT id, full_name, username FROM users WHERE role_id = 4 AND status = 'active' AND availability = 'available' ORDER BY full_name, username");
$inspectors = $stmt->fetchAll();

$page_title = 'Add Inspection';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Add Inspection</h5></div>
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
                                <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Job Order</label>
                        <select name="project_id" class="form-select">
                            <option value="">Select Job Order (Optional)</option>
                            <?php foreach ($projects as $p): ?>
                                <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Inspection Type <span class="text-danger">*</span></label>
                        <input type="text" name="inspection_type" class="form-control" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Inspection Date</label>
                            <input type="date" name="inspection_date" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="pending">Pending</option>
                                <option value="scheduled">Scheduled</option>
                                <option value="completed">Completed</option>
                                <option value="failed">Failed</option>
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
                                <option value="<?php echo $insId; ?>">
                                    <?php echo htmlspecialchars($insName); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="4"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

