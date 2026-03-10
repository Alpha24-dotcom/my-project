<?php
require_once '../../config/config.php';
requireRoles([1, 3]);
require_once '../../modules/labor_materials/_schema.php';

$db = (new Database())->getConnection();
ensureLaborMaterialsSchema($db);
$col = getLaborMaterialsColumnMap($db);

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$itemQuery = "
    SELECT
        lm.`{$col['pk']}` AS material_id,
        lm.project_id,
        " . ($col['has_section_name'] ? "lm.section_name" : "NULL AS section_name") . ",
        lm.`{$col['name']}` AS item_name,
        lm.quantity,
        " . ($col['has_unit_label'] ? "lm.unit_label" : "'pcs' AS unit_label") . ",
        lm.`{$col['unit']}` AS unit_price,
        lm.`{$col['total']}` AS total_price,
        " . ($col['has_item_type'] ? "lm.item_type" : "'Materials' AS item_type") . ",
        " . ($col['has_responsibility'] ? "lm.responsibility" : "'Company' AS responsibility") . ",
        " . ($col['has_status'] ? "lm.status" : "'Ordered' AS status") . ",
        " . ($col['has_sort_order'] ? "lm.sort_order" : "0 AS sort_order") . ",
        " . ($col['has_owner_supplied'] ? "lm.is_owner_supplied" : "0 AS is_owner_supplied") . "
    FROM labor_materials lm
    WHERE lm.`{$col['pk']}` = ?
    LIMIT 1
";
$stmt = $db->prepare($itemQuery);
$stmt->execute([$id]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$item) {
    $_SESSION['error_message'] = 'Labor/material item not found.';
    header('Location: list.php');
    exit();
}

$errors = [];
$allowedTypes = ['Labor', 'Materials'];
$allowedResponsibilities = ['Company', 'Client'];
$allowedStatuses = ['Ordered', 'Received', 'Used'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $project_id = $_POST['project_id'] ?? null;
    $section_name = trim($_POST['section_name'] ?? '');
    $item_name = trim($_POST['item_name'] ?? '');
    $item_type = $_POST['item_type'] ?? 'Materials';
    $quantity = $_POST['quantity'] ?? '1';
    $unit_label = trim($_POST['unit_label'] ?? 'pcs');
    $unit_price = $_POST['unit_price'] ?? '0';
    $sort_order = $_POST['sort_order'] ?? '0';
    $responsibility = $_POST['responsibility'] ?? 'Company';
    $status = $_POST['status'] ?? 'Ordered';
    $is_owner_supplied = isset($_POST['is_owner_supplied']) ? 1 : 0;

    if (empty($project_id) || !is_numeric($project_id)) {
        $errors[] = 'Job order is required.';
    } else {
        $pStmt = $db->prepare("SELECT id FROM projects WHERE id = ? LIMIT 1");
        $pStmt->execute([(int)$project_id]);
        if (!$pStmt->fetch()) {
            $errors[] = 'Selected project does not exist.';
        }
    }

    if ($item_name === '') {
        $errors[] = 'Item name is required.';
    }
    if (!in_array($item_type, $allowedTypes, true)) {
        $errors[] = 'Item type is invalid.';
    }
    if (!is_numeric($quantity) || (float)$quantity <= 0) {
        $errors[] = 'Quantity must be a positive number.';
    }
    if (!is_numeric($unit_price) || (float)$unit_price < 0) {
        $errors[] = 'Unit price must be a non-negative number.';
    }
    if ($unit_label === '') {
        $unit_label = 'pcs';
    }
    if (strlen($unit_label) > 20) {
        $errors[] = 'Unit label must be 20 characters or less.';
    }
    if (!is_numeric($sort_order) || (int)$sort_order < 0) {
        $errors[] = 'Sort order must be zero or positive.';
    }
    if (!in_array($responsibility, $allowedResponsibilities, true)) {
        $errors[] = 'Responsibility is invalid.';
    }
    if (!in_array($status, $allowedStatuses, true)) {
        $errors[] = 'Status is invalid.';
    }

    if (empty($errors)) {
        $total_price = round(((float)$quantity * (float)$unit_price), 2);
        if ($responsibility === 'Client') {
            $is_owner_supplied = 1;
        }

        $setParts = [
            "project_id = ?",
            "`{$col['name']}` = ?",
            "quantity = ?",
            "`{$col['unit']}` = ?",
            "`{$col['total']}` = ?",
        ];
        $values = [(int)$project_id, $item_name, (float)$quantity, (float)$unit_price, $total_price];

        if ($col['has_item_type']) {
            $setParts[] = "item_type = ?";
            $values[] = $item_type;
        }
        if ($col['has_responsibility']) {
            $setParts[] = "responsibility = ?";
            $values[] = $responsibility;
        }
        if ($col['has_status']) {
            $setParts[] = "status = ?";
            $values[] = $status;
        }
        if ($col['has_section_name']) {
            $setParts[] = "section_name = ?";
            $values[] = ($section_name !== '' ? $section_name : null);
        }
        if ($col['has_unit_label']) {
            $setParts[] = "unit_label = ?";
            $values[] = $unit_label;
        }
        if ($col['has_sort_order']) {
            $setParts[] = "sort_order = ?";
            $values[] = (int)$sort_order;
        }
        if ($col['has_owner_supplied']) {
            $setParts[] = "is_owner_supplied = ?";
            $values[] = $is_owner_supplied;
        }

        if ($col['has_created_at'] && lmHasColumn($db, 'updated_at')) {
            $setParts[] = "updated_at = NOW()";
        }

        $values[] = $id;
        $sql = "UPDATE labor_materials SET " . implode(', ', $setParts) . " WHERE `{$col['pk']}` = ?";
        $upd = $db->prepare($sql);
        $upd->execute($values);

        logAudit('update', "Updated labor/material item ID: $id", 'labor_materials', $id);
        $_SESSION['success_message'] = 'Labor/material item updated successfully.';
        header('Location: list.php');
        exit();
    }
} else {
    $_POST = $item;
}

