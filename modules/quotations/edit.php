<?php
require_once '../../config/config.php';
requireRoles([3]);

$_SESSION['error_message'] = 'Quotation editing is disabled. Update missing items/materials in Quotation Items instead.';
header('Location: ../quotation_items/list.php');
exit();

require_once '../../modules/quotations/_schema.php';
require_once '../../modules/invoices/_schema.php';
require_once '../../modules/labor_materials/_schema.php';

$page_title = 'Edit Quotation';
include '../../includes/header.php';

$db = (new Database())->getConnection();
if ($db instanceof PDO) {
    ensureQuotationsProjectUnique($db);
    ensureQuotationsPaymentTerms($db);
    ensureQuotationItemsSchema($db);
    ensureQuotationItemsCategorySchema($db);
    ensureQuotationsCostBreakdown($db);
    ensureInvoicesProjectPhase($db);
    ensureLaborMaterialsSchema($db);
    ensureTableArchivable($db, 'labor_materials');
}
$id = $_GET['id'] ?? 0;

$stmt = $db->prepare("SELECT * FROM quotations WHERE id = ?");
$stmt->execute([$id]);
$quotation = $stmt->fetch();

if (!$quotation) {
    $_SESSION['error_message'] = 'Quotation not found';
    header('Location: list.php');
    exit();
}

$stmt = $db->prepare("SELECT * FROM quotation_items WHERE quotation_id = ? ORDER BY id");
$stmt->execute([$id]);
$existing_items = $stmt->fetchAll();

$project = null;
$projectClientId = null;
if (!empty($quotation['project_id'])) {
    $stmt = $db->prepare("SELECT p.id, p.name, p.client_id, c.name AS client_name FROM projects p LEFT JOIN clients c ON p.client_id = c.id WHERE p.id = ? LIMIT 1");
    $stmt->execute([(int)$quotation['project_id']]);
    $project = $stmt->fetch();
    if ($project && isset($project['client_id'])) {
        $projectClientId = (int)$project['client_id'];
    }
}

$errors = [];

function buildQuotationPaymentTermsForEdit(float $total, string $planKey): array {
    $planKey = trim($planKey);
    if ($planKey === '' || $planKey === 'auto') {
        $planKey = ($total >= 100000.0) ? '30303010' : '5050';
    }

    if ($planKey === '30303010') {
        $phases = [
            ['label' => 'Downpayment', 'percent' => 30.0, 'note' => null],
            ['label' => 'Progress 1', 'percent' => 30.0, 'note' => null],
            ['label' => 'Progress 2', 'percent' => 30.0, 'note' => null],
            ['label' => 'Retention', 'percent' => 10.0, 'note' => 'Collect after completion if no problems/complaints are reported.'],
        ];
    } else {
        $phases = [
            ['label' => 'Downpayment', 'percent' => 50.0, 'note' => null],
            ['label' => 'Final', 'percent' => 50.0, 'note' => null],
        ];
        $planKey = '5050';
    }

    $amounts = [];
    $running = 0.0;
    for ($i = 0; $i < count($phases); $i++) {
        $p = (float)$phases[$i]['percent'];
        if ($i === count($phases) - 1) {
            $amt = round(max(0.0, $total - $running), 2);
        } else {
            $amt = round(($total * $p) / 100.0, 2);
            $running += $amt;
        }
        $amounts[] = $amt;
    }

    $terms = [
        'plan' => $planKey,
        'total' => round($total, 2),
        'currency' => 'PHP',
        'phases' => [],
    ];
    for ($i = 0; $i < count($phases); $i++) {
        $terms['phases'][] = [
            'label' => (string)$phases[$i]['label'],
            'percent' => (float)$phases[$i]['percent'],
            'amount' => (float)$amounts[$i],
            'note' => $phases[$i]['note'],
        ];
    }
    return $terms;
}

