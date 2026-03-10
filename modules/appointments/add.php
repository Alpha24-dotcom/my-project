<?php
require_once '../../config/config.php';
requireLogin();
require_once '../../modules/projects/_schema.php';

$db = (new Database())->getConnection();
ensureProjectsAppointmentLink($db);

$errors = [];
$project_id = null;
$project = null;

$rawProjectId = $_GET['project_id'] ?? $_POST['project_id'] ?? null;
if ($rawProjectId !== null && $rawProjectId !== '' && is_numeric($rawProjectId)) {
    $project_id = (int)$rawProjectId;
}

$rawReturnUrl = trim((string)($_GET['return_url'] ?? $_POST['return_url'] ?? ''));
$returnUrl = 'list.php';
if ($rawReturnUrl !== '') {
    $lower = strtolower($rawReturnUrl);
    $hasScheme = strpos($rawReturnUrl, '://') !== false;
    $startsProtocolRelative = strpos($rawReturnUrl, '//') === 0;
    $isJs = strpos($lower, 'javascript:') === 0;
    if (!$hasScheme && !$startsProtocolRelative && !$isJs) {
        $returnUrl = $rawReturnUrl;
    }
}

if ($project_id !== null && $project_id > 0) {
    $projectStmt = $db->prepare("SELECT id, client_id, name FROM projects WHERE id = ? LIMIT 1");
    $projectStmt->execute([$project_id]);
    $project = $projectStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$project) {
        $errors[] = 'Linked job order was not found.';
        $project_id = null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $client_id = $_POST['client_id'] ?? null;
    $manager_id = $_POST['manager_id'] ?? null;
    $problem_description = trim($_POST['problem_description'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $contact_person = trim($_POST['contact_person'] ?? '');
    $status = $_POST['status'] ?? 'Pending';
    $appointment_date = $_POST['appointment_date'] ?? null;

    if (empty($client_id)) {
        $errors[] = 'Client is required.';
    }
    if ($problem_description === '') {
        $errors[] = 'Problem description is required.';
    }
    if ($location === '') {
        $errors[] = 'Location is required.';
    }
    if (empty($appointment_date)) {
        $errors[] = 'Appointment date is required.';
    }

    if (empty($errors)) {
        $stmt = $db->prepare("INSERT INTO appointments (client_id, manager_id, problem_description, location, contact_person, status, appointment_date, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([
            $client_id,
            $manager_id ?: null,
            $problem_description,
            $location,
            $contact_person ?: null,
            $status,
            $appointment_date,
        ]);

        $id = $db->lastInsertId();
        if ($project_id !== null && $project_id > 0) {
            $linkStmt = $db->prepare("UPDATE projects SET appointment_id = ? WHERE id = ?");
            $linkStmt->execute([(int)$id, (int)$project_id]);
        }
        logAudit('create', "Created appointment ID: $id", 'appointments', $id);
        $_SESSION['success_message'] = ($project_id !== null && $project_id > 0)
            ? 'Appointment created and linked to job order successfully.'
            : 'Appointment created successfully.';
        header('Location: ' . $returnUrl);
        exit();
    }
}

$clients = $db->query("SELECT id, name FROM clients ORDER BY name")->fetchAll();
$managers = $db->query("SELECT id, full_name, username FROM users WHERE status = 'active' ORDER BY full_name, username")->fetchAll();

if ($project && !isset($_POST['client_id'])) {
    $_POST['client_id'] = (int)$project['client_id'];
}

$page_title = 'Set Appointment';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Set Appointment</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>

                <?php if ($project): ?>
                    <div class="alert alert-info">
                        Appointment will be linked to <strong>Job Order #<?php echo (int)$project['id']; ?></strong>:
                        <?php echo htmlspecialchars((string)($project['name'] ?? 'N/A')); ?>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <input type="hidden" name="project_id" value="<?php echo $project_id !== null ? (int)$project_id : ''; ?>">
                    <input type="hidden" name="return_url" value="<?php echo htmlspecialchars($returnUrl); ?>">
                    <div class="mb-3">
                        <label class="form-label">Client <span class="text-danger">*</span></label>
                        <select name="client_id" class="form-select" required>
                            <option value="">Select Client</option>
                            <?php foreach ($clients as $client): ?>
                                <option value="<?php echo (int) $client['id']; ?>" <?php echo (($_POST['client_id'] ?? '') == $client['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($client['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Admin</label>
                        <select name="manager_id" class="form-select">
                            <option value="">Unassigned</option>
                            <?php foreach ($managers as $manager): ?>
                                <option value="<?php echo (int) $manager['id']; ?>" <?php echo (($_POST['manager_id'] ?? '') == $manager['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($manager['full_name'] ?: $manager['username']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Problem Description <span class="text-danger">*</span></label>
                        <textarea name="problem_description" class="form-control" rows="3" required><?php echo htmlspecialchars($_POST['problem_description'] ?? ''); ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Location <span class="text-danger">*</span></label>
                        <input type="text" name="location" class="form-control" value="<?php echo htmlspecialchars($_POST['location'] ?? ''); ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Contact Person</label>
                        <input type="text" name="contact_person" class="form-control" value="<?php echo htmlspecialchars($_POST['contact_person'] ?? ''); ?>">
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="Pending" <?php echo (($_POST['status'] ?? 'Pending') === 'Pending') ? 'selected' : ''; ?>>Pending</option>
                                <option value="Scheduled" <?php echo (($_POST['status'] ?? '') === 'Scheduled') ? 'selected' : ''; ?>>Scheduled</option>
                                <option value="Completed" <?php echo (($_POST['status'] ?? '') === 'Completed') ? 'selected' : ''; ?>>Completed</option>
                                <option value="Cancelled" <?php echo (($_POST['status'] ?? '') === 'Cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Appointment Date <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="appointment_date" class="form-control" value="<?php echo htmlspecialchars($_POST['appointment_date'] ?? ''); ?>" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Appointment</button>
                    <a href="<?php echo htmlspecialchars($returnUrl); ?>" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
