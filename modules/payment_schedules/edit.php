<?php
require_once '../../config/config.php';
requireRoles([3]);

$db = (new Database())->getConnection();
$id = $_GET['id'] ?? 0;

$stmt = $db->prepare("SELECT * FROM payment_schedules WHERE id = ?");
$stmt->execute([$id]);
$schedule = $stmt->fetch();

if (!$schedule) {
    $_SESSION['error_message'] = 'Payment schedule not found.';
    header('Location: list.php');
    exit();
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $invoice_id = $_POST['invoice_id'] ?? null;
    $schedule_date = $_POST['schedule_date'] ?? null;
    $amount = $_POST['amount'] ?? null;
    $status = $_POST['status'] ?? 'pending';
    $notes = trim($_POST['notes'] ?? '');

    if (empty($invoice_id)) {
        $errors[] = 'Invoice is required.';
    }
    if (empty($schedule_date)) {
        $errors[] = 'Schedule date is required.';
    }
    if (!is_numeric($amount) || (float) $amount <= 0) {
        $errors[] = 'Amount must be a positive number.';
    }

    if (empty($errors)) {
        $stmt = $db->prepare("UPDATE payment_schedules
            SET invoice_id = ?, schedule_date = ?, amount = ?, status = ?, notes = ?
            WHERE id = ?");
        $stmt->execute([
            $invoice_id,
            $schedule_date,
            (float) $amount,
            $status,
            $notes ?: null,
            $id,
        ]);

        logAudit('update', "Updated payment schedule ID: $id", 'payment_schedules', $id);
        $_SESSION['success_message'] = 'Payment schedule updated successfully.';
        header('Location: list.php');
        exit();
    }
} else {
    $_POST = $schedule;
}

$invoices = $db->query("SELECT id, client_id, invoice_date FROM invoices ORDER BY invoice_date DESC")->fetchAll();
$clients = $db->query("SELECT id, name FROM clients")->fetchAll(PDO::FETCH_KEY_PAIR);

$page_title = 'Edit Payment Schedule';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-7">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Edit Payment Schedule</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Invoice <span class="text-danger">*</span></label>
                        <select name="invoice_id" class="form-select" required>
                            <option value="">Select Invoice</option>
                            <?php foreach ($invoices as $inv): ?>
                                <option value="<?php echo (int) $inv['id']; ?>" <?php echo (($_POST['invoice_id'] ?? '') == $inv['id']) ? 'selected' : ''; ?>>
                                    #<?php echo (int) $inv['id']; ?> - <?php echo htmlspecialchars($clients[$inv['client_id']] ?? 'Client'); ?> (<?php echo $inv['invoice_date'] ? date('M d, Y', strtotime($inv['invoice_date'])) : 'No date'; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Schedule Date <span class="text-danger">*</span></label>
                            <input type="date" name="schedule_date" class="form-control" value="<?php echo htmlspecialchars($_POST['schedule_date'] ?? ''); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Amount <span class="text-danger">*</span></label>
                            <input type="number" name="amount" class="form-control" step="0.01" min="0.01" value="<?php echo htmlspecialchars($_POST['amount'] ?? ''); ?>" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="pending" <?php echo (($_POST['status'] ?? 'pending') === 'pending') ? 'selected' : ''; ?>>Pending</option>
                            <option value="paid" <?php echo (($_POST['status'] ?? '') === 'paid') ? 'selected' : ''; ?>>Paid</option>
                            <option value="overdue" <?php echo (($_POST['status'] ?? '') === 'overdue') ? 'selected' : ''; ?>>Overdue</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="2"><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Schedule</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