function normalizeQuotationItemCategoryForEdit(string $rawCategory): string {
    $value = strtolower(trim($rawCategory));
    if ($value === '') {
        return 'material';
    }

    if (
        $value === 'labor' ||
        $value === 'labour' ||
        strpos($value, 'labor') !== false ||
        strpos($value, 'labour') !== false ||
        strpos($value, 'service') !== false ||
        strpos($value, 'work') !== false
    ) {
        return 'labor';
    }

    if (
        $value === 'misc' ||
        $value === 'miscellaneous' ||
        strpos($value, 'misc') !== false ||
        strpos($value, 'other') !== false ||
        strpos($value, 'charge') !== false
    ) {
        return 'misc';
    }

    return 'material';
}

function inferQuotationItemCategoryForEdit(array $item): string {
    $explicit = (string)($item['category'] ?? ($item['item_category'] ?? ''));
    if (trim($explicit) !== '') {
        return normalizeQuotationItemCategoryForEdit($explicit);
    }

    $desc = strtolower(trim((string)($item['description'] ?? '')));
    if (strpos($desc, 'labor') !== false || strpos($desc, 'labour') !== false) {
        return 'labor';
    }
    if (strpos($desc, 'misc') !== false || strpos($desc, 'other') !== false || strpos($desc, 'charge') !== false) {
        return 'misc';
    }
    return 'material';
}

