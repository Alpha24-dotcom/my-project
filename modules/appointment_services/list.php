<?php
require_once '../../config/config.php';
requireLogin();
require_once '../../modules/appointment_services/_schema.php';

$page_title = 'Appointment Services';
include '../../includes/header.php';

$db = (new Database())->getConnection();
ensureAppointmentServicesSchema($db);

$search = $_GET['search'] ?? '';

$query = "
    SELECT aps.id, aps.appointment_id, aps.description, aps.quantity, aps.unit_price, aps.total_price,
           s.name AS service_name,
           c.name AS client_name
    FROM appointment_services aps
    LEFT JOIN services s ON aps.service_id = s.service_id
    LEFT JOIN appointments a ON aps.appointment_id = a.appointment_id
    LEFT JOIN clients c ON a.client_id = c.id
";

$params = [];
if (!empty($search)) {
    $query .= " WHERE s.name LIKE ? OR aps.description LIKE ? OR c.name LIKE ?";
    $searchParam = '%' . $search . '%';
    $params = [$searchParam, $searchParam, $searchParam];
}

$query .= ' ORDER BY aps.id DESC';

$stmt = $db->prepare($query);
$stmt->execute($params);
$items = $stmt->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Appointment Services</h1>
    <a href="add.php" class="btn btn-primary">
        <i class="fas fa-plus"></i> Add Item
    </a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2">
            <div class="col-md-5">
                <input type="text" name="search" class="form-control" placeholder="Search service, description, client..." value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-secondary">
                    <i class="fas fa-search"></i> Search
                </button>
                <?php if (!empty($search)): ?>
                    <a href="list.php" class="btn btn-outline-secondary ms-1">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Appointment</th>
                        <th>Client</th>
                        <th>Service</th>
                        <th>Description</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Unit Price</th>
                        <th class="text-end">Total</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr><td colspan="9" class="text-center text-muted">No appointment services found</td></tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?php echo (int) $item['id']; ?></td>
                                <td>#<?php echo (int) $item['appointment_id']; ?></td>
                                <td><?php echo htmlspecialchars($item['client_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($item['service_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($item['description'] ?? ''); ?></td>
                                <td class="text-end"><?php echo number_format((float) $item['quantity'], 2); ?></td>
                                <td class="text-end"><?php echo number_format((float) $item['unit_price'], 2); ?></td>
                                <td class="text-end"><?php echo number_format((float) $item['total_price'], 2); ?></td>
                                <td>
                                    <a href="edit.php?id=<?php echo (int) $item['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
