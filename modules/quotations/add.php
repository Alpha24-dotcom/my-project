<?php
require_once '../../config/config.php';
requireRoles([3]);

$db = (new Database())->getConnection();
require_once '../../modules/quotations/_schema.php';
require_once '../../modules/labor_materials/_schema.php';
require_once '../../modules/inspections/_schema.php';
if ($db instanceof PDO) {
    ensureQuotationsProjectUnique($db);
    ensureQuotationsPaymentTerms($db);
    ensureQuotationItemsSchema($db);
    ensureQuotationItemsCategorySchema($db);
    ensureQuotationsCostBreakdown($db);
    ensureLaborMaterialsSchema($db);
    ensureInspectionReportingSchema($db);
    ensureTableArchivable($db, 'labor_materials');
    ensureTableArchivable($db, 'inspections');
    ensureTableArchivable($db, 'quotations');
}

$errors = [];
$prefillProjectId = (isset($_GET['project_id']) && is_numeric($_GET['project_id'])) ? (int)$_GET['project_id'] : 0;
$prefillInspectionId = (isset($_GET['inspection_id']) && is_numeric($_GET['inspection_id'])) ? (int)$_GET['inspection_id'] : 0;
$prefillProject = null;
$prefillInspection = null;
$prefillClientId = 0;
$prefillNotes = '';

if ($prefillProjectId > 0) {
    try {
        $stmt = $db->prepare("
            SELECT p.id, p.name, p.client_id, c.name AS client_name, q.id AS quotation_id
            FROM projects p
            LEFT JOIN clients c ON c.id = p.client_id
            LEFT JOIN quotations q ON q.project_id = p.id AND COALESCE(q.is_archived, 0) = 0
            WHERE p.id = ?
            LIMIT 1
        ");
        $stmt->execute([$prefillProjectId]);
        $prefillProject = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($prefillProject) {
            $prefillClientId = (int)($prefillProject['client_id'] ?? 0);
            $existingQuotationId = (int)($prefillProject['quotation_id'] ?? 0);
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $existingQuotationId > 0) {
                $_SESSION['info_message'] = 'A final quotation already exists for this project. Add missing items/materials below.';
                header('Location: ' . appendPortalParam('../quotation_items/add.php?quotation_id=' . $existingQuotationId));
                exit();
            }
        } elseif ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $errors[] = 'Selected project for final quotation was not found.';
        }
    } catch (Throwable $e) {
        // Keep the manual create flow available even if prefill lookup fails.
    }
}

