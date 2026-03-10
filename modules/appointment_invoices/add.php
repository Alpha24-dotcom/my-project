<?php
require_once '../../config/config.php';
requireLogin();
require_once '../../modules/appointment_invoices/_schema.php';

$db = (new Database())->getConnection();
ensureAppointmentInvoicesSchema($db);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $appointment_id = $_POST['appointment_id'] ?? null;
    $invoice_id = $_POST['invoice_id'] ?? null;

    if (empty($appointment_id)) {
        $errors[] = 'Appointment is required.';
    }
    if (empty($invoice_id)) {
        $errors[] = 'Invoice is required.';
    }

    if (empty($errors)) {
        $stmt = $db->prepare("INSERT INTO appointment_invoices (appointment_id, invoice_id, created_at) VALUES (?, ?, NOW())");
        $stmt->execute([$appointment_id, $invoice_id]);
        $id = $db->lastInsertId();

        logAudit('create', "Linked appointment #$appointment_id to invoice #$invoice_id", 'appointment_invoices', $id);
        $_SESSION['success_message'] = 'Appointment invoice link created successfully.';
        header('Location: list.php');
        exit();
    }
}

$appointments = $db->query("SELECT appointment_id, client_id, appointment_date FROM appointments ORDER BY appointment_date DESC")->fetchAll();
$clients = $db->query("SELECT id, name FROM clients")->fetchAll(PDO::FETCH_KEY_PAIR);
$invoices = $db->query("SELECT id, client_id, invoice_date FROM invoices ORDER BY invoice_date DESC")->fetchAll();

$page_title = 'Add Appointment Invoice';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-7">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Add Appointment Invoice</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Appointment <span class="text-danger">*</span></label>
                        <select name="appointment_id" class="form-select" required>
                            <option value="">Select Appointment</option>
                            <?php foreach ($appointments as $appt): ?>
                                <option value="<?php echo (int) $appt['appointment_id']; ?>" <?php echo (($_POST['appointment_id'] ?? '') == $appt['appointment_id']) ? 'selected' : ''; ?>>
                                    #<?php echo (int) $appt['appointment_id']; ?> - <?php echo htmlspecialchars($clients[$appt['client_id']] ?? 'Client'); ?> (<?php echo $appt['appointment_date'] ? date('M d, Y', strtotime($appt['appointment_date'])) : 'No date'; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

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

                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Link</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
