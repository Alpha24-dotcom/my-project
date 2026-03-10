<?php
require_once '../../config/config.php';
requireRoles([3]);

$page_title = 'Quotation Items';
include '../../includes/header.php';

$db = (new Database())->getConnection();
$currentRoleId = (int)(getCurrentUserRoleId() ?? 0);
$isHrUser = $currentRoleId === 3;

$query = "
    SELECT qi.id, qi.quotation_id, qi.description, qi.quantity, qi.unit_price, qi.total_price,
           c.name AS client_name
    FROM quotation_items qi
    LEFT JOIN quotations q ON qi.quotation_id = q.id
    LEFT JOIN clients c ON q.client_id = c.id
    ORDER BY qi.id DESC
";

$items = $db->query($query)->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Quotation Items</h1>
    <?php if ($isHrUser): ?>
        <a href="add.php" class="btn btn-primary">
            <i class="fas fa-plus"></i> Add Item
        </a>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Quotation</th>
                        <th>Client</th>
                        <th>Description</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Unit Price</th>
                        <th class="text-end">Total</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr><td colspan="8" class="text-center text-muted">No quotation items found</td></tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?php echo (int) $item['id']; ?></td>
                                <td>#<?php echo (int) $item['quotation_id']; ?></td>
                                <td><?php echo htmlspecialchars($item['client_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($item['description']); ?></td>
                                <td class="text-end"><?php echo number_format((float) $item['quantity'], 2); ?></td>
                                <td class="text-end"><?php echo number_format((float) $item['unit_price'], 2); ?></td>
                                <td class="text-end"><?php echo number_format((float) $item['total_price'], 2); ?></td>
                                <td>
                                    <?php if ($isHrUser): ?>
                                        <a href="edit.php?id=<?php echo (int) $item['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted small">Read only</span>
                                    <?php endif; ?>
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
