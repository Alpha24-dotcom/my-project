<?php
require_once '../../config/config.php';
requireRoles([3]);

$db = (new Database())->getConnection();
$id = $_GET['id'] ?? 0;

$stmt = $db->prepare("SELECT * FROM payments WHERE id = ?");
$stmt->execute([$id]);
$payment = $stmt->fetch();

if (!$payment) {
    $_SESSION['error_message'] = 'Payment not found';
    header('Location: list.php');
    exit();
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentStatus = strtolower((string)($payment['status'] ?? 'pending'));
    $client_id = $_POST['client_id'] ?? null;
    $invoice_id = $_POST['invoice_id'] ?? null;
    $amount = floatval($_POST['amount'] ?? 0);
    $payment_date = $_POST['payment_date'] ?? date('Y-m-d');
    $payment_method = trim($_POST['payment_method'] ?? '');
    $payment_type = trim($_POST['payment_type'] ?? '');
    $reference_number = trim($_POST['reference_number'] ?? '');
    $status = 'pending';
    $notes = trim($_POST['notes'] ?? '');
    
    if (empty($client_id) || $amount <= 0) {
        $errors[] = 'Client and amount are required';
    }
    if ($currentStatus !== 'pending') {
        $errors[] = 'Only pending payments can be edited by HR.';
    }
    
    if (empty($errors)) {
        $oldInvoiceId = (int)($payment['invoice_id'] ?? 0);
        $newInvoiceId = (int)($invoice_id ?: 0);
        $beforeOld = null;
        $beforeNew = null;
        if ($oldInvoiceId > 0) {
            $tmp = $db->prepare("SELECT status, total_amount FROM invoices WHERE id = ?");
            $tmp->execute([$oldInvoiceId]);
            $beforeOld = $tmp->fetch();
        }
        if ($newInvoiceId > 0 && $newInvoiceId !== $oldInvoiceId) {
            $tmp = $db->prepare("SELECT status, total_amount FROM invoices WHERE id = ?");
            $tmp->execute([$newInvoiceId]);
            $beforeNew = $tmp->fetch();
        } elseif ($newInvoiceId > 0) {
            $beforeNew = $beforeOld;
        }

        $db->beginTransaction();
        try {
            $stmt = $db->prepare("
                UPDATE payments
                SET client_id = ?, invoice_id = ?, amount = ?, payment_date = ?, payment_method = ?, payment_type = ?, reference_number = ?, status = ?, notes = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$client_id, $invoice_id ?: null, $amount, $payment_date, $payment_method, $payment_type ?: null, $reference_number ?: null, $status, $notes, $id]);

            // Recalculate invoice statuses for affected invoices
            if ($oldInvoiceId > 0) {
                recalculateInvoiceStatus($db, $oldInvoiceId);
                $aft = $db->prepare("SELECT status, total_amount FROM invoices WHERE id = ?");
                $aft->execute([$oldInvoiceId]);
                $afterOld = $aft->fetch();
                logInvoiceAuditHistory(
                    $db,
                    $oldInvoiceId,
                    'payment_updated',
                    (string)($beforeOld['status'] ?? null),
                    (string)($afterOld['status'] ?? null),
                    isset($beforeOld['total_amount']) ? (float)$beforeOld['total_amount'] : null,
                    isset($afterOld['total_amount']) ? (float)$afterOld['total_amount'] : null,
                    'Payment #' . (int)$id . ' updated'
                );
            }
            if ($newInvoiceId > 0 && $newInvoiceId !== $oldInvoiceId) {
                recalculateInvoiceStatus($db, $newInvoiceId);
                $aft = $db->prepare("SELECT status, total_amount FROM invoices WHERE id = ?");
                $aft->execute([$newInvoiceId]);
                $afterNew = $aft->fetch();
                logInvoiceAuditHistory(
                    $db,
                    $newInvoiceId,
                    'payment_relinked',
                    (string)($beforeNew['status'] ?? null),
                    (string)($afterNew['status'] ?? null),
                    isset($beforeNew['total_amount']) ? (float)$beforeNew['total_amount'] : null,
                    isset($afterNew['total_amount']) ? (float)$afterNew['total_amount'] : null,
                    'Payment #' . (int)$id . ' linked to this invoice'
                );
            }

            $db->commit();

            logAudit('update', "Updated payment: $" . number_format($amount, 2), 'payments', $id);
            $_SESSION['success_message'] = 'Payment updated and kept pending for admin confirmation.';
            header('Location: list.php');
            exit();
        } catch (Throwable $e) {
            $db->rollBack();
            $errors[] = 'Failed to update payment. Please try again.';
        }
    }
} else {
    $_POST = $payment;
}

$stmt = $db->query("SELECT id, name FROM clients ORDER BY name");
$clients = $stmt->fetchAll();

$stmt = $db->query("SELECT id FROM invoices ORDER BY id DESC");
$invoices = $stmt->fetchAll();

$page_title = 'Edit Payment';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Edit Payment</h5></div>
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
                        <label class="form-label">Invoice (Optional)</label>
                        <select name="invoice_id" class="form-select">
                            <option value="">Select Invoice (Optional)</option>
                            <?php foreach ($invoices as $inv): ?>
                                <option value="<?php echo $inv['id']; ?>" <?php echo ($_POST['invoice_id'] == $inv['id']) ? 'selected' : ''; ?>>Invoice #<?php echo $inv['id']; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Amount <span class="text-danger">*</span></label>
                            <input type="number" name="amount" class="form-control" step="0.01" min="0" value="<?php echo $_POST['amount'] ?? 0; ?>" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Payment Date</label>
                            <input type="date" name="payment_date" class="form-control" value="<?php echo $_POST['payment_date'] ?? date('Y-m-d'); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Payment Method</label>
                            <select name="payment_method" class="form-select">
                                <option value="cash" <?php echo ($_POST['payment_method'] == 'cash') ? 'selected' : ''; ?>>Cash</option>
                                <option value="check" <?php echo ($_POST['payment_method'] == 'check') ? 'selected' : ''; ?>>Check</option>
                                <option value="credit_card" <?php echo ($_POST['payment_method'] == 'credit_card') ? 'selected' : ''; ?>>Credit Card</option>
                                <option value="bank_transfer" <?php echo ($_POST['payment_method'] == 'bank_transfer') ? 'selected' : ''; ?>>Bank Transfer</option>
                                <option value="online" <?php echo ($_POST['payment_method'] == 'online') ? 'selected' : ''; ?>>Online</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Payment Type</label>
                            <select name="payment_type" class="form-select">
                                <option value="">Select Type</option>
                                <option value="Downpayment" <?php echo (($_POST['payment_type'] ?? '') == 'Downpayment') ? 'selected' : ''; ?>>Downpayment</option>
                                <option value="Progress" <?php echo (($_POST['payment_type'] ?? '') == 'Progress') ? 'selected' : ''; ?>>Progress</option>
                                <option value="Final" <?php echo (($_POST['payment_type'] ?? '') == 'Final') ? 'selected' : ''; ?>>Final</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Reference Number</label>
                            <input type="text" name="reference_number" class="form-control" maxlength="100" placeholder="OR/Transaction/Check #" value="<?php echo htmlspecialchars($_POST['reference_number'] ?? ''); ?>">
                        </div>
                    </div>
                    <div class="alert alert-info">Edited records remain <strong>Pending</strong> and still require admin confirmation.</div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="3"><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Payment</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>




