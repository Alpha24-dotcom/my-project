<?php
require_once '../../config/config.php';
requireRoles([3]);
require_once '../../modules/invoices/_schema.php';

$db = (new Database())->getConnection();
$invoiceId = (int)($_GET['invoice_id'] ?? 0);

if ($invoiceId <= 0) {
    $_SESSION['error_message'] = 'Select an invoice first to manage its items.';
    header('Location: ../invoices/list.php');
    exit();
}

$invoiceStmt = $db->prepare("
    SELECT i.id, i.status, i.invoice_date, i.total_amount, c.name AS client_name
    FROM invoices i
    LEFT JOIN clients c ON i.client_id = c.id
    WHERE i.id = ?
    LIMIT 1
");
$invoiceStmt->execute([$invoiceId]);
$invoice = $invoiceStmt->fetch();

if (!$invoice) {
    $_SESSION['error_message'] = 'Invoice not found.';
    header('Location: ../invoices/list.php');
    exit();
}

$syncedTotal = recalculateInvoiceTotalFromItems($db, (int)$invoiceId);

$query = "
    SELECT ii.id, ii.invoice_id, ii.description, ii.quantity, ii.unit_price, ii.total_price,
           s.name AS service_name
    FROM invoice_items ii
    LEFT JOIN services s ON ii.service_id = s.service_id
    WHERE ii.invoice_id = ?
    ORDER BY ii.id DESC
";
$stmt = $db->prepare($query);
$stmt->execute([$invoiceId]);
$items = $stmt->fetchAll();

$itemsTotal = 0.0;
foreach ($items as $item) {
    $itemsTotal += (float)($item['total_price'] ?? 0);
}
$isPaid = strtolower((string)($invoice['status'] ?? '')) === 'paid';
$currentRoleId = (int)(getCurrentUserRoleId() ?? 0);
$isHrUser = $currentRoleId === 3;

$page_title = 'Invoice Items';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="mb-0">Invoice #<?php echo (int)$invoice['id']; ?> Items</h1>
        <div class="text-muted small">
            Client: <?php echo htmlspecialchars((string)($invoice['client_name'] ?? 'N/A')); ?>
            | Date: <?php echo !empty($invoice['invoice_date']) ? date('M d, Y', strtotime((string)$invoice['invoice_date'])) : 'N/A'; ?>
            | Status: <?php echo htmlspecialchars((string)($invoice['status'] ?? 'unpaid')); ?>
        </div>
    </div>
    <div class="d-flex gap-2">
        <?php if (!$isPaid && $isHrUser): ?>
            <a href="add.php?invoice_id=<?php echo (int)$invoice['id']; ?>" class="btn btn-primary">
                <i class="fas fa-plus"></i> Add Item
            </a>
        <?php endif; ?>
        <a href="../invoices/view.php?id=<?php echo (int)$invoice['id']; ?>" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left"></i> Back to Invoice
        </a>
    </div>
</div>

<?php if ($isPaid): ?>
    <div class="alert alert-warning">This invoice is marked as paid. Item editing is locked.</div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>#</th>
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
                        <tr><td colspan="7" class="text-center text-muted">No invoice items found</td></tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?php echo (int)$item['id']; ?></td>
                                <td><?php echo htmlspecialchars((string)($item['service_name'] ?? 'N/A')); ?></td>
                                <td><?php echo htmlspecialchars((string)$item['description']); ?></td>
                                <td class="text-end"><?php echo number_format((float)$item['quantity'], 2); ?></td>
                                <td class="text-end"><?php echo number_format((float)$item['unit_price'], 2); ?></td>
                                <td class="text-end"><?php echo number_format((float)$item['total_price'], 2); ?></td>
                                <td>
                                    <?php if ($isPaid): ?>
                                        <button type="button" class="btn btn-sm btn-secondary" disabled title="Paid invoices are locked">
                                            <i class="fas fa-lock"></i>
                                        </button>
                                    <?php elseif (!$isHrUser): ?>
                                        <span class="text-muted small">Read only</span>
                                    <?php else: ?>
                                        <a href="edit.php?id=<?php echo (int)$item['id']; ?>&invoice_id=<?php echo (int)$invoice['id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="5" class="text-end">Items Total</th>
                        <th class="text-end"><?php echo number_format($itemsTotal > 0 ? $itemsTotal : (float)$syncedTotal, 2); ?></th>
                        <th></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