if ($prefillInspectionId > 0 || $prefillProjectId > 0) {
    try {
        if ($prefillInspectionId > 0) {
            $params = [$prefillInspectionId];
            $sql = "
                SELECT i.id, i.project_id, i.status, i.inspection_type, i.report_submitted_at, i.problem_details, i.tools_required, i.inspection_report,
                       COALESCE(u.full_name, u.username) AS inspector_name
                FROM inspections i
                LEFT JOIN users u ON u.id = i.inspector_id
                WHERE i.id = ?
                  AND i.report_submitted_at IS NOT NULL
                  AND COALESCE(i.is_archived, 0) = 0
            ";
            if ($prefillProjectId > 0) {
                $sql .= " AND i.project_id = ?";
                $params[] = $prefillProjectId;
            }
            $sql .= " LIMIT 1";
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $prefillInspection = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if (!$prefillInspection && $prefillProjectId > 0) {
            $stmt = $db->prepare("
                SELECT i.id, i.project_id, i.status, i.inspection_type, i.report_submitted_at, i.problem_details, i.tools_required, i.inspection_report,
                       COALESCE(u.full_name, u.username) AS inspector_name
                FROM inspections i
                LEFT JOIN users u ON u.id = i.inspector_id
                WHERE i.project_id = ?
                  AND i.report_submitted_at IS NOT NULL
                  AND COALESCE(i.is_archived, 0) = 0
                ORDER BY i.report_submitted_at DESC, i.id DESC
                LIMIT 1
            ");
            $stmt->execute([$prefillProjectId]);
            $prefillInspection = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        if ($prefillInspection && $_SERVER['REQUEST_METHOD'] !== 'POST') {
            $lines = [];
            $reportId = (int)($prefillInspection['id'] ?? 0);
            $submittedAt = trim((string)($prefillInspection['report_submitted_at'] ?? ''));
            $inspectorName = trim((string)($prefillInspection['inspector_name'] ?? ''));
            $inspectionType = trim((string)($prefillInspection['inspection_type'] ?? ''));
            $problemDetails = trim((string)($prefillInspection['problem_details'] ?? ''));
            $toolsRequired = trim((string)($prefillInspection['tools_required'] ?? ''));
            $inspectionReport = trim((string)($prefillInspection['inspection_report'] ?? ''));

            $headerLine = 'Based on Inspector Report #' . $reportId;
            if ($submittedAt !== '') {
                $headerLine .= ' submitted on ' . date('M d, Y h:i A', strtotime($submittedAt));
            }
            if ($inspectorName !== '') {
                $headerLine .= ' by ' . $inspectorName;
            }
            $lines[] = $headerLine . '.';

            if ($inspectionType !== '') {
                $lines[] = 'Inspection type: ' . $inspectionType;
            }
            if ($problemDetails !== '') {
                $lines[] = 'Problem found: ' . $problemDetails;
            }
            if ($toolsRequired !== '') {
                $lines[] = 'Required tools/materials: ' . $toolsRequired;
            }
            if ($inspectionReport !== '') {
                $lines[] = 'Additional findings: ' . $inspectionReport;
            }

            $prefillNotes = implode("\n", $lines);
        }
    } catch (Throwable $e) {
        $prefillInspection = null;
    }

    if ($prefillProjectId > 0 && !$prefillInspection && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $errors[] = 'This job order has no submitted inspector report yet. Submit inspection findings first.';
    }
}

function buildQuotationPaymentTerms(float $total, string $planKey): array {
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

function normalizeQuotationItemCategory(string $rawCategory): string {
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

function buildQuotationCostSummary(array $categoryTotals, array $input): array {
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

// Handle POST - MUST be before header include
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $client_id = $_POST['client_id'] ?? null;
    $project_id = $_POST['project_id'] ?? null;
    $status = 'pending';
    $notes = trim($_POST['notes'] ?? '');
    $items = $_POST['items'] ?? [];
    $payment_plan = $_POST['payment_plan'] ?? 'auto';
    $import_lm_items = isset($_POST['import_lm_items']) ? 1 : 0;
    
    if (empty($client_id)) $errors[] = 'Client is required';
    if (empty($project_id) || !is_numeric($project_id)) $errors[] = 'Job order is required';
    if (!is_array($items)) {
        $items = [];
    }
    
    if (empty($errors)) {
        // Enforce: one quotation per project, and project must belong to the selected client.
        $stmt = $db->prepare("SELECT p.id, p.client_id FROM projects p WHERE p.id = ? LIMIT 1");
        $stmt->execute([(int)$project_id]);
        $project = $stmt->fetch();
        if (!$project) {
            $errors[] = 'Selected project not found';
        } else {
            $projectClientId = (int)($project['client_id'] ?? 0);
            if ($projectClientId <= 0) {
                $errors[] = 'Selected project has no client';
            } else if ((int)$client_id !== $projectClientId) {
                // Keep data consistent even if the UI was bypassed.
                $errors[] = 'Selected project does not belong to the selected client';
            }

            $stmt = $db->prepare("SELECT id FROM quotations WHERE project_id = ? LIMIT 1");
            $stmt->execute([(int)$project_id]);
            if ($stmt->fetch()) {
                $errors[] = 'A quotation for this project already exists';
            }

            $inspectionCheck = $db->prepare("
                SELECT i.id
                FROM inspections i
                WHERE i.project_id = ?
                  AND i.report_submitted_at IS NOT NULL
                  AND COALESCE(i.is_archived, 0) = 0
                ORDER BY i.report_submitted_at DESC, i.id DESC
                LIMIT 1
            ");
            $inspectionCheck->execute([(int)$project_id]);
            if (!$inspectionCheck->fetch()) {
                $errors[] = 'Inspector report with detailed breakdown is required before creating a quotation.';
            }
        }
    }

    if (empty($errors)) {
        $finalItems = [];
        $itemsTotal = 0.0;
        $categoryTotals = ['material' => 0.0, 'labor' => 0.0, 'misc' => 0.0];
        foreach ($items as $item) {
            $description = trim((string)($item['description'] ?? ''));
            $category = normalizeQuotationItemCategory((string)($item['category'] ?? 'material'));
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
                $itemCategory = normalizeQuotationItemCategory($section);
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

        $costSummary = buildQuotationCostSummary($categoryTotals, $_POST);
        if (($costSummary['tax_rate'] ?? 0) > 100) {
            $errors[] = 'Tax rate cannot exceed 100%.';
        }

        $total = (float)($costSummary['grand_total'] ?? 0);
        $terms = buildQuotationPaymentTerms((float)$total, (string)$payment_plan);
        $termsJson = json_encode($terms);
        if ($termsJson === false) {
            $errors[] = 'Failed to build payment terms.';
        }

        if (empty($errors)) {
            $db->beginTransaction();
            try {
                $downPct = (float)($terms['phases'][0]['percent'] ?? 0.0);
                $downAmt = (float)($terms['phases'][0]['amount'] ?? 0.0);

                $stmt = $db->prepare("
                    INSERT INTO quotations
                        (client_id, project_id, total_amount, status, notes, payment_terms, downpayment_percentage, downpayment_amount, labor_cost, materials_cost, additional_charges, subtotal_amount, tax_rate, tax_amount, created_at)
                    VALUES
                        (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([
                    (int)$client_id,
                    (int)$project_id,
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
                ]);
                $quotation_id = $db->lastInsertId();
                
                $stmt = $db->prepare("INSERT INTO quotation_items (quotation_id, description, item_category, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?, ?)");
                foreach ($finalItems as $item) {
                    $stmt->execute([$quotation_id, $item['description'], $item['item_category'], $item['quantity'], $item['unit_price'], $item['total_price']]);
                }
                
                $db->commit();

                $quotationTitle = 'Quotation Submitted';
                $quotationMessage = "Quotation #{$quotation_id} has been prepared by HR and submitted for admin confirmation.";
                notifyClientDocumentDelivery(
                    $db,
                    (int)$client_id,
                    $quotationTitle,
                    $quotationMessage,
                    'quotation',
                    'quotations',
                    (int)$quotation_id
                );

                logAudit('create', "Created quotation #$quotation_id", 'quotations', $quotation_id);
                $_SESSION['success_message'] = 'Quotation created successfully';
                header('Location: list.php');
                exit();
            } catch (Exception $e) {
                $db->rollBack();
                $errors[] = 'Failed to create quotation: ' . $e->getMessage();
            }
        }
    }
}

$stmt = $db->query("SELECT id, name FROM clients ORDER BY name");
$clients = $stmt->fetchAll();

$projects = [];
try {
    if ($prefillProjectId > 0) {
        $stmt = $db->prepare("
            SELECT p.id, p.name, p.client_id, p.status, c.name AS client_name
            FROM projects p
            LEFT JOIN clients c ON p.client_id = c.id
            LEFT JOIN quotations q ON q.project_id = p.id AND COALESCE(q.is_archived, 0) = 0
            WHERE (
                    q.id IS NULL
                AND p.status IN ('active','on_hold','completed')
                AND EXISTS (
                    SELECT 1
                    FROM inspections i
                    WHERE i.project_id = p.id
                      AND i.report_submitted_at IS NOT NULL
                      AND COALESCE(i.is_archived, 0) = 0
                )
            )
               OR p.id = ?
            ORDER BY (p.id = ?) DESC, p.created_at DESC, p.id DESC
        ");
        $stmt->execute([$prefillProjectId, $prefillProjectId]);
        $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $db->query("
            SELECT p.id, p.name, p.client_id, p.status, c.name AS client_name
            FROM projects p
            LEFT JOIN clients c ON p.client_id = c.id
            LEFT JOIN quotations q ON q.project_id = p.id AND COALESCE(q.is_archived, 0) = 0
            WHERE q.id IS NULL
              AND p.status IN ('active','on_hold','completed')
              AND EXISTS (
                  SELECT 1
                  FROM inspections i
                  WHERE i.project_id = p.id
                    AND i.report_submitted_at IS NOT NULL
                    AND COALESCE(i.is_archived, 0) = 0
              )
            ORDER BY p.created_at DESC, p.id DESC
        ");
        $projects = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }
} catch (Throwable $e) {
    $projects = [];
}

$selectedClientId = (string)($_POST['client_id'] ?? ($prefillClientId > 0 ? $prefillClientId : ''));
$selectedProjectId = (string)($_POST['project_id'] ?? ($prefillProjectId > 0 ? $prefillProjectId : ''));
$notesValue = (string)($_POST['notes'] ?? $prefillNotes);

$page_title = 'Create Quotation';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-12">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Create Quotation</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>

                <?php if ($prefillInspection): ?>
                    <div class="alert alert-info">
                        <div class="fw-semibold mb-2">
                            <i class="fas fa-clipboard-check me-1"></i>
                            Building final quotation from Inspector Report #<?php echo (int)($prefillInspection['id'] ?? 0); ?>
                        </div>
                        <div class="small"><strong>Inspector:</strong> <?php echo htmlspecialchars((string)($prefillInspection['inspector_name'] ?? 'N/A')); ?></div>
                        <div class="small"><strong>Submitted:</strong> <?php echo !empty($prefillInspection['report_submitted_at']) ? date('M d, Y h:i A', strtotime((string)$prefillInspection['report_submitted_at'])) : '-'; ?></div>
                        <div class="small mt-2"><strong>Problem Found:</strong><br><?php echo nl2br(htmlspecialchars((string)($prefillInspection['problem_details'] ?? '-'))); ?></div>
                        <div class="small mt-2"><strong>Tools / Materials Needed:</strong><br><?php echo nl2br(htmlspecialchars((string)($prefillInspection['tools_required'] ?? '-'))); ?></div>
                        <?php if (trim((string)($prefillInspection['inspection_report'] ?? '')) !== ''): ?>
                            <div class="small mt-2"><strong>Additional Findings:</strong><br><?php echo nl2br(htmlspecialchars((string)$prefillInspection['inspection_report'])); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" id="quotationForm">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Client <span class="text-danger">*</span></label>
                            <select name="client_id" id="client_id" class="form-select" required>
                                <option value="">Select Client</option>
                                <?php foreach ($clients as $c): ?>
                                    <option value="<?php echo $c['id']; ?>" <?php echo (string)($c['id']) === $selectedClientId ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($c['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <input type="text" class="form-control" value="Pending Admin Confirmation" readonly>
                            <input type="hidden" name="status" value="pending">
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-12">
                            <label class="form-label">Job Order (Inspector Report Submitted) <span class="text-danger">*</span></label>
                            <select name="project_id" id="project_id" class="form-select" required>
                                <option value="">Select Job Order</option>
                                <?php foreach ($projects as $p): ?>
                                    <option
                                        value="<?php echo (int)$p['id']; ?>"
                                        data-client-id="<?php echo (int)$p['client_id']; ?>"
                                        <?php echo (string)($p['id']) === $selectedProjectId ? 'selected' : ''; ?>
                                    >
                                        <?php echo htmlspecialchars($p['name'] . '  |  ' . ($p['client_name'] ?? 'Client')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Only job orders with submitted inspector reports and no existing quotation are shown.</div>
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
                        <div class="item-row mb-3 border p-3 rounded">
                            <div class="row">
                                <div class="col-md-3 mb-2">
                                    <label class="form-label">Description</label>
                                    <input type="text" name="items[0][description]" class="form-control">
                                </div>
                                <div class="col-md-2 mb-2">
                                    <label class="form-label">Category</label>
                                    <select name="items[0][category]" class="form-select item-category">
                                        <option value="material">Material</option>
                                        <option value="labor">Labor</option>
                                        <option value="misc">Miscellaneous</option>
                                    </select>
                                </div>
                                <div class="col-md-2 mb-2">
                                    <label class="form-label">Quantity</label>
                                    <input type="number" name="items[0][quantity]" class="form-control item-quantity" step="0.01" min="0">
                                </div>
                                <div class="col-md-2 mb-2">
                                    <label class="form-label">Unit Price</label>
                                    <input type="number" name="items[0][price]" class="form-control item-price" step="0.01" min="0">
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
                    </div>
                    <button type="button" class="btn btn-secondary mb-3" id="addItem"><i class="fas fa-plus"></i> Add Item</button>
                    
                    <div class="row mb-3">
                        <div class="col-md-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" class="form-control" rows="3"><?php echo htmlspecialchars($notesValue); ?></textarea>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6"></div>
                        <div class="col-md-6">
                            <div class="card bg-light">
                                <div class="card-body">
                                    <h5 class="mb-0">Grand Total: <span id="total-amount">PHP 0.00</span></h5>
                                    <input type="hidden" name="total" id="total" value="0">
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-4">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Create Quotation</button>
                        <a href="list.php" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
let itemCount = document.querySelectorAll('#itemsContainer .item-row').length;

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

<script>
(function() {
    const clientSel = document.getElementById('client_id');
    const projectSel = document.getElementById('project_id');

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

    // On load, make sure selections are consistent.
    applyClientFilter();
})();
</script>

<?php include '../../includes/footer.php'; ?>
