<?php
/**
 * Quotations schema helpers
 */

function quotationHasColumn(PDO $db, string $column): bool {
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM quotations LIKE ?");
        $stmt->execute([$column]);
        return (bool)$stmt->fetch();
    } catch (Throwable $e) {
        return false;
    }
}

function ensureQuotationsIdSchema(PDO $db): void {
    try {
        $idStmt = $db->prepare("SHOW COLUMNS FROM quotations LIKE 'id'");
        $idStmt->execute();
        $idCol = $idStmt->fetch(PDO::FETCH_ASSOC);
        if (!$idCol) {
            return;
        }

        $pkStmt = $db->query("SHOW INDEX FROM quotations WHERE Key_name = 'PRIMARY'");
        $hasPrimary = (bool)$pkStmt->fetch();
        if (!$hasPrimary) {
            $db->exec("ALTER TABLE quotations ADD PRIMARY KEY (id)");
        }

        $extra = strtolower((string)($idCol['Extra'] ?? ''));
        if (strpos($extra, 'auto_increment') === false) {
            $maxStmt = $db->query("SELECT COALESCE(MAX(id), 0) AS max_id FROM quotations");
            $maxId = (int)($maxStmt->fetch(PDO::FETCH_ASSOC)['max_id'] ?? 0);
            $next = $maxId <= 0 ? 1 : ($maxId + 1);
            $db->exec("UPDATE quotations SET id = " . $next . " WHERE id = 0");
            $db->exec("ALTER TABLE quotations MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
        }
    } catch (Throwable $e) {
        error_log('ensureQuotationsIdSchema error: ' . $e->getMessage());
    }
}

/**
 * Ensure quotations has a nullable project_id column and a UNIQUE index so that
 * only one quotation can be created per project.
 *
 * Notes:
 * - MySQL allows multiple NULL values in a UNIQUE index, so legacy quotations
 *   without a project link will continue to work.
 * - If the DB user lacks privileges to ALTER, failures are logged and ignored.
 */
function ensureQuotationsProjectUnique(PDO $db): void {
    ensureQuotationsIdSchema($db);

    try {
        // Ensure project_id column exists
        $stmt = $db->prepare("SHOW COLUMNS FROM quotations LIKE 'project_id'");
        $stmt->execute();
        $col = $stmt->fetch();
        if (!$col) {
            $db->exec("ALTER TABLE quotations ADD COLUMN project_id INT(11) DEFAULT NULL AFTER updated_at");
            try {
                $db->exec("ALTER TABLE quotations ADD KEY idx_quotations_project (project_id)");
            } catch (Throwable $e) {
                // ignore
            }
        }

        // Ensure UNIQUE index exists (one quotation per project)
        $stmt = $db->prepare("SHOW INDEX FROM quotations WHERE Key_name = 'uq_quotations_project_id'");
        $stmt->execute();
        $idx = $stmt->fetch();
        if ($idx) {
            return;
        }

        try {
            $db->exec("ALTER TABLE quotations ADD UNIQUE KEY uq_quotations_project_id (project_id)");
        } catch (Throwable $e) {
            // If duplicates already exist, or privileges are missing, don't break the app.
            error_log('ensureQuotationsProjectUnique: unable to add unique index: ' . $e->getMessage());
        }
    } catch (Throwable $e) {
        error_log('ensureQuotationsProjectUnique error: ' . $e->getMessage());
    }
}

/**
 * Ensure quotations has a payment_terms column to store phase/retention terms as JSON.
 */
function ensureQuotationsPaymentTerms(PDO $db): void {
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM quotations LIKE 'payment_terms'");
        $stmt->execute();
        $col = $stmt->fetch();
        if ($col) return;

        $db->exec("ALTER TABLE quotations ADD COLUMN payment_terms TEXT DEFAULT NULL AFTER notes");
    } catch (Throwable $e) {
        error_log('ensureQuotationsPaymentTerms error: ' . $e->getMessage());
    }
}

/**
 * Ensure quotation_items.id is PRIMARY KEY + AUTO_INCREMENT.
 *
 * This prevents legacy schemas from repeatedly inserting id=0 and triggering:
 * SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '0' for key 'PRIMARY'
 */