function buildQuotationCostSummaryForEdit(array $categoryTotals, array $input): array {
    $materials = (float)($categoryTotals['material'] ?? 0);
    $labor = (float)($categoryTotals['labor'] ?? 0);
    $misc = (float)($categoryTotals['misc'] ?? 0);
    $taxRate = (float)($input['tax_rate'] ?? 0);

    $materials = $materials < 0 ? 0 : $materials;
    $labor = $labor < 0 ? 0 : $labor;
    $misc = $misc < 0 ? 0 : $misc;
    $taxRate = $taxRate < 0 ? 0 : $taxRate;

    $subtotal = round($materials + $labor + $misc, 2);
    $taxAmount = round(($subtotal * $taxRate) / 100, 2);
    $grandTotal = round($subtotal + $taxAmount, 2);

    return [
        'materials_cost' => $materials,
        'labor_cost' => $labor,
        'miscellaneous_cost' => $misc,
        'subtotal_amount' => $subtotal,
        'tax_rate' => $taxRate,
        'tax_amount' => $taxAmount,
        'grand_total' => $grandTotal,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $client_id = $_POST['client_id'] ?? null;
    $project_id = $_POST['project_id'] ?? ($quotation['project_id'] ?? null);
    $status = $_POST['status'] ?? 'pending';
    $status = strtolower(trim((string)$status));
    $notes = trim($_POST['notes'] ?? '');
    $items = $_POST['items'] ?? [];
    $payment_plan = $_POST['payment_plan'] ?? 'auto';
    $import_lm_items = isset($_POST['import_lm_items']) ? 1 : 0;
    $generate_phase_invoices = 0;
    
    if (empty($client_id)) $errors[] = 'Client is required';
    if (!in_array($status, ['pending', 'rejected', 'approved'], true)) {
        $status = 'pending';
    }
    if ($status === 'approved') {
        $errors[] = 'Admin approval is required. Save quotation updates and let admin approve from the Quotations list.';
        $status = 'pending';
    }
    if (!is_array($items)) {
        $items = [];
    }

    // Project rules:
    // - If already linked to a project, project cannot be changed.
    // - If linking (legacy quotation), enforce one quotation per project and client consistency.
    $existingProjectId = $quotation['project_id'] ?? null;
    if (!empty($existingProjectId)) {
        if (!empty($project_id) && (int)$project_id !== (int)$existingProjectId) {
            $errors[] = 'Job order cannot be changed for an existing quotation';
        }
        if ($projectClientId) {
            $client_id = $projectClientId; // enforce consistency
        }
        $project_id = $existingProjectId;
    } else {
        // Optional linking: if provided, validate.
        if (!empty($project_id)) {
            if (!is_numeric($project_id)) {
                $errors[] = 'Invalid project selected';
            } else {
                $stmt = $db->prepare("SELECT p.id, p.client_id FROM projects p WHERE p.id = ? LIMIT 1");
                $stmt->execute([(int)$project_id]);
                $p = $stmt->fetch();
                if (!$p) {
                    $errors[] = 'Selected project not found';
                } else {
                    $pClientId = (int)($p['client_id'] ?? 0);
                    if ($pClientId > 0 && (int)$client_id !== $pClientId) {
                        $errors[] = 'Selected project does not belong to the selected client';
                    }

                    $stmt = $db->prepare("SELECT id FROM quotations WHERE project_id = ? AND id <> ? LIMIT 1");
                    $stmt->execute([(int)$project_id, (int)$id]);
                    if ($stmt->fetch()) {
                        $errors[] = 'A quotation for this project already exists';
                    }
                }
            }
        } else {
            $project_id = null;
        }
    }
    
    if (empty($errors)) {
        $finalItems = [];
        $itemsTotal = 0.0;
        $categoryTotals = ['material' => 0.0, 'labor' => 0.0, 'misc' => 0.0];
        foreach ($items as $item) {
            $description = trim((string)($item['description'] ?? ''));
            $category = normalizeQuotationItemCategoryForEdit((string)($item['category'] ?? 'material'));
            $qty = (float)($item['quantity'] ?? 0);
            $price = (float)($item['price'] ?? 0);
            if ($description === '' || $qty <= 0 || $price < 0) {
                continue;
            }
            $lineTotal = round($qty * $price, 2);
            $itemsTotal += $lineTotal;
            $categoryTotals[$category] += $lineTotal;
            $finalItems[] = [
                'description' => $description,
                'item_category' => $category,
                'quantity' => $qty,
                'unit_price' => $price,
                'total_price' => $lineTotal,
            ];
        }

        if ($import_lm_items && !empty($project_id)) {
            $lmStmt = $db->prepare("
                SELECT section_name, item_name, quantity, unit_price, unit_label, responsibility, is_owner_supplied
                FROM labor_materials
                WHERE project_id = ? AND COALESCE(is_archived, 0) = 0
                ORDER BY COALESCE(section_name, ''), COALESCE(sort_order, 0), material_id
            ");
            $lmStmt->execute([(int)$project_id]);
            $lmItems = $lmStmt->fetchAll();
            foreach ($lmItems as $lm) {
                $isOwnerSupplied = ((int)($lm['is_owner_supplied'] ?? 0) === 1) || ((string)($lm['responsibility'] ?? '') === 'Client');
                if ($isOwnerSupplied) {
                    continue;
                }

                $lmName = trim((string)($lm['item_name'] ?? ''));
                $lmQty = (float)($lm['quantity'] ?? 0);
                $lmPrice = (float)($lm['unit_price'] ?? 0);
                if ($lmName === '' || $lmQty <= 0 || $lmPrice < 0) {
                    continue;
                }

                $section = trim((string)($lm['section_name'] ?? ''));
                $unit = trim((string)($lm['unit_label'] ?? ''));
                $itemCategory = normalizeQuotationItemCategoryForEdit($section);
                $desc = ($section !== '' ? '[' . $section . '] ' : '') . $lmName;
                if ($unit !== '') {
                    $desc .= ' (' . $unit . ')';
                }

                $lineTotal = round($lmQty * $lmPrice, 2);
                $itemsTotal += $lineTotal;
                $categoryTotals[$itemCategory] += $lineTotal;
                $finalItems[] = [
                    'description' => $desc,
                    'item_category' => $itemCategory,
                    'quantity' => $lmQty,
                    'unit_price' => $lmPrice,
                    'total_price' => $lineTotal,
                ];
            }
        }

        if (empty($finalItems)) {
            $errors[] = 'Add at least one billable item (manual or Labor/Materials import).';
        }

        $costSummary = buildQuotationCostSummaryForEdit($categoryTotals, $_POST);
        if (($costSummary['tax_rate'] ?? 0) > 100) {
            $errors[] = 'Tax rate cannot exceed 100%.';
        }

        $total = (float)($costSummary['grand_total'] ?? 0);
        $terms = buildQuotationPaymentTermsForEdit((float)$total, (string)$payment_plan);
        $termsJson = json_encode($terms);
        if ($termsJson === false) {
            $errors[] = 'Failed to build payment terms.';
        }
    }

    if (empty($errors)) {
        $wasApproved = (($quotation['status'] ?? 'pending') === 'approved');
        $nowApproved = ($status === 'approved');
        
        $db->beginTransaction();
        try {
            $downPct = (float)($terms['phases'][0]['percent'] ?? 0.0);
            $downAmt = (float)($terms['phases'][0]['amount'] ?? 0.0);

            $stmt = $db->prepare("
                UPDATE quotations
                SET client_id = ?, project_id = ?, total_amount = ?, status = ?, notes = ?, payment_terms = ?, downpayment_percentage = ?, downpayment_amount = ?, labor_cost = ?, materials_cost = ?, additional_charges = ?, subtotal_amount = ?, tax_rate = ?, tax_amount = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([
                (int)$client_id,
                $project_id ? (int)$project_id : null,
                $total,
                $status,
                $notes,
                $termsJson,
                $downPct,
                $downAmt,
                (float)$costSummary['labor_cost'],
                (float)$costSummary['materials_cost'],
                (float)$costSummary['miscellaneous_cost'],
                (float)$costSummary['subtotal_amount'],
                (float)$costSummary['tax_rate'],
                (float)$costSummary['tax_amount'],
                (int)$id
            ]);
            
            $db->prepare("DELETE FROM quotation_items WHERE quotation_id = ?")->execute([$id]);
            
            $stmt = $db->prepare("INSERT INTO quotation_items (quotation_id, description, item_category, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?, ?)");
            foreach ($finalItems as $item) {
                $stmt->execute([$id, $item['description'], $item['item_category'], $item['quantity'], $item['unit_price'], $item['total_price']]);
            }

            // Optional: when quotation becomes approved, generate phase invoices once.
            if ($generate_phase_invoices && $nowApproved && !$wasApproved) {
                $stmt = $db->prepare("SELECT COUNT(*) AS cnt FROM invoices WHERE quotation_id = ?");
                $stmt->execute([(int)$id]);
                $existingInvoiceCount = (int)($stmt->fetch()['cnt'] ?? 0);

                if ($existingInvoiceCount <= 0) {
                    $invoiceDate = date('Y-m-d');
                    $dueDate = date('Y-m-d', strtotime('+7 days'));

                    $stmtIns = $db->prepare("
                        INSERT INTO invoices (client_id, project_id, quotation_id, invoice_date, due_date, total_amount, status, phase, description, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, 'unpaid', ?, ?, NOW())
                    ");

                    foreach (($terms['phases'] ?? []) as $phase) {
                        $phaseLabel = (string)($phase['label'] ?? 'Phase');
                        $phasePct = (float)($phase['percent'] ?? 0);
                        $phaseAmount = (float)($phase['amount'] ?? 0);
                        if ($phaseAmount <= 0) {
                            continue;
                        }
                        $phaseNote = trim((string)($phase['note'] ?? ''));
                        $desc = "Quotation #$id - $phaseLabel ({$phasePct}%)";
                        if ($phaseNote !== '') {
                            $desc .= " | " . $phaseNote;
                        }
                        $stmtIns->execute([(int)$client_id, $project_id ? (int)$project_id : null, (int)$id, $invoiceDate, $dueDate, $phaseAmount, $phaseLabel, $desc]);
                    }
                }
            }
            
            $db->commit();

            if ($nowApproved && !$wasApproved) {
                createNotification(
                    $db,
                    'client',
                    (int)$client_id,
                    'Quotation Ready',
                    "Your quotation #{$id} has been approved and forwarded to your Quotations module.",
                    'quotation',
                    'quotations',
                    (int)$id
                );
            }

            logAudit('update', "Updated quotation #$id", 'quotations', $id);
            $_SESSION['success_message'] = ($generate_phase_invoices && $nowApproved && !$wasApproved)
                ? 'Quotation updated and phase invoices generated successfully'
                : 'Quotation updated successfully';
            header('Location: list.php');
            exit();
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = 'Failed to update quotation: ' . $e->getMessage();
        }
    }
} else {
    $_POST = $quotation;
    $_POST['items'] = $existing_items;

    $existingPlan = 'auto';
    $rawTerms = trim((string)($quotation['payment_terms'] ?? ''));
    if ($rawTerms !== '') {
        $decoded = json_decode($rawTerms, true);
        if (is_array($decoded) && !empty($decoded['plan'])) {
            $existingPlan = (string)$decoded['plan'];
        }
    }
    $_POST['payment_plan'] = $existingPlan;
    $_POST['tax_rate'] = (string)($quotation['tax_rate'] ?? '0');
    $prefillStatus = strtolower((string)($_POST['status'] ?? 'pending'));
    if (!in_array($prefillStatus, ['pending', 'rejected'], true)) {
        $_POST['status'] = 'pending';
    }
}

if (!isset($_POST['items']) || !is_array($_POST['items']) || empty($_POST['items'])) {
    $_POST['items'] = [[
        'description' => '',
        'category' => 'material',
        'quantity' => '',
        'price' => ''
    ]];
}

foreach ($_POST['items'] as &$itemRow) {
    if (!isset($itemRow['price'])) {
        $itemRow['price'] = (string)($itemRow['unit_price'] ?? '');
    }
    if (!isset($itemRow['category'])) {
        $itemRow['category'] = inferQuotationItemCategoryForEdit(is_array($itemRow) ? $itemRow : []);
    } else {
        $itemRow['category'] = normalizeQuotationItemCategoryForEdit((string)$itemRow['category']);
    }
}
unset($itemRow);

$stmt = $db->query("SELECT id, name FROM clients ORDER BY name");
$clients = $stmt->fetchAll();

$available_projects = [];
if (empty($quotation['project_id'])) {
    // Only show projects that do not yet have a quotation.
    $stmt = $db->query("
        SELECT p.id, p.name, p.client_id, c.name AS client_name
        FROM projects p
        LEFT JOIN clients c ON p.client_id = c.id
        LEFT JOIN quotations q ON q.project_id = p.id
        WHERE q.id IS NULL
          AND p.status IN ('active','on_hold')
        ORDER BY p.created_at DESC, p.id DESC
    ");
    $available_projects = $stmt->fetchAll();
}
?>

<div class="row">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Edit Quotation</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                
                <form method="POST" id="quotationForm">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Client <span class="text-danger">*</span></label>
                            <?php if (!empty($quotation['project_id']) && $projectClientId): ?>
                                <input type="hidden" name="client_id" value="<?php echo (int)$projectClientId; ?>">
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($project['client_name'] ?? 'Client'); ?>" readonly>
                            <?php else: ?>
                                <select name="client_id" id="client_id" class="form-select" required>
                                    <option value="">Select Client</option>
                                    <?php foreach ($clients as $c): ?>
                                        <option value="<?php echo $c['id']; ?>" <?php echo ($_POST['client_id'] == $c['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="pending" <?php echo ($_POST['status'] == 'pending') ? 'selected' : ''; ?>>Pending</option>
                                <option value="rejected" <?php echo ($_POST['status'] == 'rejected') ? 'selected' : ''; ?>>Rejected</option>
                            </select>
                            <div class="form-text">Final approval is handled by Admin from the Quotations list.</div>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-12">
                            <label class="form-label">Job Order</label>
                            <?php if (!empty($quotation['project_id'])): ?>
                                <input type="hidden" name="project_id" value="<?php echo (int)$quotation['project_id']; ?>">
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars(($project['name'] ?? ('Job Order #' . (int)$quotation['project_id']))); ?>" readonly>
                            <?php else: ?>
                                <select name="project_id" id="project_id" class="form-select">
                                    <option value="">(Optional) Link to a Job Order</option>
                                    <?php foreach ($available_projects as $p): ?>
                                        <option
                                            value="<?php echo (int)$p['id']; ?>"
                                            data-client-id="<?php echo (int)$p['client_id']; ?>"
                                            <?php echo (string)($p['id']) === (string)($_POST['project_id'] ?? '') ? 'selected' : ''; ?>
                                        >
                                            <?php echo htmlspecialchars($p['name'] . '  |  ' . ($p['client_name'] ?? 'Client')); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">Only projects without an existing quotation are shown.</div>
                            <?php endif; ?>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" value="1" id="import_lm_items" name="import_lm_items" <?php echo !empty($_POST['import_lm_items']) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="import_lm_items">
                                    Import billable items from Labor & Materials of this project
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Payment Plan</label>
                            <select name="payment_plan" id="payment_plan" class="form-select">
                                <option value="auto" <?php echo (($_POST['payment_plan'] ?? 'auto') === 'auto') ? 'selected' : ''; ?>>Auto (>=100,000 = 30/30/30 + 10% retention, else 50/50)</option>
                                <option value="5050" <?php echo (($_POST['payment_plan'] ?? '') === '5050') ? 'selected' : ''; ?>>50% / 50%</option>
                                <option value="30303010" <?php echo (($_POST['payment_plan'] ?? '') === '30303010') ? 'selected' : ''; ?>>30% / 30% / 30% + 10% Retention</option>
                            </select>
                            <div class="form-text">Retention is collected after completion if no problems/complaints are reported.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Payment Breakdown (Preview)</label>
                            <div class="border rounded p-2 bg-light" id="payment_breakdown" style="min-height: 46px;"></div>
                        </div>
                    </div>

                    <div class="card border mb-3">
                        <div class="card-body">
                            <h6 class="mb-3">Cost Summary</h6>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">Tax Rate (%)</label>
                                    <input type="number" step="0.01" min="0" max="100" class="form-control" name="tax_rate" id="tax_rate" value="<?php echo htmlspecialchars($_POST['tax_rate'] ?? '0'); ?>">
                                </div>
                            </div>
                            <div class="small text-muted">
                                Subtotal: <strong id="summary-subtotal">PHP 0.00</strong>
                                &nbsp;|&nbsp; Tax: <strong id="summary-tax">PHP 0.00</strong>
                                &nbsp;|&nbsp; Grand Total: <strong id="summary-grand-total">PHP 0.00</strong>
                            </div>
                        </div>
                    </div>
                    
                    <h5 class="mt-4 mb-3">Items</h5>
                    <div id="itemsContainer">
                        <?php foreach ($_POST['items'] as $idx => $item): ?>
                            <div class="item-row mb-3 border p-3 rounded">
                                <div class="row">
                                    <div class="col-md-3 mb-2">
                                        <label class="form-label">Description</label>
                                        <input type="text" name="items[<?php echo $idx; ?>][description]" class="form-control" value="<?php echo htmlspecialchars($item['description'] ?? ''); ?>">
                                    </div>
                                    <div class="col-md-2 mb-2">
                                        <label class="form-label">Category</label>
                                        <select name="items[<?php echo $idx; ?>][category]" class="form-select item-category">
                                            <?php $itemCategory = strtolower((string)($item['category'] ?? 'material')); ?>
                                            <option value="material" <?php echo $itemCategory === 'material' ? 'selected' : ''; ?>>Material</option>
                                            <option value="labor" <?php echo $itemCategory === 'labor' ? 'selected' : ''; ?>>Labor</option>
                                            <option value="misc" <?php echo ($itemCategory === 'misc' || $itemCategory === 'miscellaneous') ? 'selected' : ''; ?>>Miscellaneous</option>
                                        </select>
                                    </div>
                                    <div class="col-md-2 mb-2">
                                        <label class="form-label">Quantity</label>
                                        <input type="number" name="items[<?php echo $idx; ?>][quantity]" class="form-control item-quantity" step="0.01" min="0" value="<?php echo htmlspecialchars((string)($item['quantity'] ?? '')); ?>">
                                    </div>
                                    <div class="col-md-2 mb-2">
                                        <label class="form-label">Unit Price</label>
                                        <input type="number" name="items[<?php echo $idx; ?>][price]" class="form-control item-price" step="0.01" min="0" value="<?php echo htmlspecialchars((string)($item['price'] ?? '')); ?>">
                                    </div>
                                    <div class="col-md-2 mb-2">
                                        <label class="form-label">Subtotal</label>
                                        <div class="form-control item-subtotal">PHP 0.00</div>
                                    </div>
                                    <div class="col-md-1 mb-2 d-flex align-items-end">
                                        <button type="button" class="btn btn-danger btn-sm remove-item"><i class="fas fa-trash"></i></button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="btn btn-secondary mb-3" id="addItem"><i class="fas fa-plus"></i> Add Item</button>
                    
                    <div class="row mb-3">
                        <div class="col-md-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" class="form-control" rows="3"><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6"></div>
                        <div class="col-md-6">
                            <div class="card bg-light">
                                <div class="card-body">
                                    <h5 class="mb-0">Grand Total: <span id="total-amount">PHP <?php echo number_format($quotation['total_amount'], 2); ?></span></h5>
                                    <input type="hidden" name="total" id="total" value="<?php echo $quotation['total_amount']; ?>">
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Quotation</button>
                        <a href="list.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
let itemCount = <?php echo count($_POST['items']); ?>;

function normalizeCategory(value) {
    const category = String(value || '').toLowerCase();
    if (category === 'labor') return 'labor';
    if (category === 'misc' || category === 'miscellaneous') return 'misc';
    return 'material';
}

function toMoney(value) {
    return 'PHP ' + value.toFixed(2);
}

function toNonNegativeNumber(value) {
    const parsed = parseFloat(value);
    if (!Number.isFinite(parsed) || parsed < 0) {
        return 0;
    }
    return parsed;
}

document.getElementById('addItem').addEventListener('click', function() {
    const container = document.getElementById('itemsContainer');
    const template = container.firstElementChild;
    if (!template) return;

    const newItem = template.cloneNode(true);
    newItem.querySelectorAll('input, select').forEach(field => {
        field.name = field.name.replace(/\[\d+\]/, '[' + itemCount + ']');
        if (field.classList.contains('item-category')) {
            field.value = 'material';
        } else {
            field.value = '';
        }
    });
    newItem.querySelector('.item-subtotal').textContent = toMoney(0);
    container.appendChild(newItem);
    itemCount++;
    attachItemListeners();
    recalculateTotals();
});

document.addEventListener('click', function(e) {
    if (e.target.closest('.remove-item')) {
        if (document.querySelectorAll('.item-row').length > 1) {
            e.target.closest('.item-row').remove();
            recalculateTotals();
        }
    }
});

function attachItemListeners() {
    document.querySelectorAll('.item-quantity, .item-price').forEach(input => {
        input.removeEventListener('input', recalculateTotals);
        input.addEventListener('input', recalculateTotals);
    });
    document.querySelectorAll('.item-category').forEach(select => {
        select.removeEventListener('change', recalculateTotals);
        select.addEventListener('change', recalculateTotals);
    });
}

function recalculateTotals() {
    const items = document.querySelectorAll('.item-row');
    const categoryTotals = { material: 0, labor: 0, misc: 0 };
    let subtotal = 0;

    items.forEach(item => {
        const qty = toNonNegativeNumber(item.querySelector('.item-quantity').value);
        const price = toNonNegativeNumber(item.querySelector('.item-price').value);
        const category = normalizeCategory(item.querySelector('.item-category').value);
        const lineSubtotal = qty * price;
        item.querySelector('.item-subtotal').textContent = toMoney(lineSubtotal);
        categoryTotals[category] += lineSubtotal;
        subtotal += lineSubtotal;
    });

    const materials = categoryTotals.material;
    const labor = categoryTotals.labor;
    const misc = categoryTotals.misc;
    const taxInput = document.getElementById('tax_rate');
    let taxRate = toNonNegativeNumber(taxInput ? taxInput.value : 0);
    if (taxRate > 100) {
        taxRate = 100;
        if (taxInput) taxInput.value = '100';
    }
    const taxAmount = (subtotal * taxRate) / 100;
    const grandTotal = subtotal + taxAmount;

    const materialsEl = document.getElementById('materials_cost_display');
    const laborEl = document.getElementById('labor_cost_display');
    const miscEl = document.getElementById('miscellaneous_cost_display');
    const subtotalEl = document.getElementById('summary-subtotal');
    const taxEl = document.getElementById('summary-tax');
    const grandEl = document.getElementById('summary-grand-total');
    const totalAmountEl = document.getElementById('total-amount');
    const totalInput = document.getElementById('total');

    if (materialsEl) materialsEl.value = toMoney(materials);
    if (laborEl) laborEl.value = toMoney(labor);
    if (miscEl) miscEl.value = toMoney(misc);
    if (subtotalEl) subtotalEl.textContent = toMoney(subtotal);
    if (taxEl) taxEl.textContent = toMoney(taxAmount);
    if (grandEl) grandEl.textContent = toMoney(grandTotal);
    if (totalAmountEl) totalAmountEl.textContent = toMoney(grandTotal);
    if (totalInput) totalInput.value = grandTotal.toFixed(2);

    renderPaymentBreakdown(grandTotal);
}

function buildPhases(total, planKey) {
    let plan = planKey || 'auto';
    const t = parseFloat(total || 0);
    if (plan === 'auto') {
        plan = (t >= 100000) ? '30303010' : '5050';
    }

    const phases = (plan === '30303010')
        ? [
            { label: 'Downpayment', percent: 30 },
            { label: 'Progress 1', percent: 30 },
            { label: 'Progress 2', percent: 30 },
            { label: 'Retention', percent: 10 },
        ]
        : [
            { label: 'Downpayment', percent: 50 },
            { label: 'Final', percent: 50 },
        ];

    let running = 0;
    return phases.map((p, idx) => {
        let amount;
        if (idx === phases.length - 1) {
            amount = Math.max(0, t - running);
        } else {
            amount = (t * p.percent) / 100;
            running += amount;
        }
        return { ...p, amount: Math.round(amount * 100) / 100 };
    });
}

function renderPaymentBreakdown(total) {
    const planSel = document.getElementById('payment_plan');
    const box = document.getElementById('payment_breakdown');
    if (!planSel || !box) return;

    const phases = buildPhases(total, planSel.value);
    box.textContent = phases
        .map(p => `${p.label}: ${p.percent}% (PHP ${p.amount.toFixed(2)})`)
        .join(' | ');
}

attachItemListeners();
const taxRateEl = document.getElementById('tax_rate');
if (taxRateEl) {
    taxRateEl.addEventListener('input', recalculateTotals);
}
document.getElementById('payment_plan').addEventListener('change', function() {
    renderPaymentBreakdown(parseFloat(document.getElementById('total').value || 0));
});
recalculateTotals();
</script>

<?php if (empty($quotation['project_id'])): ?>
<script>
(function() {
    const clientSel = document.getElementById('client_id');
    const projectSel = document.getElementById('project_id');
    if (!clientSel || !projectSel) return;

    function applyClientFilter() {
        const clientId = clientSel.value;
        const current = projectSel.value;
        let foundCurrent = false;

        Array.from(projectSel.options).forEach((opt, idx) => {
            if (idx === 0) return; // placeholder
            const optClientId = opt.getAttribute('data-client-id');
            const show = !clientId || optClientId === clientId;
            opt.hidden = !show;
            if (show && opt.value === current) foundCurrent = true;
        });

        if (current && !foundCurrent) {
            projectSel.value = '';
        }
    }

    clientSel.addEventListener('change', applyClientFilter);

    projectSel.addEventListener('change', function() {
        const opt = projectSel.options[projectSel.selectedIndex];
        const cid = opt ? opt.getAttribute('data-client-id') : '';
        if (cid) {
            clientSel.value = cid;
        }
        applyClientFilter();
    });

    applyClientFilter();
})();
</script>
<?php endif; ?>

<?php include '../../includes/footer.php'; ?>




