<?php
require_once '../../config/config.php';
requireLogin();
require_once '../../modules/service_requests/_schema.php';
require_once '../../modules/services/_schema.php';

$db = (new Database())->getConnection();
ensureServiceRequestsSchema($db);
ensureServicesSchema($db);

$allowedServiceCategories = ['plumbing', 'construction'];
$servicesStmt = $db->query("SELECT name, category FROM services WHERE is_active = 1 ORDER BY category ASC, name ASC");
$servicesRows = $servicesStmt ? $servicesStmt->fetchAll(PDO::FETCH_ASSOC) : [];
$servicesByCategory = [
    'plumbing' => [],
    'construction' => [],
];
foreach ($servicesRows as $srv) {
    $category = strtolower(trim((string)($srv['category'] ?? '')));
    $name = trim((string)($srv['name'] ?? ''));
    if ($name === '' || !isset($servicesByCategory[$category])) {
        continue;
    }
    if (!in_array($name, $servicesByCategory[$category], true)) {
        $servicesByCategory[$category][] = $name;
    }
}
$hasActiveServiceCatalog = !empty($servicesByCategory['plumbing']) || !empty($servicesByCategory['construction']);

$errors = [];

// Handle POST - MUST be before header include
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $client_id = $_POST['client_id'] ?? null;
    $service_category = strtolower(trim((string)($_POST['service_category'] ?? '')));
    $service_type = trim($_POST['service_type'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $status = $_POST['status'] ?? 'pending';
    $priority = $_POST['priority'] ?? 'medium';
    
    if (empty($client_id) || empty($service_type)) {
        $errors[] = 'Client and service type are required';
    }
    if (!in_array($service_category, $allowedServiceCategories, true)) {
        $errors[] = 'Please select a valid service category.';
    }
    if (
        $service_category !== ''
        && isset($servicesByCategory[$service_category])
        && !in_array($service_type, $servicesByCategory[$service_category], true)
    ) {
        $errors[] = 'Please select a valid service type from the selected category.';
    }
    
    if (empty($errors)) {
        $stmt = $db->prepare("INSERT INTO service_requests (client_id, service_type, description, address, status, priority, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
        if ($stmt->execute([$client_id, $service_type, $description, $address, $status, $priority])) {
            $id = $db->lastInsertId();
            logAudit('create', "Created service request: $service_type", 'service_requests', $id);
            $_SESSION['success_message'] = 'Service request added successfully';
            header('Location: list.php');
            exit();
        }
    }
}

$stmt = $db->query("SELECT id, name FROM clients ORDER BY name");
$clients = $stmt->fetchAll();

$page_title = 'Add Service Request';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Add Service Request</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                <?php if (!$hasActiveServiceCatalog): ?>
                    <div class="alert alert-warning">
                        No active services found. Please add or activate services first in the Services module.
                    </div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Client <span class="text-danger">*</span></label>
                        <select name="client_id" class="form-select" required>
                            <option value="">Select Client</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo (string)($c['id']) === (string)($_POST['client_id'] ?? '') ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Service Category <span class="text-danger">*</span></label>
                            <select name="service_category" id="service_category" class="form-select" required>
                                <option value="">Select Category</option>
                                <option value="plumbing" <?php echo (($_POST['service_category'] ?? '') === 'plumbing') ? 'selected' : ''; ?>>Plumbing</option>
                                <option value="construction" <?php echo (($_POST['service_category'] ?? '') === 'construction') ? 'selected' : ''; ?>>Construction</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Service Type <span class="text-danger">*</span></label>
                            <select name="service_type" id="service_type" class="form-select" required>
                                <option value="">Select Service Type</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="4"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Service Address</label>
                        <input type="text" name="address" class="form-control" value="<?php echo htmlspecialchars($_POST['address'] ?? ''); ?>" placeholder="Enter service location/address">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="pending" <?php echo (($_POST['status'] ?? 'pending') === 'pending') ? 'selected' : ''; ?>>Pending</option>
                                <option value="in_progress" <?php echo (($_POST['status'] ?? '') === 'in_progress') ? 'selected' : ''; ?>>In Progress</option>
                                <option value="completed" <?php echo (($_POST['status'] ?? '') === 'completed') ? 'selected' : ''; ?>>Completed</option>
                                <option value="cancelled" <?php echo (($_POST['status'] ?? '') === 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Priority</label>
                            <select name="priority" class="form-select">
                                <option value="low" <?php echo (($_POST['priority'] ?? '') === 'low') ? 'selected' : ''; ?>>Low</option>
                                <option value="medium" <?php echo (($_POST['priority'] ?? 'medium') === 'medium') ? 'selected' : ''; ?>>Medium</option>
                                <option value="high" <?php echo (($_POST['priority'] ?? '') === 'high') ? 'selected' : ''; ?>>High</option>
                                <option value="urgent" <?php echo (($_POST['priority'] ?? '') === 'urgent') ? 'selected' : ''; ?>>Urgent</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const servicesByCategory = <?php echo json_encode($servicesByCategory, JSON_UNESCAPED_UNICODE); ?>;
    const categorySelect = document.getElementById('service_category');
    const serviceTypeSelect = document.getElementById('service_type');
    const selectedServiceType = <?php echo json_encode((string)($_POST['service_type'] ?? ''), JSON_UNESCAPED_UNICODE); ?>;

    if (!categorySelect || !serviceTypeSelect) {
        return;
    }

    function populateServiceTypes(category, selectedValue) {
        const list = Array.isArray(servicesByCategory[category]) ? servicesByCategory[category] : [];
        serviceTypeSelect.innerHTML = '';

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = list.length > 0 ? 'Select Service Type' : 'No active services for this category';
        placeholder.selected = !selectedValue;
        placeholder.disabled = true;
        serviceTypeSelect.appendChild(placeholder);

        list.forEach(function (name) {
            const opt = document.createElement('option');
            opt.value = name;
            opt.textContent = String(name || '')
                .replace(/[_-]+/g, ' ')
                .replace(/\s+/g, ' ')
                .toLowerCase()
                .replace(/\b[a-z]/g, function (ch) { return ch.toUpperCase(); });
            if (selectedValue && selectedValue === name) {
                opt.selected = true;
            }
            serviceTypeSelect.appendChild(opt);
        });

        serviceTypeSelect.disabled = list.length === 0;
    }

    populateServiceTypes(categorySelect.value, selectedServiceType);
    categorySelect.addEventListener('change', function () {
        populateServiceTypes(categorySelect.value, '');
    });
})();
</script>

<?php include '../../includes/footer.php'; ?>