function ensureQuotationItemsSchema(PDO $db): void {
    try {
        $idStmt = $db->prepare("SHOW COLUMNS FROM quotation_items LIKE 'id'");
        $idStmt->execute();
        $idCol = $idStmt->fetch();
        if (!$idCol) {
            return;
        }

        $pkStmt = $db->query("SHOW INDEX FROM quotation_items WHERE Key_name = 'PRIMARY'");
        $hasPrimary = (bool)$pkStmt->fetch();
        if (!$hasPrimary) {
            $db->exec("ALTER TABLE quotation_items ADD PRIMARY KEY (id)");
        }

        $extra = strtolower((string)($idCol['Extra'] ?? ''));
        if (strpos($extra, 'auto_increment') === false) {
            // Normalize a legacy single id=0 row before enabling AUTO_INCREMENT.
            $maxStmt = $db->query("SELECT COALESCE(MAX(id), 0) AS max_id FROM quotation_items");
            $maxId = (int)($maxStmt->fetch()['max_id'] ?? 0);
            $next = $maxId > 0 ? $maxId + 1 : 1;
            $db->exec("UPDATE quotation_items SET id = " . $next . " WHERE id = 0");
            $db->exec("ALTER TABLE quotation_items MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
        }
    } catch (Throwable $e) {
        error_log('ensureQuotationItemsSchema error: ' . $e->getMessage());
    }
}

/**
 * Ensure quotation_items has an item_category column for grouped cost summary.
 */
function ensureQuotationItemsCategorySchema(PDO $db): void {
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM quotation_items LIKE 'item_category'");
        $stmt->execute();
        $col = $stmt->fetch();
        if (!$col) {
            $db->exec("ALTER TABLE quotation_items ADD COLUMN item_category VARCHAR(20) NOT NULL DEFAULT 'material' AFTER description");
        }

        try {
            $db->exec("UPDATE quotation_items SET item_category = 'material' WHERE item_category IS NULL OR TRIM(item_category) = ''");
        } catch (Throwable $e) {
            // ignore backfill issues; defaults still protect new rows
        }
    } catch (Throwable $e) {
        error_log('ensureQuotationItemsCategorySchema error: ' . $e->getMessage());
    }
}