$projects = $db->query("SELECT id, name FROM projects ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Edit Labor/Material';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Edit Labor/Material</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Job Order <span class="text-danger">*</span></label>
                        <select name="project_id" class="form-select" required>
                            <option value="">Select Job Order</option>
                            <?php foreach ($projects as $project): ?>
                                <option value="<?php echo (int)$project['id']; ?>" <?php echo (string)($project['id']) === (string)($_POST['project_id'] ?? '') ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($project['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Section</label>
                        <input type="text" name="section_name" class="form-control" value="<?php echo htmlspecialchars($_POST['section_name'] ?? ''); ?>" placeholder="e.g. A. Waste Line">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Item Name <span class="text-danger">*</span></label>
                        <input type="text" name="item_name" class="form-control" value="<?php echo htmlspecialchars($_POST['item_name'] ?? ''); ?>" required>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Item Type <span class="text-danger">*</span></label>
                            <select name="item_type" class="form-select">
                                <?php foreach ($allowedTypes as $opt): ?>
                                    <option value="<?php echo $opt; ?>" <?php echo (($_POST['item_type'] ?? 'Materials') === $opt) ? 'selected' : ''; ?>><?php echo $opt; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Responsibility</label>
                            <select name="responsibility" class="form-select">
                                <?php foreach ($allowedResponsibilities as $opt): ?>
                                    <option value="<?php echo $opt; ?>" <?php echo (($_POST['responsibility'] ?? 'Company') === $opt) ? 'selected' : ''; ?>><?php echo $opt; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <?php foreach ($allowedStatuses as $opt): ?>
                                    <option value="<?php echo $opt; ?>" <?php echo (($_POST['status'] ?? 'Ordered') === $opt) ? 'selected' : ''; ?>><?php echo $opt; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Quantity <span class="text-danger">*</span></label>
                            <input type="number" name="quantity" class="form-control" step="0.01" min="0.01" value="<?php echo htmlspecialchars($_POST['quantity'] ?? '1'); ?>" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Unit</label>
                            <input type="text" name="unit_label" class="form-control" maxlength="20" value="<?php echo htmlspecialchars($_POST['unit_label'] ?? 'pcs'); ?>" placeholder="pcs / L / lot">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Unit Price <span class="text-danger">*</span></label>
                            <input type="number" name="unit_price" class="form-control" step="0.01" min="0" value="<?php echo htmlspecialchars($_POST['unit_price'] ?? '0'); ?>" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label class="form-label">Sort Order</label>
                            <input type="number" name="sort_order" class="form-control" min="0" value="<?php echo htmlspecialchars($_POST['sort_order'] ?? '0'); ?>">
                        </div>
                    </div>

                    <div class="form-check mb-3">
                        <input type="checkbox" class="form-check-input" id="is_owner_supplied" name="is_owner_supplied" value="1" <?php echo !empty($_POST['is_owner_supplied']) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="is_owner_supplied">Owner-supplied item (for display only, not billed)</label>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Item</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
