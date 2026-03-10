<?php
require_once '../../config/config.php';
requireRoles([3]);
require_once '../../modules/invoices/_schema.php';

$db = (new Database())->getConnection();
$errors = [];

$invoiceId = (int)($_POST['invoice_id'] ?? $_GET['invoice_id'] ?? 0);
if ($invoiceId <= 0) {
    $_SESSION['error_message'] = 'Select an invoice first to add items.';
    header('Location: ../invoices/list.php');
    exit();
}

$invoiceStmt = $db->prepare("
    SELECT i.id, i.status, i.invoice_date, c.name AS client_name
    FROM invoices i
    LEFT JOIN clients c ON i.client_id = c.id
    WHERE i.id = ?
    LIMIT 1
");
$invoiceStmt->execute([$invoiceId]);
$invoice = $invoiceStmt->fetch();

if (!$invoice) {
    $_SESSION['error_message'] = 'Invoice not found.';
    header('Location: ../invoices/list.php');
    exit();
}

if (strtolower((string)($invoice['status'] ?? '')) === 'paid') {
    $_SESSION['error_message'] = 'Cannot add items to a paid invoice.';
    header('Location: list.php?invoice_id=' . (int)$invoiceId);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $service_id = $_POST['service_id'] ?? null;
    $description = trim((string)($_POST['description'] ?? ''));
    $quantity = $_POST['quantity'] ?? '1';
    $unit_price = $_POST['unit_price'] ?? '0';

    if ($description === '') {
        $errors[] = 'Description is required.';
    }
    if (!is_numeric($quantity) || (float)$quantity <= 0) {
        $errors[] = 'Quantity must be a positive number.';
    }
    if (!is_numeric($unit_price) || (float)$unit_price < 0) {
        $errors[] = 'Unit price must be a non-negative number.';
    }

    if (empty($errors)) {
        $lockCheck = $db->prepare("SELECT status FROM invoices WHERE id = ? LIMIT 1");
        $lockCheck->execute([$invoiceId]);
        $latestStatus = strtolower((string)($lockCheck->fetch()['status'] ?? ''));
        if ($latestStatus === 'paid') {
            $errors[] = 'Cannot add items to a paid invoice.';
        }
    }

    if (empty($errors)) {
        $total_price = round((float)$quantity * (float)$unit_price, 2);
        $stmt = $db->prepare("INSERT INTO invoice_items (invoice_id, service_id, description, quantity, unit_price, total_price, created_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())");
        $stmt->execute([
            $invoiceId,
            $service_id ?: null,
            $description,
            (float)$quantity,
            (float)$unit_price,
            $total_price,
        ]);

        recalculateInvoiceTotalFromItems($db, (int)$invoiceId);

        $id = (int)$db->lastInsertId();
        logAudit('create', "Created invoice item ID: $id", 'invoice_items', $id);
        $_SESSION['success_message'] = 'Invoice item added successfully.';
        header('Location: list.php?invoice_id=' . (int)$invoiceId);
        exit();
    }
}

$services = $db->query("SELECT service_id, name FROM services ORDER BY name")->fetchAll();

$page_title = 'Add Invoice Item';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-7">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Add Item to Invoice #<?php echo (int)$invoice['id']; ?></h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>

                <div class="alert alert-light border">
                    <strong>Client:</strong> <?php echo htmlspecialchars((string)($invoice['client_name'] ?? 'N/A')); ?>
                    <br>
                    <strong>Invoice Date:</strong> <?php echo !empty($invoice['invoice_date']) ? date('M d, Y', strtotime((string)$invoice['invoice_date'])) : 'N/A'; ?>
                </div>

                <form method="POST">
                    <input type="hidden" name="invoice_id" value="<?php echo (int)$invoice['id']; ?>">

                    <div class="mb-3">
                        <label class="form-label">Service</label>
                        <select name="service_id" class="form-select">
                            <option value="">Custom / Not in catalog</option>
                            <?php foreach ($services as $service): ?>
                                <option value="<?php echo (int)$service['service_id']; ?>" <?php echo (($_POST['service_id'] ?? '') == $service['service_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars((string)$service['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description <span class="text-danger">*</span></label>
                        <input type="text" name="description" class="form-control" value="<?php echo htmlspecialchars((string)($_POST['description'] ?? '')); ?>" required>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Quantity <span class="text-danger">*</span></label>
                            <input type="number" name="quantity" class="form-control" step="0.01" min="0.01" value="<?php echo htmlspecialchars((string)($_POST['quantity'] ?? '1')); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Unit Price <span class="text-danger">*</span></label>
                            <input type="number" name="unit_price" class="form-control" step="0.01" min="0" value="<?php echo htmlspecialchars((string)($_POST['unit_price'] ?? '0')); ?>" required>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Item</button>
                    <a href="list.php?invoice_id=<?php echo (int)$invoice['id']; ?>" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
