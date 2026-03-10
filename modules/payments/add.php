<?php
require_once '../../config/config.php';
requireRoles([3]);

$db = (new Database())->getConnection();

$errors = [];
$selectedClientId = (string)($_POST['client_id'] ?? '');
$selectedInvoiceId = (string)($_POST['invoice_id'] ?? '');
$paymentDateValue = (string)($_POST['payment_date'] ?? date('Y-m-d'));
$paymentMethodValue = (string)($_POST['payment_method'] ?? 'cash');
$paymentTypeValue = (string)($_POST['payment_type'] ?? '');
$referenceValue = (string)($_POST['reference_number'] ?? '');
$amountValue = (string)($_POST['amount'] ?? '');
$notesValue = (string)($_POST['notes'] ?? '');

// Handle POST - MUST be before header include
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
    if (empty($invoice_id) || !is_numeric($invoice_id)) {
        $errors[] = 'Invoice is required for payment posting.';
    }

    $invoiceInfo = null;
    if (empty($errors)) {
        $invoiceStmt = $db->prepare("
            SELECT
                i.id,
                i.client_id,
                i.status,
                i.total_amount,
                COALESCE(SUM(CASE WHEN p.status = 'completed' AND COALESCE(p.is_archived, 0) = 0 THEN p.amount ELSE 0 END), 0) AS paid_amount
            FROM invoices i
            LEFT JOIN payments p ON p.invoice_id = i.id
            WHERE i.id = ?
            GROUP BY i.id
            LIMIT 1
        ");
        $invoiceStmt->execute([(int)$invoice_id]);
        $invoiceInfo = $invoiceStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$invoiceInfo) {
            $errors[] = 'Selected invoice was not found.';
        } else {
            if ((int)($invoiceInfo['client_id'] ?? 0) !== (int)$client_id) {
                $errors[] = 'Selected invoice does not belong to the selected client.';
            }

            $invoiceStatus = strtolower((string)($invoiceInfo['status'] ?? ''));
            $invoiceTotal = (float)($invoiceInfo['total_amount'] ?? 0);
            $paidAmount = (float)($invoiceInfo['paid_amount'] ?? 0);
            $remainingBalance = round(max(0.0, $invoiceTotal - $paidAmount), 2);

            if ($invoiceStatus === 'paid' || $remainingBalance <= 0) {
                $errors[] = 'Selected invoice has no remaining balance.';
            } elseif ($amount > $remainingBalance) {
                $errors[] = 'Payment amount cannot exceed remaining invoice balance of $' . number_format($remainingBalance, 2) . '.';
            }
        }
    }
    
    if (empty($errors)) {
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("
                INSERT INTO payments
                    (client_id, invoice_id, amount, payment_date, payment_method, payment_type, reference_number, status, notes, created_at)
                VALUES
                    (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$client_id, (int)$invoice_id, $amount, $payment_date, $payment_method, $payment_type ?: null, $reference_number ?: null, $status, $notes]);
            $id = (int)$db->lastInsertId();

            $db->commit();

            createNotification(
                $db,
                'client',
                (int)$client_id,
                'Payment Submitted',
                'Payment #' . $id . ' was submitted and is pending admin confirmation.',
                'payment',
                'payments',
                $id
            );
            logAudit('create', "Recorded payment: $" . number_format($amount, 2), 'payments', $id);
            notifyRoles($db, [1], 'Payment Needs Confirmation', 'Payment #' . $id . ' was submitted by HR for client #' . (int)$client_id . '.', 'payment', 'payments', $id);
            $_SESSION['success_message'] = 'Payment submitted and forwarded to admin for confirmation.';
            header('Location: list.php');
            exit();
        } catch (Throwable $e) {
            $db->rollBack();
            $errors[] = 'Failed to record payment. Please try again.';
        }
    }
}

$stmt = $db->query("SELECT id, name FROM clients ORDER BY name");
$clients = $stmt->fetchAll();

