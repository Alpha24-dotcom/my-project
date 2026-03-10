<?php
require_once '../../config/config.php';
requireLogin();
require_once '../../modules/appointment_invoices/_schema.php';

$page_title = 'Appointment Invoices';
include '../../includes/header.php';

$db = (new Database())->getConnection();
ensureAppointmentInvoicesSchema($db);

$query = "
    SELECT ai.id, ai.appointment_id, ai.invoice_id, ai.created_at,
           c.name AS client_name
    FROM appointment_invoices ai
    LEFT JOIN appointments a ON ai.appointment_id = a.appointment_id
    LEFT JOIN clients c ON a.client_id = c.id
    ORDER BY ai.created_at DESC
";

$stmt = $db->query($query);
$links = $stmt->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Appointment Invoices</h1>
    <a href="add.php" class="btn btn-primary">
        <i class="fas fa-plus"></i> Add Link
    </a>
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
                        <th>Invoice</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($links)): ?>
                        <tr><td colspan="6" class="text-center text-muted">No appointment invoices found</td></tr>
                    <?php else: ?>
                        <?php foreach ($links as $link): ?>
                            <tr>
                                <td><?php echo (int) $link['id']; ?></td>
                                <td>#<?php echo (int) $link['appointment_id']; ?></td>
                                <td><?php echo htmlspecialchars($link['client_name'] ?? 'N/A'); ?></td>
                                <td>#<?php echo (int) $link['invoice_id']; ?></td>
                                <td><?php echo $link['created_at'] ? date('M d, Y H:i', strtotime($link['created_at'])) : '-'; ?></td>
                                <td>
                                    <a href="edit.php?id=<?php echo (int) $link['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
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
