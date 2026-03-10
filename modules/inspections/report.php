<?php
require_once '../../config/config.php';
requireLogin();
require_once '../../modules/inspections/_schema.php';
require_once '../../modules/invoices/_schema.php';
require_once '../../modules/labor_materials/_schema.php';

$inspectorListUrl = appendPortalParam('list.php', 'inspector');

$roleId = (int)(getCurrentUserRoleId() ?? 0);
if ($roleId !== 4) {
    header('Location: ' . $inspectorListUrl);
    exit();
}

$db = (new Database())->getConnection();
ensureInspectionsSchema($db);
ensureInspectionReportingSchema($db);
ensureInvoicesProjectPhase($db);
ensureLaborMaterialsSchema($db);
$lmCol = getLaborMaterialsColumnMap($db);

$inspectionId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$currentUserId = (int)(getCurrentUserId() ?? 0);

$stmt = $db->prepare("
    SELECT
        i.*,
        c.name AS client_name,
        p.name AS project_name,
        COALESCE(u.full_name, u.username) AS inspector_name
    FROM inspections i
    LEFT JOIN clients c ON c.id = i.client_id
    LEFT JOIN projects p ON p.id = i.project_id
    LEFT JOIN users u ON u.id = i.inspector_id
    WHERE i.id = ?
    LIMIT 1
");
$stmt->execute([$inspectionId]);
$inspection = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$inspection) {
    $_SESSION['error_message'] = 'Inspection not found.';
    header('Location: ' . $inspectorListUrl);
    exit();
}

if ((int)($inspection['inspector_id'] ?? 0) !== $currentUserId) {
    header('Location: ' . $inspectorListUrl);
    exit();
}

$allowedBreakdownTypes = ['Labor', 'Materials'];
$allowedBreakdownResponsibilities = ['Company', 'Client'];
$breakdownSectionName = 'Inspection Breakdown #' . (int)$inspectionId;
$inspectionProjectId = (int)($inspection['project_id'] ?? 0);

$savedBreakdownRows = [];
$savedBreakdownTotals = [
    'labor' => 0.0,
    'materials' => 0.0,
    'grand' => 0.0,
];

if ($inspectionProjectId > 0) {
    try {
        $savedSql = "
            SELECT
                lm.`{$lmCol['pk']}` AS material_id,
                lm.`{$lmCol['name']}` AS item_name,
                lm.quantity,
                " . ($lmCol['has_unit_label'] ? "COALESCE(lm.unit_label, 'pcs')" : "'pcs'") . " AS unit_label,
                lm.`{$lmCol['unit']}` AS unit_price,
                lm.`{$lmCol['total']}` AS total_price,
                " . ($lmCol['has_item_type'] ? "COALESCE(lm.item_type, 'Materials')" : "'Materials'") . " AS item_type,
                " . ($lmCol['has_responsibility'] ? "COALESCE(lm.responsibility, 'Company')" : "'Company'") . " AS responsibility
            FROM labor_materials lm
            WHERE lm.project_id = ?
        ";

        $savedParams = [$inspectionProjectId];
        if ($lmCol['has_section_name']) {
            $savedSql .= " AND COALESCE(lm.section_name, '') = ? ";
            $savedParams[] = $breakdownSectionName;
        }

        $savedSql .= " ORDER BY "
            . ($lmCol['has_sort_order'] ? "lm.sort_order ASC, " : "")
            . "lm.`{$lmCol['pk']}` ASC";

        $savedStmt = $db->prepare($savedSql);
        $savedStmt->execute($savedParams);
        $savedBreakdownRows = $savedStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($savedBreakdownRows as $row) {
            $rowTotal = round((float)($row['total_price'] ?? 0), 2);
            if (($row['item_type'] ?? 'Materials') === 'Labor') {
                $savedBreakdownTotals['labor'] += $rowTotal;
            } else {
                $savedBreakdownTotals['materials'] += $rowTotal;
            }
            $savedBreakdownTotals['grand'] += $rowTotal;
        }
    } catch (Throwable $e) {
        $savedBreakdownRows = [];
    }
}

