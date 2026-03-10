<?php
require_once '../../config/config.php';
requireRoles([1, 3]);
require_once '../../modules/receipts/_schema.php';

$db = (new Database())->getConnection();
ensureReceiptsSchema($db);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payment_id = $_POST['payment_id'] ?? null;
    $receipt_date = $_POST['receipt_date'] ?? date('Y-m-d');
    $amount = $_POST['amount'] ?? null;
    $receipt_number = trim($_POST['receipt_number'] ?? '');

    if (empty($payment_id)) {
        $errors[] = 'Payment is required.';
    }
    if (empty($receipt_date)) {
        $errors[] = 'Receipt date is required.';
    }
    if (!is_numeric($amount) || (float) $amount <= 0) {
        $errors[] = 'Amount must be a positive number.';
    }
    if ($receipt_number === '') {
        $errors[] = 'Receipt number is required.';
    }

    $paymentInfo = null;
    if (empty($errors)) {
        $paymentStmt = $db->prepare("SELECT id, amount, status FROM payments WHERE id = ? LIMIT 1");
        $paymentStmt->execute([(int)$payment_id]);
        $paymentInfo = $paymentStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$paymentInfo) {
            $errors[] = 'Selected payment was not found.';
        } elseif (strtolower((string)($paymentInfo['status'] ?? '')) !== 'completed') {
            $errors[] = 'Only completed payments can be converted to receipts.';
        }

        if ($paymentInfo && (float)$amount > (float)($paymentInfo['amount'] ?? 0)) {
            $errors[] = 'Receipt amount cannot exceed payment amount.';
        }

        $dupStmt = $db->prepare("SELECT id FROM receipts WHERE payment_id = ? LIMIT 1");
        $dupStmt->execute([(int)$payment_id]);
        if ($dupStmt->fetch()) {
            $errors[] = 'A receipt for this payment already exists.';
        }
    }

    if (empty($errors)) {
        $stmt = $db->prepare("INSERT INTO receipts (payment_id, receipt_date, amount, receipt_number, created_at)
            VALUES (?, ?, ?, ?, NOW())");
        $stmt->execute([
            $payment_id,
            $receipt_date,
            (float) $amount,
            $receipt_number,
        ]);

        $id = $db->lastInsertId();
        logAudit('create', "Created receipt ID: $id", 'receipts', $id);
        $_SESSION['success_message'] = 'Receipt added successfully.';
        header('Location: list.php');
        exit();
    }
}

$payments = $db->query("
    SELECT id, client_id, payment_date
    FROM payments
    WHERE status = 'completed' AND COALESCE(is_archived, 0) = 0
    ORDER BY payment_date DESC
")->fetchAll();
$clients = $db->query("SELECT id, name FROM clients")->fetchAll(PDO::FETCH_KEY_PAIR);

$page_title = 'Add Receipt';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-7">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Add Receipt</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Payment <span class="text-danger">*</span></label>
                        <select name="payment_id" class="form-select" required>
                            <option value="">Select Payment</option>
                            <?php foreach ($payments as $payment): ?>
                                <option value="<?php echo (int) $payment['id']; ?>" <?php echo (($_POST['payment_id'] ?? '') == $payment['id']) ? 'selected' : ''; ?>>
                                    #<?php echo (int) $payment['id']; ?> - <?php echo htmlspecialchars($clients[$payment['client_id']] ?? 'Client'); ?> (<?php echo $payment['payment_date'] ? date('M d, Y', strtotime($payment['payment_date'])) : 'No date'; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Receipt Date <span class="text-danger">*</span></label>
                            <input type="date" name="receipt_date" class="form-control" value="<?php echo htmlspecialchars($_POST['receipt_date'] ?? date('Y-m-d')); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Amount <span class="text-danger">*</span></label>
                            <input type="number" name="amount" class="form-control" step="0.01" min="0.01" value="<?php echo htmlspecialchars($_POST['amount'] ?? ''); ?>" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Receipt Number <span class="text-danger">*</span></label>
                        <input type="text" name="receipt_number" class="form-control" value="<?php echo htmlspecialchars($_POST['receipt_number'] ?? ''); ?>" required>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Receipt</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
