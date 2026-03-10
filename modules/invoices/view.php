<?php
require_once '../../config/config.php';
requireRoles([3]);
require_once '../../modules/invoices/_schema.php';

$db = (new Database())->getConnection();
$id = $_GET['id'] ?? 0;

$stmt = $db->prepare("SELECT i.*, c.name as client_name, c.email, c.phone, c.address FROM invoices i LEFT JOIN clients c ON i.client_id = c.id WHERE i.id = ?");
$stmt->execute([$id]);
$invoice = $stmt->fetch();

if (!$invoice) {
    $_SESSION['error_message'] = 'Invoice not found';
    header('Location: list.php');
    exit();
}

$computedTotal = recalculateInvoiceTotalFromItems($db, (int)$id);

$itemsStmt = $db->prepare("SELECT id, description, quantity, unit_price, total_price FROM invoice_items WHERE invoice_id = ? ORDER BY id ASC");
$itemsStmt->execute([(int)$id]);
$items = $itemsStmt->fetchAll();
$currentRoleId = (int)(getCurrentUserRoleId() ?? 0);
$isHrUser = $currentRoleId === 3;

$page_title = 'View Invoice';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between">
                <h5 class="mb-0">Invoice #<?php echo $invoice['id']; ?></h5>
                <div>
                    <?php if (strtolower((string)($invoice['status'] ?? '')) === 'paid'): ?>
                        <button type="button" class="btn btn-sm btn-secondary" disabled><i class="fas fa-lock"></i> Items Locked</button>
                    <?php else: ?>
                        <a href="../invoice_items/list.php?invoice_id=<?php echo $invoice['id']; ?>" class="btn btn-sm btn-secondary">
                            <i class="fas fa-list"></i> <?php echo $isHrUser ? 'Manage Items' : 'View Items'; ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($isHrUser): ?>
                        <a href="edit.php?id=<?php echo $invoice['id']; ?>" class="btn btn-sm btn-warning"><i class="fas fa-edit"></i> Edit</a>
                    <?php endif; ?>
                    <a href="list.php" class="btn btn-sm btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                </div>
            </div>
            <div class="card-body">
                <div class="row mb-4">
                    <div class="col-md-6">
                        <h6>Bill To</h6>
                        <p><strong><?php echo htmlspecialchars($invoice['client_name']); ?></strong><br>
                        <?php echo htmlspecialchars($invoice['address'] ?? ''); ?><br>
                        <?php echo htmlspecialchars($invoice['email'] ?? ''); ?><br>
                        <?php echo htmlspecialchars($invoice['phone'] ?? ''); ?></p>
                    </div>
                    <div class="col-md-6 text-end">
                        <h6>Invoice Details</h6>
                        <p><strong>Invoice Date:</strong> <?php echo $invoice['invoice_date'] ? date('F d, Y', strtotime($invoice['invoice_date'])) : 'N/A'; ?><br>
                        <strong>Due Date:</strong> <?php echo $invoice['due_date'] ? date('F d, Y', strtotime($invoice['due_date'])) : 'N/A'; ?><br>
                        <strong>Status:</strong> <span class="badge status-<?php echo strtolower($invoice['status']); ?>"><?php echo htmlspecialchars($invoice['status']); ?></span></p>
                    </div>
                </div>
                
                <div class="card bg-light mb-3">
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <h6>Description</h6>
                                <p><?php echo nl2br(htmlspecialchars($invoice['description'] ?? 'N/A')); ?></p>
                            </div>
                            <div class="col-md-6 text-end">
                                <h5>Total Amount: $<?php echo number_format((float)$computedTotal, 2); ?></h5>
                            </div>
                        </div>
                    </div>
                </div>

                <h6>Invoice Items</h6>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>Description</th>
                                <th class="text-end">Qty</th>
                                <th class="text-end">Unit Price</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($items)): ?>
                                <tr><td colspan="4" class="text-center text-muted">No invoice items yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($items as $item): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars((string)$item['description']); ?></td>
                                        <td class="text-end"><?php echo number_format((float)$item['quantity'], 2); ?></td>
                                        <td class="text-end"><?php echo number_format((float)$item['unit_price'], 2); ?></td>
                                        <td class="text-end"><?php echo number_format((float)$item['total_price'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>