function quotationItemHasColumn(PDO $db, string $column): bool {
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM quotation_items LIKE ?");
        $stmt->execute([$column]);
        return (bool)$stmt->fetch();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Ensure quotations has BOQ summary columns for labor/material/tax breakdown.
 */
function ensureQuotationsCostBreakdown(PDO $db): void {
    try {
        if (!quotationHasColumn($db, 'labor_cost')) {
            $db->exec("ALTER TABLE quotations ADD COLUMN labor_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER project_id");
        }
    } catch (Throwable $e) {
        error_log('ensureQuotationsCostBreakdown labor_cost error: ' . $e->getMessage());
    }

    try {
        if (!quotationHasColumn($db, 'materials_cost')) {
            $db->exec("ALTER TABLE quotations ADD COLUMN materials_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER labor_cost");
        }
    } catch (Throwable $e) {
        error_log('ensureQuotationsCostBreakdown materials_cost error: ' . $e->getMessage());
    }

    try {
        if (!quotationHasColumn($db, 'additional_charges')) {
            $db->exec("ALTER TABLE quotations ADD COLUMN additional_charges DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER materials_cost");
        }
    } catch (Throwable $e) {
        error_log('ensureQuotationsCostBreakdown additional_charges error: ' . $e->getMessage());
    }

    try {
        if (!quotationHasColumn($db, 'subtotal_amount')) {
            $db->exec("ALTER TABLE quotations ADD COLUMN subtotal_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER additional_charges");
            $db->exec("UPDATE quotations SET subtotal_amount = COALESCE(labor_cost,0) + COALESCE(materials_cost,0) + COALESCE(additional_charges,0) WHERE subtotal_amount = 0");
        }
    } catch (Throwable $e) {
        error_log('ensureQuotationsCostBreakdown subtotal_amount error: ' . $e->getMessage());
    }

    try {
        if (!quotationHasColumn($db, 'tax_rate')) {
            $db->exec("ALTER TABLE quotations ADD COLUMN tax_rate DECIMAL(6,2) NOT NULL DEFAULT 0.00 AFTER subtotal_amount");
        }
    } catch (Throwable $e) {
        error_log('ensureQuotationsCostBreakdown tax_rate error: ' . $e->getMessage());
    }

    try {
        if (!quotationHasColumn($db, 'tax_amount')) {
            $db->exec("ALTER TABLE quotations ADD COLUMN tax_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER tax_rate");
            $db->exec("UPDATE quotations SET tax_amount = ROUND((COALESCE(subtotal_amount,0) * COALESCE(tax_rate,0)) / 100, 2) WHERE tax_amount = 0");
        }
    } catch (Throwable $e) {
        error_log('ensureQuotationsCostBreakdown tax_amount error: ' . $e->getMessage());
    }
}

/**
 * Recalculate quotation totals from quotation_items and persist summary fields.
 * Returns the computed summary for immediate UI messaging.
 */
function recalculateQuotationTotalsFromItems(PDO $db, int $quotationId): array {
    $quotationId = (int)$quotationId;
    $summary = [
        'materials_cost' => 0.0,
        'labor_cost' => 0.0,
        'miscellaneous_cost' => 0.0,
        'subtotal_amount' => 0.0,
        'tax_rate' => 0.0,
        'tax_amount' => 0.0,
        'grand_total' => 0.0,
    ];
    if ($quotationId <= 0) {
        return $summary;
    }

    try {
        ensureQuotationItemsSchema($db);
        ensureQuotationItemsCategorySchema($db);
        ensureQuotationsCostBreakdown($db);

        $hasCategory = quotationItemHasColumn($db, 'item_category');
        if ($hasCategory) {
            $sumStmt = $db->prepare("
                SELECT
                    COALESCE(SUM(CASE
                        WHEN LOWER(COALESCE(item_category, 'material')) IN ('labor', 'labour') THEN total_price
                        ELSE 0
                    END), 0) AS labor_total,
                    COALESCE(SUM(CASE
                        WHEN LOWER(COALESCE(item_category, 'material')) IN ('misc', 'miscellaneous', 'other', 'charge') THEN total_price
                        ELSE 0
                    END), 0) AS misc_total,
                    COALESCE(SUM(CASE
                        WHEN LOWER(COALESCE(item_category, 'material')) NOT IN ('labor', 'labour', 'misc', 'miscellaneous', 'other', 'charge') THEN total_price
                        ELSE 0
                    END), 0) AS material_total,
                    COALESCE(SUM(total_price), 0) AS subtotal_total
                FROM quotation_items
                WHERE quotation_id = ?
            ");
        } else {
            $sumStmt = $db->prepare("
                SELECT
                    0 AS labor_total,
                    0 AS misc_total,
                    COALESCE(SUM(total_price), 0) AS material_total,
                    COALESCE(SUM(total_price), 0) AS subtotal_total
                FROM quotation_items
                WHERE quotation_id = ?
            ");
        }
        $sumStmt->execute([$quotationId]);
        $row = $sumStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $materials = round((float)($row['material_total'] ?? 0), 2);
        $labor = round((float)($row['labor_total'] ?? 0), 2);
        $misc = round((float)($row['misc_total'] ?? 0), 2);
        $subtotal = round((float)($row['subtotal_total'] ?? 0), 2);

        $taxStmt = $db->prepare("SELECT COALESCE(tax_rate, 0) AS tax_rate FROM quotations WHERE id = ? LIMIT 1");
        $taxStmt->execute([$quotationId]);
        $taxRate = round((float)($taxStmt->fetchColumn() ?? 0), 2);
        if ($taxRate < 0) {
            $taxRate = 0.0;
        }

        $taxAmount = round(($subtotal * $taxRate) / 100, 2);
        $grandTotal = round($subtotal + $taxAmount, 2);

        $upd = $db->prepare("
            UPDATE quotations
            SET
                labor_cost = ?,
                materials_cost = ?,
                additional_charges = ?,
                subtotal_amount = ?,
                tax_amount = ?,
                total_amount = ?,
                updated_at = NOW()
            WHERE id = ?
        ");
        $upd->execute([$labor, $materials, $misc, $subtotal, $taxAmount, $grandTotal, $quotationId]);

        $summary = [
            'materials_cost' => $materials,
            'labor_cost' => $labor,
            'miscellaneous_cost' => $misc,
            'subtotal_amount' => $subtotal,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'grand_total' => $grandTotal,
        ];
    } catch (Throwable $e) {
        error_log('recalculateQuotationTotalsFromItems error: ' . $e->getMessage());
    }

    return $summary;
}
