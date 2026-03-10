<?php
require_once '../../config/config.php';
requireRoles([1]);
require_once '../../modules/services/_schema.php';

$db = (new Database())->getConnection();
ensureServicesSchema($db);

$allowedCategories = ['plumbing', 'construction'];
$durationUnitMinutesMap = [
    'week' => 7 * 24 * 60,
    'month' => 30 * 24 * 60,
    'year' => 365 * 24 * 60,
];

$errors = [];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string)($_POST['name'] ?? ''));
    $name = (string)(preg_replace('/^\s*Service\s*Request\s*#\d+\s*-\s*/i', '', $name) ?? $name);
    $name = trim($name);
    $_POST['name'] = $name;
    $category = strtolower(trim((string)($_POST['category'] ?? '')));
    $base_price = $_POST['base_price'] ?? '';
    $durationValueRaw = trim((string)($_POST['default_duration_value'] ?? ''));
    $durationUnit = strtolower(trim((string)($_POST['default_duration_unit'] ?? 'week')));
    $default_duration = null;
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    // Validation - required fields
    if ($name === '') {
        $errors['name'] = 'Service name is required.';
    } elseif (mb_strlen($name) > 100) {
        $errors['name'] = 'Service name must not exceed 100 characters.';
    }

    if ($category === '') {
        $errors['category'] = 'Category is required.';
    } elseif (!in_array($category, $allowedCategories, true)) {
        $errors['category'] = 'Category must be either Plumbing or Construction.';
    }

    // Numeric validation for base price
    if ($base_price === '') {
        $errors['base_price'] = 'Base price is required.';
    } elseif (!is_numeric($base_price) || (float) $base_price < 0) {
        $errors['base_price'] = 'Base price must be a non-negative number.';
    }

    // Duration validation (stored as minutes internally)
    if ($durationValueRaw === '') {
        $errors['default_duration'] = 'Default duration is required.';
    } elseif (!ctype_digit($durationValueRaw) || (int)$durationValueRaw <= 0) {
        $errors['default_duration'] = 'Default duration value must be a positive whole number.';
    }

    if (!isset($durationUnitMinutesMap[$durationUnit])) {
        $errors['default_duration'] = 'Default duration unit must be week, month, or year.';
    }

    if (!isset($errors['default_duration'])) {
        $default_duration = (int)$durationValueRaw * (int)$durationUnitMinutesMap[$durationUnit];
    }

    // No duplicate entries (same service name, case-insensitive)
    if (empty($errors)) {
        $checkStmt = $db->prepare("SELECT COUNT(*) FROM services WHERE LOWER(name) = LOWER(?)");
        $checkStmt->execute([$name]);
        $exists = (int) $checkStmt->fetchColumn();

        if ($exists > 0) {
            $errors['name'] = 'A service with this name already exists.';
        }
    }

    // If validation passes, insert record
    if (empty($errors)) {
        $stmt = $db->prepare("
            INSERT INTO services (name, category, base_price, default_duration_minutes, is_active, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, NOW(), NOW())
        ");

        $stmt->execute([
            $name,
            $category,
            (float) $base_price,
            (int)($default_duration ?? 0),
            $is_active,
        ]);

        $newId = (int) $db->lastInsertId();
        logAudit('create', "Created service ID: $newId", 'services', $newId);
        $_SESSION['success_message'] = 'Service created successfully.';

        header('Location: list.php');
        exit();
    }
}

