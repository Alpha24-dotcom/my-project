<?php
require_once '../../config/config.php';
requireRoles([1, 3]);
require_once '../../modules/quotations/_schema.php';
require_once '../../modules/labor_materials/_schema.php';

$db = (new Database())->getConnection();
if ($db instanceof PDO) {
    ensureQuotationsProjectUnique($db);
    ensureQuotationsCostBreakdown($db);
    ensureLaborMaterialsSchema($db);
    ensureTableArchivable($db, 'labor_materials');
}
$id = $_GET['id'] ?? 0;

$stmt = $db->prepare("
    SELECT q.*, c.name as client_name, c.email, c.phone, c.address,
           p.name AS project_name
    FROM quotations q
    LEFT JOIN clients c ON q.client_id = c.id
    LEFT JOIN projects p ON q.project_id = p.id
    WHERE q.id = ?
");
$stmt->execute([$id]);
$quotation = $stmt->fetch();

if (!$quotation) {
    $_SESSION['error_message'] = 'Quotation not found';
    header('Location: list.php');
    exit();
}

$stmt = $db->prepare("SELECT * FROM quotation_items WHERE quotation_id = ? ORDER BY id");
$stmt->execute([$id]);
$items = $stmt->fetchAll();

$ownerSuppliedItems = [];
if (!empty($quotation['project_id'])) {
    $ownerStmt = $db->prepare("
        SELECT section_name, item_name, quantity, unit_label
        FROM labor_materials
        WHERE project_id = ?
          AND COALESCE(is_archived, 0) = 0
          AND (
              COALESCE(is_owner_supplied, 0) = 1
              OR responsibility = 'Client'
          )
        ORDER BY COALESCE(section_name, ''), COALESCE(sort_order, 0), material_id
    ");
    $ownerStmt->execute([(int)$quotation['project_id']]);
    $ownerSuppliedItems = $ownerStmt->fetchAll();
}

$paymentTerms = null;
$rawTerms = trim((string)($quotation['payment_terms'] ?? ''));
if ($rawTerms !== '') {
    $decoded = json_decode($rawTerms, true);
    if (is_array($decoded) && isset($decoded['phases']) && is_array($decoded['phases'])) {
        $paymentTerms = $decoded;
    }
}

$materialsCost = (float)($quotation['materials_cost'] ?? 0);
$laborCost = (float)($quotation['labor_cost'] ?? 0);
$miscCost = (float)($quotation['additional_charges'] ?? 0);
$subtotalAmount = (float)($quotation['subtotal_amount'] ?? ($materialsCost + $laborCost + $miscCost));
$taxRate = (float)($quotation['tax_rate'] ?? 0);
$taxAmount = (float)($quotation['tax_amount'] ?? round(($subtotalAmount * $taxRate) / 100, 2));
$grandTotal = (float)($quotation['total_amount'] ?? ($subtotalAmount + $taxAmount));
$currentRoleId = (int)(getCurrentUserRoleId() ?? 0);
$isHrUser = $currentRoleId === 3;

$page_title = 'View Quotation';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between">
                <h5 class="mb-0">Quotation #<?php echo $quotation['id']; ?></h5>
                <div>
                    <a href="../quotation_items/list.php" class="btn btn-sm btn-secondary">
                        <i class="fas fa-list"></i> <?php echo $isHrUser ? 'Quotation Items' : 'View Items'; ?>
                    </a>
                    <a href="list.php" class="btn btn-sm btn-secondary"><i class="fas fa-arrow-left"></i> Back</a>
                </div>
            </div>
            <div class="card-body">
                <div class="row mb-4">
                    <div class="col-md-6">
                        <h6>Client Information</h6>
                        <p><strong>Name:</strong> <?php echo htmlspecialchars($quotation['client_name']); ?><br>
                        <strong>Email:</strong> <?php echo htmlspecialchars($quotation['email'] ?? 'N/A'); ?><br>
                        <strong>Phone:</strong> <?php echo htmlspecialchars($quotation['phone'] ?? 'N/A'); ?><br>
                        <strong>Address:</strong> <?php echo htmlspecialchars($quotation['address'] ?? 'N/A'); ?></p>
                    </div>
                    <div class="col-md-6 text-end">
                        <h6>Quotation Details</h6>
                        <p>
                            <strong>Job Order:</strong> <?php echo htmlspecialchars($quotation['project_name'] ?? '-'); ?><br>
                            <strong>Status:</strong> <span class="badge status-<?php echo strtolower($quotation['status']); ?>"><?php echo htmlspecialchars($quotation['status']); ?></span><br>
                            <strong>Date:</strong> <?php echo date('F d, Y', strtotime($quotation['created_at'])); ?>
                        </p>
                    </div>
                </div>
                
                <h6 class="mb-3">Items</h6>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Description</th>
                            <th>Quantity</th>
                            <th>Unit Price</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($item['description']); ?></td>
                                <td><?php echo number_format($item['quantity'], 2); ?></td>
                                <td>$<?php echo number_format($item['unit_price'], 2); ?></td>
                                <td>$<?php echo number_format($item['total_price'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3" class="text-end">Items Total:</th>
                            <th>PHP <?php echo number_format(array_reduce($items, static function($carry, $row) { return $carry + (float)($row['total_price'] ?? 0); }, 0), 2); ?></th>
                        </tr>
                    </tfoot>
                </table>

                <div class="row mt-3">
                    <div class="col-md-6"></div>
                    <div class="col-md-6">
                        <table class="table table-sm">
                            <tr>
                                <th>Sub Total</th>
                                <td class="text-end">PHP <?php echo number_format($subtotalAmount, 2); ?></td>
                            </tr>
                            <tr>
                                <th>Material Cost</th>
                                <td class="text-end">PHP <?php echo number_format($materialsCost, 2); ?></td>
                            </tr>
                            <tr>
                                <th>Labor Cost</th>
                                <td class="text-end">PHP <?php echo number_format($laborCost, 2); ?></td>
                            </tr>
                            <tr>
                                <th>Miscellaneous</th>
                                <td class="text-end">PHP <?php echo number_format($miscCost, 2); ?></td>
                            </tr>
                            <tr>
                                <th>Tax <?php echo $taxRate > 0 ? '(' . number_format($taxRate, 2) . '%)' : ''; ?></th>
                                <td class="text-end">PHP <?php echo number_format($taxAmount, 2); ?></td>
                            </tr>
                            <tr class="table-active">
                                <th>Grand Total</th>
                                <th class="text-end">PHP <?php echo number_format($grandTotal, 2); ?></th>
                            </tr>
                        </table>
                    </div>
                </div>

                <?php if (!empty($ownerSuppliedItems)): ?>
                    <div class="mt-4">
                        <h6 class="mb-2">Owner's Supplied Materials</h6>
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Section</th>
                                    <th>Description</th>
                                    <th class="text-end">Qty</th>
                                    <th>Unit</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($ownerSuppliedItems as $ownerItem): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($ownerItem['section_name'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($ownerItem['item_name'] ?? '-'); ?></td>
                                        <td class="text-end"><?php echo number_format((float)($ownerItem['quantity'] ?? 0), 2); ?></td>
                                        <td><?php echo htmlspecialchars($ownerItem['unit_label'] ?? 'pcs'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <?php if (!empty($paymentTerms['phases'])): ?>
                    <div class="mt-4">
                        <h6 class="mb-2">Payment Phasing</h6>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Phase</th>
                                        <th>Percent</th>
                                        <th class="text-end">Amount (PHP)</th>
                                        <th>Condition</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($paymentTerms['phases'] as $phase): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars((string)($phase['label'] ?? 'Phase')); ?></td>
                                            <td><?php echo number_format((float)($phase['percent'] ?? 0), 2); ?>%</td>
                                            <td class="text-end"><?php echo number_format((float)($phase['amount'] ?? 0), 2); ?></td>
                                            <td><?php echo htmlspecialchars((string)($phase['note'] ?? '-')); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
                
                <?php if (!empty($quotation['notes'])): ?>
                    <div class="mt-3">
                        <h6>Notes</h6>
                        <p><?php echo nl2br(htmlspecialchars($quotation['notes'])); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>




