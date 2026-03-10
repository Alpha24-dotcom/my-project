<?php
require_once '../../config/config.php';
requireLogin();

$db = (new Database())->getConnection();
$id = $_GET['id'] ?? 0;

$stmt = $db->prepare("SELECT * FROM projects WHERE id = ?");
$stmt->execute([$id]);
$project = $stmt->fetch();

if (!$project) {
    $_SESSION['error_message'] = 'Job order not found';
    header('Location: list.php');
    exit();
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $client_id = $_POST['client_id'] ?? null;
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 'active';
    $start_date = $_POST['start_date'] ?? null;
    $end_date = $_POST['end_date'] ?? null;
    
    if (empty($client_id) || empty($name)) {
        $errors[] = 'Client and job order name are required';
    }

    $oldProjectStatus = strtolower((string)($project['status'] ?? ''));
    $newProjectStatus = strtolower((string)$status);
    if (
        empty($errors)
        && in_array($newProjectStatus, ['active', 'completed'], true)
        && $oldProjectStatus !== $newProjectStatus
    ) {
        $quoteStmt = $db->prepare("
            SELECT id
            FROM quotations
            WHERE project_id = ?
              AND status = 'approved'
            ORDER BY id DESC
            LIMIT 1
        ");
        $quoteStmt->execute([(int)$id]);
        if (!$quoteStmt->fetch()) {
            $errors[] = 'Approve a quotation first before starting or completing works for this job order.';
        }
    }
    
    if (empty($errors)) {
        $stmt = $db->prepare("UPDATE projects SET client_id = ?, name = ?, description = ?, status = ?, start_date = ?, end_date = ?, updated_at = NOW() WHERE id = ?");
        if ($stmt->execute([$client_id, $name, $description, $status, $start_date ?: null, $end_date ?: null, $id])) {
            $oldStatus = (string)($project['status'] ?? '');
            if ($oldStatus !== $status && $status === 'completed') {
                createNotification(
                    $db,
                    'client',
                    (int)$client_id,
                    'Job Order Completed',
                    'Job order "' . $name . '" has been marked completed and forwarded to your Job Orders module.',
                    'project',
                    'projects',
                    (int)$id
                );
            }
            logAudit('update', "Updated job order: $name", 'projects', $id);
            $_SESSION['success_message'] = 'Job order updated successfully';
            header('Location: list.php');
            exit();
        }
    }
} else {
    $_POST = $project;
}

$stmt = $db->query("SELECT id, name FROM clients ORDER BY name");
$clients = $stmt->fetchAll();

$page_title = 'Edit Job Order';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Edit Job Order</h5></div>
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
                        <label class="form-label">Job Order Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="4"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="active" <?php echo ($_POST['status'] == 'active') ? 'selected' : ''; ?>>Active</option>
                                <option value="on_hold" <?php echo ($_POST['status'] == 'on_hold') ? 'selected' : ''; ?>>On Hold</option>
                                <option value="completed" <?php echo ($_POST['status'] == 'completed') ? 'selected' : ''; ?>>Completed</option>
                                <option value="cancelled" <?php echo ($_POST['status'] == 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Start Date</label>
                            <input type="date" name="start_date" class="form-control" value="<?php echo $_POST['start_date'] ?? ''; ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">End Date</label>
                            <input type="date" name="end_date" class="form-control" value="<?php echo $_POST['end_date'] ?? ''; ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>