$page_title = 'Add Service';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Add Service</h1>
    <a href="list.php" class="btn btn-secondary">
        <i class="fas fa-arrow-left"></i> Back to Services
    </a>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" novalidate>
            <div class="mb-3">
                <label for="name" class="form-label">Service Name <span class="text-danger">*</span></label>
                <input
                    type="text"
                    class="form-control <?php echo isset($errors['name']) ? 'is-invalid' : ''; ?>"
                    id="name"
                    name="name"
                    maxlength="100"
                    value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>"
                    required
                >
                <?php if (isset($errors['name'])): ?>
                    <div class="invalid-feedback">
                        <?php echo htmlspecialchars($errors['name']); ?>
                    </div>
                <?php else: ?>
                    <div class="form-text">Maximum 100 characters. Must be unique.</div>
                <?php endif; ?>
            </div>

            <div class="mb-3">
                <label for="category" class="form-label">Category <span class="text-danger">*</span></label>
                <select
                    class="form-select <?php echo isset($errors['category']) ? 'is-invalid' : ''; ?>"
                    id="category"
                    name="category"
                    required
                >
                    <option value="">Select category</option>
                    <?php foreach ($allowedCategories as $optionCategory): ?>
                        <option
                            value="<?php echo htmlspecialchars($optionCategory); ?>"
                            <?php echo (strtolower((string)($_POST['category'] ?? '')) === $optionCategory) ? 'selected' : ''; ?>
                        >
                            <?php echo htmlspecialchars(ucfirst($optionCategory)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['category'])): ?>
                    <div class="invalid-feedback">
                        <?php echo htmlspecialchars($errors['category']); ?>
                    </div>
                <?php else: ?>
                    <div class="form-text">Choose where this service belongs.</div>
                <?php endif; ?>
            </div>

            <div class="mb-3">
                <label for="base_price" class="form-label">Base Price (PHP) <span class="text-danger">*</span></label>
                <input
                    type="number"
                    step="0.01"
                    min="0"
                    class="form-control <?php echo isset($errors['base_price']) ? 'is-invalid' : ''; ?>"
                    id="base_price"
                    name="base_price"
                    value="<?php echo htmlspecialchars($_POST['base_price'] ?? ''); ?>"
                    required
                >
                <?php if (isset($errors['base_price'])): ?>
                    <div class="invalid-feedback">
                        <?php echo htmlspecialchars($errors['base_price']); ?>
                    </div>
                <?php else: ?>
                    <div class="form-text">Starting reference price; actual pricing is set after inspection.</div>
                <?php endif; ?>
            </div>

            <div class="mb-3">
                <label class="form-label">Default Duration <span class="text-danger">*</span></label>
                <div class="row g-2">
                    <div class="col-md-6">
                        <input
                            type="number"
                            min="1"
                            step="1"
                            class="form-control <?php echo isset($errors['default_duration']) ? 'is-invalid' : ''; ?>"
                            id="default_duration_value"
                            name="default_duration_value"
                            value="<?php echo htmlspecialchars($_POST['default_duration_value'] ?? '1'); ?>"
                            required
                        >
                    </div>
                    <div class="col-md-6">
                        <select
                            class="form-select <?php echo isset($errors['default_duration']) ? 'is-invalid' : ''; ?>"
                            id="default_duration_unit"
                            name="default_duration_unit"
                            required
                        >
                            <option value="week" <?php echo (($_POST['default_duration_unit'] ?? 'week') === 'week') ? 'selected' : ''; ?>>Week(s)</option>
                            <option value="month" <?php echo (($_POST['default_duration_unit'] ?? '') === 'month') ? 'selected' : ''; ?>>Month(s)</option>
                            <option value="year" <?php echo (($_POST['default_duration_unit'] ?? '') === 'year') ? 'selected' : ''; ?>>Year(s)</option>
                        </select>
                    </div>
                </div>
                <?php if (isset($errors['default_duration'])): ?>
                    <div class="text-danger small mt-1">
                        <?php echo htmlspecialchars($errors['default_duration']); ?>
                    </div>
                <?php else: ?>
                    <div class="form-text">Estimated standard duration for this service (week/month/year).</div>
                <?php endif; ?>
            </div>

            <div class="form-check mb-3">
                <input
                    class="form-check-input"
                    type="checkbox"
                    value="1"
                    id="is_active"
                    name="is_active"
                    <?php echo (!isset($_POST['is_active']) || $_POST['is_active']) ? 'checked' : ''; ?>
                >
                <label class="form-check-label" for="is_active">
                    Active (available for use in appointments and invoices)
                </label>
            </div>

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save"></i> Save Service
            </button>
        </form>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>


