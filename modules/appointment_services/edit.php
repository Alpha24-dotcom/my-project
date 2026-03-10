<?php
require_once '../../config/config.php';
requireLogin();
require_once '../../modules/appointment_services/_schema.php';

$db = (new Database())->getConnection();
ensureAppointmentServicesSchema($db);
$id = $_GET['id'] ?? 0;

$stmt = $db->prepare("SELECT * FROM appointment_services WHERE id = ?");
$stmt->execute([$id]);
$item = $stmt->fetch();

if (!$item) {
    $_SESSION['error_message'] = 'Appointment service item not found.';
    header('Location: list.php');
    exit();
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $appointment_id = $_POST['appointment_id'] ?? null;
    $service_id = $_POST['service_id'] ?? null;
    $description = trim($_POST['description'] ?? '');
    $quantity = $_POST['quantity'] ?? '1';
    $unit_price = $_POST['unit_price'] ?? '0';

    if (empty($appointment_id)) {
        $errors[] = 'Appointment is required.';
    }
    if (empty($service_id)) {
        $errors[] = 'Service is required.';
    }
    if (!is_numeric($quantity) || (float) $quantity <= 0) {
        $errors[] = 'Quantity must be a positive number.';
    }
    if (!is_numeric($unit_price) || (float) $unit_price < 0) {
        $errors[] = 'Unit price must be a non-negative number.';
    }

    if (empty($errors)) {
        $total_price = (float) $quantity * (float) $unit_price;
        $stmt = $db->prepare("UPDATE appointment_services
            SET appointment_id = ?, service_id = ?, description = ?, quantity = ?, unit_price = ?, total_price = ?
            WHERE id = ?");
        $stmt->execute([
            $appointment_id,
            $service_id,
            $description ?: null,
            (float) $quantity,
            (float) $unit_price,
            $total_price,
            $id,
        ]);

        logAudit('update', "Updated appointment service ID: $id", 'appointment_services', $id);
        $_SESSION['success_message'] = 'Appointment service updated successfully.';
        header('Location: list.php');
        exit();
    }
} else {
    $_POST = $item;
}

$appointments = $db->query("SELECT appointment_id, client_id, appointment_date FROM appointments ORDER BY appointment_date DESC")->fetchAll();
$clients = $db->query("SELECT id, name FROM clients")->fetchAll(PDO::FETCH_KEY_PAIR);
$services = $db->query("SELECT service_id, name FROM services WHERE is_active = 1 ORDER BY name")->fetchAll();

$page_title = 'Edit Appointment Service';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Edit Appointment Service</h5></div>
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
                        <label class="form-label">Service <span class="text-danger">*</span></label>
                        <select name="service_id" class="form-select" required>
                            <option value="">Select Service</option>
                            <?php foreach ($services as $service): ?>
                                <option value="<?php echo (int) $service['service_id']; ?>" <?php echo (($_POST['service_id'] ?? '') == $service['service_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($service['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="2"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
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

                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Item</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
