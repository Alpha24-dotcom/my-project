<?php
require_once '../../config/config.php';
requireRoles([3]);
require_once '../../modules/quotations/_schema.php';

$db = (new Database())->getConnection();
if ($db instanceof PDO) {
    ensureQuotationItemsSchema($db);
    ensureQuotationItemsCategorySchema($db);
    ensureQuotationsCostBreakdown($db);
}
$errors = [];
$prefill_quotation_id = isset($_GET['quotation_id']) && $_GET['quotation_id'] !== '' && is_numeric($_GET['quotation_id'])
    ? (int)$_GET['quotation_id']
    : null;
$selected_quotation_id = $prefill_quotation_id;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $quotation_id_input = $_POST['quotation_id'] ?? null;
    $quotation_id = ($quotation_id_input !== null && $quotation_id_input !== '' && is_numeric($quotation_id_input))
        ? (int)$quotation_id_input
        : null;
    $selected_quotation_id = $quotation_id;
    $description = trim($_POST['description'] ?? '');
    $quantity = $_POST['quantity'] ?? '1';
    $unit_price = $_POST['unit_price'] ?? '0';

    if ($quotation_id === null) {
        $errors[] = 'Quotation is required.';
    } else {
        $qStmt = $db->prepare("SELECT id FROM quotations WHERE id = ? LIMIT 1");
        $qStmt->execute([$quotation_id]);
        if (!$qStmt->fetch()) {
            $errors[] = 'Selected quotation does not exist.';
        }
    }
    if ($description === '') {
        $errors[] = 'Description is required.';
    }
    if (!is_numeric($quantity) || (float) $quantity <= 0) {
        $errors[] = 'Quantity must be a positive number.';
    }
    if (!is_numeric($unit_price) || (float) $unit_price < 0) {
        $errors[] = 'Unit price must be a non-negative number.';
    }

    if (empty($errors)) {
        $total_price = (float) $quantity * (float) $unit_price;
        $stmt = $db->prepare("INSERT INTO quotation_items (quotation_id, description, quantity, unit_price, total_price, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$quotation_id, $description, (float) $quantity, (float) $unit_price, $total_price]);

        $summary = recalculateQuotationTotalsFromItems($db, (int)$quotation_id);
        $id = $db->lastInsertId();
        logAudit('create', "Created quotation item ID: $id", 'quotation_items', $id);
        $_SESSION['success_message'] = 'Quotation item added successfully. Updated quotation total: PHP ' . number_format((float)($summary['grand_total'] ?? 0), 2) . '.';
        header('Location: list.php');
        exit();
    }
}

$quotations = $db->query("SELECT id, client_id, created_at FROM quotations ORDER BY created_at DESC")->fetchAll();
$clients = $db->query("SELECT id, name FROM clients")->fetchAll(PDO::FETCH_KEY_PAIR);

$page_title = 'Add Quotation Item';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-7">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Add Quotation Item</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Quotation <span class="text-danger">*</span></label>
                        <select name="quotation_id" class="form-select" required>
                            <option value="">Select Quotation</option>
                            <?php foreach ($quotations as $quote): ?>
                                <option value="<?php echo (int) $quote['id']; ?>" <?php echo ($selected_quotation_id !== null && (int)$selected_quotation_id === (int)$quote['id']) ? 'selected' : ''; ?>>
                                    #<?php echo (int) $quote['id']; ?> - <?php echo htmlspecialchars($clients[$quote['client_id']] ?? 'Client'); ?> (<?php echo $quote['created_at'] ? date('M d, Y', strtotime($quote['created_at'])) : 'No date'; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Tip: Use this form to add missing line items to an existing quotation.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description <span class="text-danger">*</span></label>
                        <input type="text" name="description" class="form-control" value="<?php echo htmlspecialchars($_POST['description'] ?? ''); ?>" required>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Quantity <span class="text-danger">*</span></label>
                            <input type="number" name="quantity" class="form-control" step="0.01" min="0.01" value="<?php echo htmlspecialchars($_POST['quantity'] ?? '1'); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Unit Price <span class="text-danger">*</span></label>
                            <input type="number" name="unit_price" class="form-control" step="0.01" min="0" value="<?php echo htmlspecialchars($_POST['unit_price'] ?? '0'); ?>" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Item</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
