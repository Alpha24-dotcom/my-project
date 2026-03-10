<?php
require_once '../../config/config.php';
requireRoles([3]);
require_once '../../modules/invoices/_schema.php';

$db = (new Database())->getConnection();
$id = $_GET['id'] ?? 0;

$stmt = $db->prepare("SELECT * FROM invoices WHERE id = ?");
$stmt->execute([$id]);
$invoice = $stmt->fetch();

if (!$invoice) {
    $_SESSION['error_message'] = 'Invoice not found';
    header('Location: list.php');
    exit();
}

$invoice['total_amount'] = recalculateInvoiceTotalFromItems($db, (int)$id);

$errors = [];

// Handle POST - MUST be before header include
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $client_id = $_POST['client_id'] ?? null;
    $invoice_date = $_POST['invoice_date'] ?? date('Y-m-d');
    $due_date = $_POST['due_date'] ?? null;
    $status = $_POST['status'] ?? 'unpaid';
    $description = trim($_POST['description'] ?? '');
    
    if (empty($client_id)) {
        $errors[] = 'Client is required';
    }
    
    if (empty($errors)) {
        $oldStatus = (string)($invoice['status'] ?? '');
        $oldTotal = (float)($invoice['total_amount'] ?? 0);
        $oldClientId = (int)($invoice['client_id'] ?? 0);
        $stmt = $db->prepare("UPDATE invoices SET client_id = ?, invoice_date = ?, due_date = ?, status = ?, description = ?, updated_at = NOW() WHERE id = ?");
        if ($stmt->execute([$client_id, $invoice_date, $due_date ?: null, $status, $description, $id])) {
            $newTotal = recalculateInvoiceTotalFromItems($db, (int)$id);
            logAudit('update', "Updated invoice #$id", 'invoices', $id);
            logInvoiceAuditHistory($db, (int)$id, 'updated', $oldStatus, $status, $oldTotal, (float)$newTotal, 'Invoice updated');
            $statusChanged = ($oldStatus !== $status);
            $notifyTitle = 'Invoice Updated';
            $notifyMessage = 'Invoice #' . (int)$id . ' was updated by HR and is available in your Invoices module.';
            if ($statusChanged) {
                $notifyTitle = ($status === 'paid') ? 'Invoice Paid' : 'Invoice Status Updated';
                $notifyMessage = 'Invoice #' . (int)$id . ' status changed to ' . strtoupper($status) . '. Please review it in your Invoices module.';
            }
            notifyClientDocumentDelivery(
                $db,
                (int)$client_id,
                $notifyTitle,
                $notifyMessage,
                'invoice',
                'invoices',
                (int)$id
            );
            if ($oldStatus !== $status) {
                notifyRoles($db, [1, 3], 'Invoice Status Updated', "Invoice #$id changed from $oldStatus to $status.", 'invoice', 'invoices', (int)$id);
            }

            if ($oldClientId > 0 && $oldClientId !== (int)$client_id) {
                createNotification(
                    $db,
                    'client',
                    $oldClientId,
                    'Invoice Reassigned',
                    'Invoice #' . (int)$id . ' is no longer assigned to your account.',
                    'invoice',
                    'invoices',
                    (int)$id
                );
            }
            $_SESSION['success_message'] = 'Invoice updated successfully';
            header('Location: list.php');
            exit();
        }
    }
} else {
    $_POST = $invoice;
}

if (!isset($_POST['total_amount'])) {
    $_POST['total_amount'] = (string)($invoice['total_amount'] ?? 0);
}

$stmt = $db->query("SELECT id, name FROM clients ORDER BY name");
$clients = $stmt->fetchAll();

$page_title = 'Edit Invoice';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Edit Invoice</h5></div>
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
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Invoice Date</label>
                            <input type="date" name="invoice_date" class="form-control" value="<?php echo $_POST['invoice_date'] ?? date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Due Date</label>
                            <input type="date" name="due_date" class="form-control" value="<?php echo $_POST['due_date'] ?? ''; ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="unpaid" <?php echo ($_POST['status'] == 'unpaid') ? 'selected' : ''; ?>>Unpaid</option>
                                <option value="paid" <?php echo ($_POST['status'] == 'paid') ? 'selected' : ''; ?>>Paid</option>
                                <option value="partial" <?php echo ($_POST['status'] == 'partial') ? 'selected' : ''; ?>>Partial</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount</label>
                        <input type="text" class="form-control" value="$<?php echo number_format((float)($_POST['total_amount'] ?? 0), 2); ?>" readonly>
                        <div class="form-text">Auto-calculated from Invoice Items.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="4"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Invoice</button>
                    <a href="../invoice_items/list.php?invoice_id=<?php echo (int)$id; ?>" class="btn btn-outline-secondary"><i class="fas fa-list"></i> Manage Items</a>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
