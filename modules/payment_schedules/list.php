<?php
require_once '../../config/config.php';
requireRoles([3]);

$page_title = 'Payment Schedules';
include '../../includes/header.php';

$db = (new Database())->getConnection();

$query = "
    SELECT ps.id, ps.invoice_id, ps.schedule_date, ps.amount, ps.status, ps.notes,
           c.name AS client_name
    FROM payment_schedules ps
    LEFT JOIN invoices i ON ps.invoice_id = i.id
    LEFT JOIN clients c ON i.client_id = c.id
    ORDER BY ps.schedule_date DESC
";

$schedules = $db->query($query)->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Payment Schedules</h1>
    <a href="add.php" class="btn btn-primary">
        <i class="fas fa-plus"></i> Add Schedule
    </a>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Invoice</th>
                        <th>Client</th>
                        <th>Date</th>
                        <th class="text-end">Amount</th>
                        <th>Status</th>
                        <th>Notes</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($schedules)): ?>
                        <tr><td colspan="8" class="text-center text-muted">No payment schedules found</td></tr>
                    <?php else: ?>
                        <?php foreach ($schedules as $schedule): ?>
                            <tr>
                                <td><?php echo (int) $schedule['id']; ?></td>
                                <td>#<?php echo (int) $schedule['invoice_id']; ?></td>
                                <td><?php echo htmlspecialchars($schedule['client_name'] ?? 'N/A'); ?></td>
                                <td><?php echo $schedule['schedule_date'] ? date('M d, Y', strtotime($schedule['schedule_date'])) : '-'; ?></td>
                                <td class="text-end"><?php echo number_format((float) $schedule['amount'], 2); ?></td>
                                <td><?php echo htmlspecialchars($schedule['status']); ?></td>
                                <td><?php echo htmlspecialchars($schedule['notes'] ?? ''); ?></td>
                                <td>
                                    <a href="edit.php?id=<?php echo (int) $schedule['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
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