$breakdownFormRows = [];
$breakdownRowsForSave = [];
$breakdownTotals = [
    'labor' => 0.0,
    'materials' => 0.0,
    'grand' => 0.0,
];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $status = trim((string)($_POST['status'] ?? 'completed'));
    $problemDetails = trim((string)($_POST['problem_details'] ?? ''));
    $toolsRequired = trim((string)($_POST['tools_required'] ?? ''));
    $inspectionReport = trim((string)($_POST['inspection_report'] ?? ''));

    $allowedStatuses = ['completed', 'failed'];
    if (!in_array($status, $allowedStatuses, true)) {
        $errors[] = 'Invalid inspection result status.';
    }
    if ($problemDetails === '') {
        $errors[] = 'Please describe the real problem found during inspection.';
    }
    if ($toolsRequired === '') {
        $errors[] = 'Please provide the tools/materials needed.';
    }
    if ($inspectionProjectId <= 0 && $status === 'completed') {
        $errors[] = 'This inspection has no linked job order for saving a cost breakdown.';
    }

    $postedBreakdownNames = $_POST['breakdown_item_name'] ?? [];
    $postedBreakdownTypes = $_POST['breakdown_type'] ?? [];
    $postedBreakdownQty = $_POST['breakdown_qty'] ?? [];
    $postedBreakdownUnits = $_POST['breakdown_unit'] ?? [];
    $postedBreakdownUnitPrices = $_POST['breakdown_unit_price'] ?? [];
    $postedBreakdownResponsibilities = $_POST['breakdown_responsibility'] ?? [];

    if (!is_array($postedBreakdownNames)) $postedBreakdownNames = [];
    if (!is_array($postedBreakdownTypes)) $postedBreakdownTypes = [];
    if (!is_array($postedBreakdownQty)) $postedBreakdownQty = [];
    if (!is_array($postedBreakdownUnits)) $postedBreakdownUnits = [];
    if (!is_array($postedBreakdownUnitPrices)) $postedBreakdownUnitPrices = [];
    if (!is_array($postedBreakdownResponsibilities)) $postedBreakdownResponsibilities = [];

    $breakdownRowCount = max(
        count($postedBreakdownNames),
        count($postedBreakdownTypes),
        count($postedBreakdownQty),
        count($postedBreakdownUnits),
        count($postedBreakdownUnitPrices),
        count($postedBreakdownResponsibilities)
    );

    for ($rowIndex = 0; $rowIndex < $breakdownRowCount; $rowIndex++) {
        $rowNo = $rowIndex + 1;
        $itemName = trim((string)($postedBreakdownNames[$rowIndex] ?? ''));
        $itemTypeRaw = trim((string)($postedBreakdownTypes[$rowIndex] ?? 'Materials'));
        $qtyRaw = trim((string)($postedBreakdownQty[$rowIndex] ?? ''));
        $unitLabelRaw = trim((string)($postedBreakdownUnits[$rowIndex] ?? 'pcs'));
        $unitPriceRaw = trim((string)($postedBreakdownUnitPrices[$rowIndex] ?? ''));
        $responsibilityRaw = trim((string)($postedBreakdownResponsibilities[$rowIndex] ?? 'Company'));

        $itemType = in_array($itemTypeRaw, $allowedBreakdownTypes, true) ? $itemTypeRaw : 'Materials';
        $responsibility = in_array($responsibilityRaw, $allowedBreakdownResponsibilities, true) ? $responsibilityRaw : 'Company';
        $unitLabel = $unitLabelRaw !== '' ? $unitLabelRaw : 'pcs';

        $rowLooksEmpty = ($itemName === '' && $qtyRaw === '' && $unitPriceRaw === '');
        if ($rowLooksEmpty) {
            continue;
        }

        $rowErrors = [];
        if ($itemName === '') {
            $rowErrors[] = "Row $rowNo: Item name is required.";
        }
        if ($qtyRaw === '' || !is_numeric($qtyRaw) || (float)$qtyRaw <= 0) {
            $rowErrors[] = "Row $rowNo: Quantity must be greater than zero.";
        }
        if ($unitPriceRaw === '' || !is_numeric($unitPriceRaw) || (float)$unitPriceRaw < 0) {
            $rowErrors[] = "Row $rowNo: Unit price must be zero or higher.";
        }
        if (strlen($unitLabel) > 20) {
            $rowErrors[] = "Row $rowNo: Unit label must be 20 characters or less.";
        }

        $quantity = is_numeric($qtyRaw) ? round((float)$qtyRaw, 2) : 0.0;
        $unitPrice = is_numeric($unitPriceRaw) ? round((float)$unitPriceRaw, 2) : 0.0;
        $rowTotal = round($quantity * $unitPrice, 2);

        $breakdownFormRows[] = [
            'item_name' => $itemName,
            'item_type' => $itemType,
            'quantity' => $qtyRaw,
            'unit_label' => $unitLabel,
            'unit_price' => $unitPriceRaw,
            'responsibility' => $responsibility,
            'total_price' => $rowTotal,
        ];

        if (!empty($rowErrors)) {
            foreach ($rowErrors as $rowError) {
                $errors[] = $rowError;
            }
            continue;
        }

        $normalizedRow = [
            'item_name' => $itemName,
            'item_type' => $itemType,
            'quantity' => $quantity,
            'unit_label' => $unitLabel,
            'unit_price' => $unitPrice,
            'responsibility' => $responsibility,
            'total_price' => $rowTotal,
        ];
        $breakdownRowsForSave[] = $normalizedRow;

        if ($itemType === 'Labor') {
            $breakdownTotals['labor'] += $rowTotal;
        } else {
            $breakdownTotals['materials'] += $rowTotal;
        }
        $breakdownTotals['grand'] += $rowTotal;
    }

    if ($status === 'completed' && empty($breakdownRowsForSave)) {
        $errors[] = 'Add at least one item under Detailed Materials and Cost Breakdown.';
    }

    $attachmentPayload = [];
    if (!empty($_FILES['attachments']['name']) && is_array($_FILES['attachments']['name'])) {
        $allowedMimes = [
            'image/jpeg', 'image/png', 'image/webp', 'image/gif',
            'video/mp4', 'video/webm', 'video/quicktime'
        ];
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'webm', 'mov'];
        $maxSize = 25 * 1024 * 1024; // 25MB each
        $totalFiles = count($_FILES['attachments']['name']);

        for ($i = 0; $i < $totalFiles; $i++) {
            $err = (int)($_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($err !== UPLOAD_ERR_OK) {
                $errors[] = 'One of the uploaded files failed to upload.';
                continue;
            }

            $tmp = (string)($_FILES['attachments']['tmp_name'][$i] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp)) {
                $errors[] = 'One uploaded file is invalid.';
                continue;
            }

            $orig = (string)($_FILES['attachments']['name'][$i] ?? 'attachment');
            $size = (int)($_FILES['attachments']['size'][$i] ?? 0);
            $browserType = strtolower((string)($_FILES['attachments']['type'][$i] ?? ''));
            if ($size <= 0 || $size > $maxSize) {
                $errors[] = 'Each file must be between 1 byte and 25MB.';
                continue;
            }

            $mime = '';
            if (function_exists('mime_content_type')) {
                $detected = @mime_content_type($tmp);
                if (is_string($detected)) {
                    $mime = strtolower($detected);
                }
            }
            if ($mime === '' || $mime === 'application/octet-stream') {
                $mime = $browserType;
            }

            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            if (!in_array($mime, $allowedMimes, true) && !in_array($ext, $allowedExts, true)) {
                $errors[] = 'Only image/video files are allowed (JPG, PNG, WEBP, GIF, MP4, WEBM, MOV).';
                continue;
            }

            if ($ext === '') {
                if ($mime === 'video/webm') $ext = 'webm';
                elseif ($mime === 'video/quicktime') $ext = 'mov';
                elseif (strpos($mime, 'video/') === 0) $ext = 'mp4';
                elseif ($mime === 'image/png') $ext = 'png';
                elseif ($mime === 'image/webp') $ext = 'webp';
                elseif ($mime === 'image/gif') $ext = 'gif';
                else $ext = 'jpg';
            }

            $attachmentPayload[] = [
                'tmp' => $tmp,
                'orig' => $orig,
                'size' => $size,
                'mime' => $mime ?: null,
                'ext' => $ext,
            ];
        }
    }

    if (empty($errors)) {
        $relativeDir = 'uploads/inspections/' . date('Y/m') . '/';
        $absoluteDir = ROOT_PATH . $relativeDir;

        if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true) && !is_dir($absoluteDir)) {
            $errors[] = 'Failed to create upload directory for inspection attachments.';
        } else {
            $ownsTx = !$db->inTransaction();
            $movedFiles = [];
            $uploadedCount = 0;

            if ($ownsTx) {
                $db->beginTransaction();
            }

            try {
                $completedAt = $status === 'completed' ? date('Y-m-d H:i:s') : null;

                $upd = $db->prepare("
                    UPDATE inspections
                    SET status = ?,
                        problem_details = ?,
                        tools_required = ?,
                        inspection_report = ?,
                        report_submitted_at = NOW(),
                        reported_by = ?,
                        completed_at = ?,
                        updated_at = NOW()
                    WHERE id = ? AND inspector_id = ?
                ");
                $upd->execute([
                    $status,
                    $problemDetails,
                    $toolsRequired,
                    $inspectionReport !== '' ? $inspectionReport : null,
                    $currentUserId,
                    $completedAt,
                    $inspectionId,
                    $currentUserId,
                ]);

                if ($inspectionProjectId > 0) {
                    if ($lmCol['has_section_name']) {
                        $clearBreakdown = $db->prepare("
                            DELETE FROM labor_materials
                            WHERE project_id = ? AND COALESCE(section_name, '') = ?
                        ");
                        $clearBreakdown->execute([$inspectionProjectId, $breakdownSectionName]);
                    }

                    if (!empty($breakdownRowsForSave)) {
                        $insertColumns = ['project_id', $lmCol['name'], 'quantity', $lmCol['unit'], $lmCol['total']];
                        if ($lmCol['has_item_type']) {
                            $insertColumns[] = 'item_type';
                        }
                        if ($lmCol['has_responsibility']) {
                            $insertColumns[] = 'responsibility';
                        }
                        if ($lmCol['has_status']) {
                            $insertColumns[] = 'status';
                        }
                        if ($lmCol['has_section_name']) {
                            $insertColumns[] = 'section_name';
                        }
                        if ($lmCol['has_unit_label']) {
                            $insertColumns[] = 'unit_label';
                        }
                        if ($lmCol['has_sort_order']) {
                            $insertColumns[] = 'sort_order';
                        }
                        if ($lmCol['has_owner_supplied']) {
                            $insertColumns[] = 'is_owner_supplied';
                        }

                        $quotedColumns = array_map(static fn($column) => "`$column`", $insertColumns);
                        $insertPlaceholders = implode(', ', array_fill(0, count($insertColumns), '?'));
                        $insertBreakdownSql = "INSERT INTO labor_materials (" . implode(', ', $quotedColumns) . ") VALUES ($insertPlaceholders)";
                        $insertBreakdownStmt = $db->prepare($insertBreakdownSql);

                        foreach ($breakdownRowsForSave as $idx => $breakdownRow) {
                            $insertValues = [
                                $inspectionProjectId,
                                $breakdownRow['item_name'],
                                $breakdownRow['quantity'],
                                $breakdownRow['unit_price'],
                                $breakdownRow['total_price'],
                            ];
                            if ($lmCol['has_item_type']) {
                                $insertValues[] = $breakdownRow['item_type'];
                            }
                            if ($lmCol['has_responsibility']) {
                                $insertValues[] = $breakdownRow['responsibility'];
                            }
                            if ($lmCol['has_status']) {
                                $insertValues[] = 'Ordered';
                            }
                            if ($lmCol['has_section_name']) {
                                $insertValues[] = $breakdownSectionName;
                            }
                            if ($lmCol['has_unit_label']) {
                                $insertValues[] = $breakdownRow['unit_label'];
                            }
                            if ($lmCol['has_sort_order']) {
                                $insertValues[] = $idx + 1;
                            }
                            if ($lmCol['has_owner_supplied']) {
                                $insertValues[] = $breakdownRow['responsibility'] === 'Client' ? 1 : 0;
                            }

                            $insertBreakdownStmt->execute($insertValues);
                        }
                    }
                }

                if (!empty($attachmentPayload)) {
                    $ins = $db->prepare("
                        INSERT INTO file_attachments
                        (entity_type, entity_id, uploaded_by_type, uploaded_by_id, original_name, file_name, file_path, mime_type, file_size, is_public, created_at)
                        VALUES ('inspection', ?, 'staff', ?, ?, ?, ?, ?, ?, 0, NOW())
                    ");

                    foreach ($attachmentPayload as $file) {
                        try {
                            $randPart = bin2hex(random_bytes(4));
                        } catch (Throwable $e) {
                            $randPart = substr(md5(uniqid((string)$inspectionId, true)), 0, 8);
                        }
                        $safeName = 'insp_' . $inspectionId . '_' . date('YmdHis') . '_' . $randPart . '.' . $file['ext'];
                        $fullPath = $absoluteDir . $safeName;
                        $relativePath = $relativeDir . $safeName;

                        if (!move_uploaded_file($file['tmp'], $fullPath)) {
                            throw new RuntimeException('Failed to save one of the uploaded files.');
                        }
                        $movedFiles[] = $fullPath;

                        $ins->execute([
                            $inspectionId,
                            $currentUserId,
                            $file['orig'],
                            $safeName,
                            $relativePath,
                            $file['mime'],
                            (int)$file['size'],
                        ]);
                        $uploadedCount++;
                    }
                }

                // Apply fixed inspection report fee (PHP 500) to client billing once per inspection.
                $clientIdForFee = (int)($inspection['client_id'] ?? 0);
                $projectIdForFee = (int)($inspection['project_id'] ?? 0);
                $inspectionFee = 500.00;
                $feeDescription = 'Inspection report fee (Inspection #' . $inspectionId . ')';
                $feeWasAdded = false;
                $feeInvoiceId = 0;

                if ($clientIdForFee > 0) {
                    $existingFeeStmt = $db->prepare("
                        SELECT ii.invoice_id
                        FROM invoice_items ii
                        INNER JOIN invoices inv ON inv.id = ii.invoice_id
                        WHERE inv.client_id = ? AND ii.description = ?
                        ORDER BY ii.id DESC
                        LIMIT 1
                    ");
                    $existingFeeStmt->execute([$clientIdForFee, $feeDescription]);
                    $feeInvoiceId = (int)($existingFeeStmt->fetchColumn() ?: 0);

                    $hasProjectColumn = false;
                    try {
                        $colStmt = $db->query("SHOW COLUMNS FROM invoices LIKE 'project_id'");
                        $hasProjectColumn = $colStmt ? (bool)$colStmt->fetch() : false;
                    } catch (Throwable $e) {
                        $hasProjectColumn = false;
                    }

                    if ($feeInvoiceId <= 0) {
                        if ($projectIdForFee > 0 && $hasProjectColumn) {
                            $findInvoice = $db->prepare("
                                SELECT id
                                FROM invoices
                                WHERE client_id = ? AND project_id = ? AND status IN ('unpaid', 'partial')
                                ORDER BY invoice_date DESC, id DESC
                                LIMIT 1
                            ");
                            $findInvoice->execute([$clientIdForFee, $projectIdForFee]);
                            $feeInvoiceId = (int)($findInvoice->fetchColumn() ?: 0);
                        }

                        if ($feeInvoiceId <= 0) {
                            $findInvoice = $db->prepare("
                                SELECT id
                                FROM invoices
                                WHERE client_id = ? AND status IN ('unpaid', 'partial')
                                ORDER BY invoice_date DESC, id DESC
                                LIMIT 1
                            ");
                            $findInvoice->execute([$clientIdForFee]);
                            $feeInvoiceId = (int)($findInvoice->fetchColumn() ?: 0);
                        }

                        if ($feeInvoiceId <= 0) {
                            if ($projectIdForFee > 0 && $hasProjectColumn) {
                                $createInvoice = $db->prepare("
                                    INSERT INTO invoices (client_id, project_id, invoice_date, due_date, total_amount, status, description, created_at)
                                    VALUES (?, ?, ?, ?, 0.00, 'unpaid', ?, NOW())
                                ");
                                $createInvoice->execute([
                                    $clientIdForFee,
                                    $projectIdForFee,
                                    date('Y-m-d'),
                                    date('Y-m-d', strtotime('+7 days')),
                                    'Auto-generated from inspection report #' . $inspectionId,
                                ]);
                            } else {
                                $createInvoice = $db->prepare("
                                    INSERT INTO invoices (client_id, invoice_date, due_date, total_amount, status, description, created_at)
                                    VALUES (?, ?, ?, 0.00, 'unpaid', ?, NOW())
                                ");
                                $createInvoice->execute([
                                    $clientIdForFee,
                                    date('Y-m-d'),
                                    date('Y-m-d', strtotime('+7 days')),
                                    'Auto-generated from inspection report #' . $inspectionId,
                                ]);
                            }
                            $feeInvoiceId = (int)$db->lastInsertId();
                        }

                        if ($feeInvoiceId > 0) {
                            $insertFeeItem = $db->prepare("
                                INSERT INTO invoice_items (invoice_id, service_id, description, quantity, unit_price, total_price, created_at)
                                VALUES (?, NULL, ?, 1.00, ?, ?, NOW())
                            ");
                            $insertFeeItem->execute([$feeInvoiceId, $feeDescription, $inspectionFee, $inspectionFee]);
                            $feeWasAdded = true;
                        }
                    }

                    if ($feeInvoiceId > 0) {
                        $sumItems = $db->prepare("SELECT COALESCE(SUM(total_price), 0) FROM invoice_items WHERE invoice_id = ?");
                        $sumItems->execute([$feeInvoiceId]);
                        $invoiceTotal = (float)($sumItems->fetchColumn() ?? 0);

                        $updInvoiceTotal = $db->prepare("UPDATE invoices SET total_amount = ?, updated_at = NOW() WHERE id = ?");
                        $updInvoiceTotal->execute([$invoiceTotal, $feeInvoiceId]);
                        recalculateInvoiceStatus($db, $feeInvoiceId);

                        if ($feeWasAdded) {
                            notifyClientDocumentDelivery(
                                $db,
                                $clientIdForFee,
                                'Inspection Fee Added',
                                'A fixed inspection report fee of PHP 500.00 was added to your invoice #' . $feeInvoiceId . '.',
                                'invoice',
                                'invoices',
                                $feeInvoiceId
                            );
                        }
                    }
                }

                if ($ownsTx) {
                    $db->commit();
                }

                $actorName = trim((string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Staff'));
                $notifTitle = 'Inspection Report Submitted';
                $notifMsg = "Inspection #$inspectionId report was submitted by $actorName.";
                notifyRoles($db, [1, 3], $notifTitle, $notifMsg, 'inspection_report', 'inspections', $inspectionId);

                logAudit('update', "Submitted inspection report for inspection #$inspectionId", 'inspections', $inspectionId);

                $breakdownStatusMessage = !empty($breakdownRowsForSave)
                    ? ' Detailed breakdown saved: ' . count($breakdownRowsForSave) . ' item(s), total PHP ' . number_format((float)$breakdownTotals['grand'], 2) . '.'
                    : ' No detailed breakdown items were saved.';
                $feeStatusMessage = $feeWasAdded
                    ? ' Fixed fee of PHP 500.00 has been billed to the client.'
                    : ' Fixed fee record is already present for this inspection.';
                if ($uploadedCount > 0) {
                    $_SESSION['success_message'] = "Inspection report submitted successfully with $uploadedCount attachment(s)." . $breakdownStatusMessage . $feeStatusMessage;
                } else {
                    $_SESSION['success_message'] = 'Inspection report submitted successfully.' . $breakdownStatusMessage . $feeStatusMessage;
                }
                header('Location: ' . $inspectorListUrl);
                exit();
            } catch (Throwable $e) {
                if ($ownsTx && $db->inTransaction()) {
                    $db->rollBack();
                }
                foreach ($movedFiles as $filePath) {
                    if (is_file($filePath)) {
                        @unlink($filePath);
                    }
                }
                error_log(
                    'Inspection report submit failed'
                    . ' (inspection_id=' . (int)$inspectionId
                    . ', inspector_id=' . (int)$currentUserId
                    . '): ' . $e->getMessage()
                );
                $errors[] = 'Failed to submit inspection report. Please try again.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    foreach ($savedBreakdownRows as $savedRow) {
        $breakdownFormRows[] = [
            'item_name' => (string)($savedRow['item_name'] ?? ''),
            'item_type' => (string)($savedRow['item_type'] ?? 'Materials'),
            'quantity' => (string)($savedRow['quantity'] ?? '1'),
            'unit_label' => (string)($savedRow['unit_label'] ?? 'pcs'),
            'unit_price' => (string)($savedRow['unit_price'] ?? '0'),
            'responsibility' => (string)($savedRow['responsibility'] ?? 'Company'),
            'total_price' => round((float)($savedRow['total_price'] ?? 0), 2),
        ];
    }

    $breakdownTotals = $savedBreakdownTotals;
}

if (empty($breakdownFormRows)) {
    $breakdownFormRows[] = [
        'item_name' => '',
        'item_type' => 'Materials',
        'quantity' => '',
        'unit_label' => 'pcs',
        'unit_price' => '',
        'responsibility' => 'Company',
        'total_price' => 0,
    ];
}

$attachmentRows = [];
try {
    $attStmt = $db->prepare("
        SELECT id, original_name, file_path, mime_type, file_size, created_at
        FROM file_attachments
        WHERE entity_type = 'inspection' AND entity_id = ?
        ORDER BY id DESC
    ");
    $attStmt->execute([$inspectionId]);
    $attachmentRows = $attStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $attachmentRows = [];
}

$page_title = 'Submit Inspection Report';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-lg-8">
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0">Inspection Report Form</h5>
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    <i class="fas fa-money-bill-wave me-1"></i>
                    Fixed inspection report fee: <strong>PHP 500.00</strong> per submitted inspection report.
                </div>
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $e): ?>
                                <li><?php echo htmlspecialchars($e); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data" action="<?php echo htmlspecialchars(appendPortalParam('report.php?id=' . (int)$inspectionId, 'inspector')); ?>">
                    <input type="hidden" name="portal" value="inspector">
                    <div class="mb-3">
                        <label class="form-label">Inspection Result</label>
                        <select name="status" class="form-select" required>
                            <?php
                                $currentStatus = (string)($_POST['status'] ?? $inspection['status'] ?? 'completed');
                            ?>
                            <option value="completed" <?php echo $currentStatus === 'completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="failed" <?php echo $currentStatus === 'failed' ? 'selected' : ''; ?>>Failed</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Real Problem Found <span class="text-danger">*</span></label>
                        <textarea name="problem_details" class="form-control" rows="4" required><?php echo htmlspecialchars((string)($_POST['problem_details'] ?? $inspection['problem_details'] ?? '')); ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Tools / Materials Needed <span class="text-danger">*</span></label>
                        <textarea name="tools_required" class="form-control" rows="3" required><?php echo htmlspecialchars((string)($_POST['tools_required'] ?? $inspection['tools_required'] ?? '')); ?></textarea>
                        <div class="form-text">Use this as a quick summary. Add itemized costs below.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Detailed Materials and Cost Breakdown
                            <?php if (($currentStatus ?? 'completed') === 'completed'): ?>
                                <span class="text-danger">*</span>
                            <?php endif; ?>
                        </label>
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle" id="breakdownTable">
                                <thead class="table-light">
                                    <tr>
                                        <th style="min-width: 200px;">Item</th>
                                        <th style="min-width: 110px;">Type</th>
                                        <th style="min-width: 100px;" class="text-end">Qty</th>
                                        <th style="min-width: 80px;">Unit</th>
                                        <th style="min-width: 130px;" class="text-end">Unit Price</th>
                                        <th style="min-width: 120px;" class="text-end">Line Total</th>
                                        <th style="min-width: 130px;">Billing</th>
                                        <th style="width: 60px;"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($breakdownFormRows as $row): ?>
                                        <?php
                                            $rowType = in_array((string)($row['item_type'] ?? 'Materials'), $allowedBreakdownTypes, true)
                                                ? (string)$row['item_type']
                                                : 'Materials';
                                            $rowResponsibility = in_array((string)($row['responsibility'] ?? 'Company'), $allowedBreakdownResponsibilities, true)
                                                ? (string)$row['responsibility']
                                                : 'Company';
                                            $rowTotal = round((float)($row['total_price'] ?? 0), 2);
                                        ?>
                                        <tr class="breakdown-row">
                                            <td>
                                                <input type="text" name="breakdown_item_name[]" class="form-control breakdown-item-name" value="<?php echo htmlspecialchars((string)($row['item_name'] ?? '')); ?>" placeholder="Item description">
                                            </td>
                                            <td>
                                                <select name="breakdown_type[]" class="form-select breakdown-type">
                                                    <?php foreach ($allowedBreakdownTypes as $typeOption): ?>
                                                        <option value="<?php echo $typeOption; ?>" <?php echo $rowType === $typeOption ? 'selected' : ''; ?>><?php echo $typeOption; ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td>
                                                <input type="number" name="breakdown_qty[]" class="form-control text-end breakdown-qty" step="0.01" min="0" value="<?php echo htmlspecialchars((string)($row['quantity'] ?? '')); ?>" placeholder="0.00">
                                            </td>
                                            <td>
                                                <input type="text" name="breakdown_unit[]" class="form-control breakdown-unit" maxlength="20" value="<?php echo htmlspecialchars((string)($row['unit_label'] ?? 'pcs')); ?>" placeholder="pcs">
                                            </td>
                                            <td>
                                                <input type="number" name="breakdown_unit_price[]" class="form-control text-end breakdown-unit-price" step="0.01" min="0" value="<?php echo htmlspecialchars((string)($row['unit_price'] ?? '')); ?>" placeholder="0.00">
                                            </td>
                                            <td class="text-end fw-semibold breakdown-line-total"><?php echo number_format($rowTotal, 2); ?></td>
                                            <td>
                                                <select name="breakdown_responsibility[]" class="form-select breakdown-responsibility">
                                                    <?php foreach ($allowedBreakdownResponsibilities as $respOption): ?>
                                                        <option value="<?php echo $respOption; ?>" <?php echo $rowResponsibility === $respOption ? 'selected' : ''; ?>>
                                                            <?php echo $respOption === 'Company' ? 'Billable' : 'Owner'; ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-sm btn-outline-danger breakdown-remove-row" title="Remove row">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="addBreakdownRow">
                            <i class="fas fa-plus"></i> Add Item
                        </button>

                        <div class="row g-2 mt-2">
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-1">Labor Total</label>
                                <input type="text" class="form-control text-end" id="breakdownLaborTotal" value="<?php echo number_format((float)$breakdownTotals['labor'], 2); ?>" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-1">Materials Total</label>
                                <input type="text" class="form-control text-end" id="breakdownMaterialsTotal" value="<?php echo number_format((float)$breakdownTotals['materials'], 2); ?>" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small text-muted mb-1">Grand Total</label>
                                <input type="text" class="form-control text-end fw-semibold" id="breakdownGrandTotal" value="<?php echo number_format((float)$breakdownTotals['grand'], 2); ?>" readonly>
                            </div>
                        </div>
                        <div class="form-text">For completed inspections, add at least one detailed item with quantity and unit price.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Additional Findings / Recommendations</label>
                        <textarea name="inspection_report" class="form-control" rows="4"><?php echo htmlspecialchars((string)($_POST['inspection_report'] ?? $inspection['inspection_report'] ?? '')); ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Upload Photo/Video Evidence</label>
                        <input type="file" name="attachments[]" class="form-control" multiple accept="image/*,video/*">
                        <div class="form-text">Accepted: JPG, PNG, WEBP, GIF, MP4, WEBM, MOV (max 25MB each).</div>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Submit to Admin</button>
                    <a href="<?php echo htmlspecialchars($inspectorListUrl); ?>" class="btn btn-secondary">Back</a>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header"><h6 class="mb-0">Assigned Inspection</h6></div>
            <div class="card-body">
                <p class="mb-1"><strong>#:</strong> <?php echo (int)$inspection['id']; ?></p>
                <p class="mb-1"><strong>Client:</strong> <?php echo htmlspecialchars($inspection['client_name'] ?? 'N/A'); ?></p>
                <p class="mb-1"><strong>Job Order:</strong> <?php echo htmlspecialchars($inspection['project_name'] ?? 'N/A'); ?></p>
                <p class="mb-1"><strong>Type:</strong> <?php echo htmlspecialchars($inspection['inspection_type'] ?? 'N/A'); ?></p>
                <p class="mb-0"><strong>Date:</strong> <?php echo !empty($inspection['inspection_date']) ? date('M d, Y', strtotime((string)$inspection['inspection_date'])) : 'N/A'; ?></p>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h6 class="mb-0">Current Cost Breakdown</h6></div>
            <div class="card-body">
                <?php if (empty($savedBreakdownRows)): ?>
                    <p class="text-muted mb-0">No saved itemized breakdown yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-2">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th class="text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($savedBreakdownRows as $savedRow): ?>
                                    <tr>
                                        <td>
                                            <?php echo htmlspecialchars((string)($savedRow['item_name'] ?? '')); ?>
                                            <div class="small text-muted">
                                                <?php echo htmlspecialchars((string)($savedRow['item_type'] ?? 'Materials')); ?>,
                                                Qty <?php echo number_format((float)($savedRow['quantity'] ?? 0), 2); ?> x
                                                <?php echo number_format((float)($savedRow['unit_price'] ?? 0), 2); ?>
                                            </div>
                                        </td>
                                        <td class="text-end"><?php echo number_format((float)($savedRow['total_price'] ?? 0), 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="small text-muted">
                        Labor: <strong><?php echo number_format((float)$savedBreakdownTotals['labor'], 2); ?></strong><br>
                        Materials: <strong><?php echo number_format((float)$savedBreakdownTotals['materials'], 2); ?></strong><br>
                        Grand Total: <strong><?php echo number_format((float)$savedBreakdownTotals['grand'], 2); ?></strong>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h6 class="mb-0">Existing Evidence</h6></div>
            <div class="card-body">
                <?php if (empty($attachmentRows)): ?>
                    <p class="text-muted mb-0">No uploaded evidence yet.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($attachmentRows as $att): ?>
                            <?php
                                $mime = strtolower((string)($att['mime_type'] ?? ''));
                                $isVideo = strpos($mime, 'video/') === 0;
                                $icon = $isVideo ? 'fa-video' : 'fa-image';
                                $path = trim((string)($att['file_path'] ?? ''));
                            ?>
                            <li class="list-group-item px-0">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <i class="fas <?php echo $icon; ?> me-1"></i>
                                        <a href="<?php echo BASE_URL . ltrim($path, '/\\'); ?>" target="_blank" rel="noopener">
                                            <?php echo htmlspecialchars($att['original_name'] ?? ('Attachment #' . (int)$att['id'])); ?>
                                        </a>
                                        <div class="small text-muted">
                                            <?php echo !empty($att['created_at']) ? date('M d, Y h:i A', strtotime((string)$att['created_at'])) : ''; ?>
                                        </div>
                                    </div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const table = document.getElementById('breakdownTable');
    const addBtn = document.getElementById('addBreakdownRow');
    const laborTotalEl = document.getElementById('breakdownLaborTotal');
    const materialsTotalEl = document.getElementById('breakdownMaterialsTotal');
    const grandTotalEl = document.getElementById('breakdownGrandTotal');

    if (!table || !addBtn || !laborTotalEl || !materialsTotalEl || !grandTotalEl) {
        return;
    }

    const toNumber = (value) => {
        const parsed = parseFloat(String(value || '').replace(/,/g, '').trim());
        return Number.isFinite(parsed) ? parsed : 0;
    };

    const toMoney = (value) => {
        return value.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    const makeRow = () => {
        const row = document.createElement('tr');
        row.className = 'breakdown-row';
        row.innerHTML = ''
            + '<td><input type="text" name="breakdown_item_name[]" class="form-control breakdown-item-name" placeholder="Item description"></td>'
            + '<td><select name="breakdown_type[]" class="form-select breakdown-type"><option value="Labor">Labor</option><option value="Materials" selected>Materials</option></select></td>'
            + '<td><input type="number" name="breakdown_qty[]" class="form-control text-end breakdown-qty" step="0.01" min="0" placeholder="0.00"></td>'
            + '<td><input type="text" name="breakdown_unit[]" class="form-control breakdown-unit" maxlength="20" value="pcs" placeholder="pcs"></td>'
            + '<td><input type="number" name="breakdown_unit_price[]" class="form-control text-end breakdown-unit-price" step="0.01" min="0" placeholder="0.00"></td>'
            + '<td class="text-end fw-semibold breakdown-line-total">0.00</td>'
            + '<td><select name="breakdown_responsibility[]" class="form-select breakdown-responsibility"><option value="Company" selected>Billable</option><option value="Client">Owner</option></select></td>'
            + '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger breakdown-remove-row" title="Remove row"><i class="fas fa-times"></i></button></td>';
        return row;
    };

    const recalcTotals = () => {
        let laborTotal = 0;
        let materialsTotal = 0;

        table.querySelectorAll('tbody tr.breakdown-row').forEach((row) => {
            const qtyInput = row.querySelector('.breakdown-qty');
            const unitPriceInput = row.querySelector('.breakdown-unit-price');
            const typeSelect = row.querySelector('.breakdown-type');
            const lineTotalCell = row.querySelector('.breakdown-line-total');

            const qty = toNumber(qtyInput ? qtyInput.value : 0);
            const unitPrice = toNumber(unitPriceInput ? unitPriceInput.value : 0);
            const lineTotal = Math.max(0, qty) * Math.max(0, unitPrice);

            if (lineTotalCell) {
                lineTotalCell.textContent = toMoney(lineTotal);
            }

            const type = typeSelect ? String(typeSelect.value || 'Materials') : 'Materials';
            if (type === 'Labor') {
                laborTotal += lineTotal;
            } else {
                materialsTotal += lineTotal;
            }
        });

        const grandTotal = laborTotal + materialsTotal;
        laborTotalEl.value = toMoney(laborTotal);
        materialsTotalEl.value = toMoney(materialsTotal);
        grandTotalEl.value = toMoney(grandTotal);
    };

    addBtn.addEventListener('click', function () {
        const tbody = table.querySelector('tbody');
        tbody.appendChild(makeRow());
        recalcTotals();
    });

    table.addEventListener('click', function (event) {
        const removeBtn = event.target.closest('.breakdown-remove-row');
        if (!removeBtn) {
            return;
        }
        const tbody = table.querySelector('tbody');
        const rows = tbody.querySelectorAll('tr.breakdown-row');
        const targetRow = removeBtn.closest('tr.breakdown-row');
        if (!targetRow) {
            return;
        }
        if (rows.length <= 1) {
            targetRow.querySelectorAll('input').forEach((input) => {
                if (input.classList.contains('breakdown-unit')) {
                    input.value = 'pcs';
                } else {
                    input.value = '';
                }
            });
            targetRow.querySelectorAll('select').forEach((select) => {
                if (select.classList.contains('breakdown-type')) {
                    select.value = 'Materials';
                } else if (select.classList.contains('breakdown-responsibility')) {
                    select.value = 'Company';
                }
            });
        } else {
            targetRow.remove();
        }
        recalcTotals();
    });

    table.addEventListener('input', recalcTotals);
    table.addEventListener('change', recalcTotals);
    recalcTotals();
});
</script>

<?php include '../../includes/footer.php'; ?>