$stmt = $db->query("
    SELECT
        i.id,
        i.client_id,
        i.total_amount,
        i.status,
        COALESCE(SUM(CASE WHEN p.status = 'completed' AND COALESCE(p.is_archived, 0) = 0 THEN p.amount ELSE 0 END), 0) AS paid_amount
    FROM invoices i
    LEFT JOIN payments p ON p.invoice_id = i.id
    WHERE i.status IN ('unpaid', 'partial')
    GROUP BY i.id
    HAVING (i.total_amount - paid_amount) > 0
    ORDER BY i.id DESC
");
$invoices = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

$page_title = 'Record Payment';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Record Payment</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Client <span class="text-danger">*</span></label>
                        <select name="client_id" id="client_id" class="form-select" required>
                            <option value="">Select Client</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo ((string)$c['id'] === $selectedClientId) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Invoice <span class="text-danger">*</span></label>
                        <select name="invoice_id" id="invoice_id" class="form-select" required>
                            <option value="">Select Invoice</option>
                            <?php foreach ($invoices as $inv): ?>
                                <?php
                                    $invTotal = (float)($inv['total_amount'] ?? 0);
                                    $invPaid = (float)($inv['paid_amount'] ?? 0);
                                    $invBalance = max(0, $invTotal - $invPaid);
                                ?>
                                <option
                                    value="<?php echo (int)$inv['id']; ?>"
                                    data-client-id="<?php echo (int)$inv['client_id']; ?>"
                                    data-balance="<?php echo htmlspecialchars(number_format($invBalance, 2, '.', '')); ?>"
                                    <?php echo ((string)$inv['id'] === $selectedInvoiceId) ? 'selected' : ''; ?>
                                >
                                    Invoice #<?php echo (int)$inv['id']; ?> (Balance: $<?php echo number_format($invBalance, 2); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Only unpaid/partial invoices with remaining balance are shown.</div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Amount <span class="text-danger">*</span></label>
                            <input type="number" name="amount" id="amount" class="form-control" step="0.01" min="0" value="<?php echo htmlspecialchars($amountValue); ?>" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Payment Date</label>
                            <input type="date" name="payment_date" class="form-control" value="<?php echo htmlspecialchars($paymentDateValue); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Payment Method</label>
                            <select name="payment_method" class="form-select">
                                <option value="cash" <?php echo $paymentMethodValue === 'cash' ? 'selected' : ''; ?>>Cash</option>
                                <option value="check" <?php echo $paymentMethodValue === 'check' ? 'selected' : ''; ?>>Check</option>
                                <option value="credit_card" <?php echo $paymentMethodValue === 'credit_card' ? 'selected' : ''; ?>>Credit Card</option>
                                <option value="bank_transfer" <?php echo $paymentMethodValue === 'bank_transfer' ? 'selected' : ''; ?>>Bank Transfer</option>
                                <option value="online" <?php echo $paymentMethodValue === 'online' ? 'selected' : ''; ?>>Online</option>
                                <option value="gcash" <?php echo $paymentMethodValue === 'gcash' ? 'selected' : ''; ?>>GCash</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Payment Type</label>
                            <select name="payment_type" class="form-select">
                                <option value="" <?php echo $paymentTypeValue === '' ? 'selected' : ''; ?>>Select Type</option>
                                <option value="Downpayment" <?php echo $paymentTypeValue === 'Downpayment' ? 'selected' : ''; ?>>Downpayment</option>
                                <option value="Progress" <?php echo $paymentTypeValue === 'Progress' ? 'selected' : ''; ?>>Progress</option>
                                <option value="Final" <?php echo $paymentTypeValue === 'Final' ? 'selected' : ''; ?>>Final</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Reference Number</label>
                            <input type="text" name="reference_number" class="form-control" maxlength="100" placeholder="OR/Transaction/Check #" value="<?php echo htmlspecialchars($referenceValue); ?>">
                        </div>
                    </div>
                    <div class="alert alert-info">This payment will be saved as <strong>Pending</strong> and sent to Admin for confirmation.</div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="3"><?php echo htmlspecialchars($notesValue); ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Record Payment</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-header"><h5 class="mb-0"><i class="fas fa-qrcode"></i> GCash QR</h5></div>
            <div class="card-body">
                <img
                    src="<?php echo BASE_URL; ?>image/gcash.jpg?v=20260224"
                    alt="GCash QR Code"
                    class="img-fluid rounded border mb-2"
                >
                <p class="mb-1">Use this QR for GCash payments and encode the reference number after payment is received.</p>
                <small class="text-muted">Sensitive account details are hidden for security.</small>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const clientSelect = document.getElementById('client_id');
    const invoiceSelect = document.getElementById('invoice_id');
    const amountInput = document.getElementById('amount');
    if (!clientSelect || !invoiceSelect || !amountInput) {
        return;
    }

    function syncFromInvoice() {
        const selected = invoiceSelect.options[invoiceSelect.selectedIndex];
        if (!selected) {
            amountInput.removeAttribute('max');
            return;
        }

        const clientId = selected.getAttribute('data-client-id') || '';
        const balanceRaw = selected.getAttribute('data-balance') || '';
        const balance = parseFloat(balanceRaw);

        if (clientId !== '') {
            clientSelect.value = clientId;
        }

        if (Number.isFinite(balance) && balance > 0) {
            const balanceFixed = balance.toFixed(2);
            amountInput.max = balanceFixed;
            const currentAmount = parseFloat(amountInput.value || '0');
            if (!Number.isFinite(currentAmount) || currentAmount <= 0 || currentAmount > balance) {
                amountInput.value = balanceFixed;
            }
        } else {
            amountInput.removeAttribute('max');
        }
    }

    invoiceSelect.addEventListener('change', syncFromInvoice);
    syncFromInvoice();
})();
</script>

<?php include '../../includes/footer.php'; ?>
