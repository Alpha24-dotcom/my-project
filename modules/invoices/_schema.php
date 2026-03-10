<?php
/**
 * Invoices schema helpers
 */

/**
 * Ensure a table's id column is a primary auto-increment integer.
 * Also normalizes legacy id=0 rows before enabling AUTO_INCREMENT.
 */
function ensureTableIdAutoIncrement(PDO $db, string $table): void {
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return;
    }

    try {
        $idStmt = $db->prepare("SHOW COLUMNS FROM `$table` LIKE 'id'");
        $idStmt->execute();
        $idCol = $idStmt->fetch(PDO::FETCH_ASSOC);
        if (!$idCol) {
            return;
        }

        $pkStmt = $db->query("SHOW INDEX FROM `$table` WHERE Key_name = 'PRIMARY'");
        $hasPrimary = (bool)$pkStmt->fetch();
        if (!$hasPrimary) {
            $db->exec("ALTER TABLE `$table` ADD PRIMARY KEY (id)");
        }

        $extra = strtolower((string)($idCol['Extra'] ?? ''));
        if (strpos($extra, 'auto_increment') === false) {
            $maxStmt = $db->query("SELECT COALESCE(MAX(id), 0) AS max_id FROM `$table`");
            $maxId = (int)($maxStmt->fetch(PDO::FETCH_ASSOC)['max_id'] ?? 0);
            $next = $maxId <= 0 ? 1 : ($maxId + 1);
            $db->exec("UPDATE `$table` SET id = " . $next . " WHERE id = 0");
            $db->exec("ALTER TABLE `$table` MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
        }
    } catch (Throwable $e) {
        error_log('ensureTableIdAutoIncrement ' . $table . ' failed: ' . $e->getMessage());
    }
}

/**
 * Ensure invoices can be linked to projects/quotations and tagged by phase.
 *
 * This enables progress billing (phased invoices) per project.
 */
function ensureInvoicesProjectPhase(PDO $db): void {
    ensureTableIdAutoIncrement($db, 'invoices');
    ensureTableIdAutoIncrement($db, 'invoice_items');

    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM invoices LIKE 'project_id'");
        $stmt->execute();
        $hasProjectId = (bool)$stmt->fetch();

        if (!$hasProjectId) {
            $db->exec("ALTER TABLE invoices ADD COLUMN project_id INT(11) DEFAULT NULL AFTER client_id");
            try { $db->exec("ALTER TABLE invoices ADD KEY idx_invoices_project_id (project_id)"); } catch (Throwable $e) {}
            try {
                $db->exec("ALTER TABLE invoices
                    ADD CONSTRAINT fk_invoices_project
                    FOREIGN KEY (project_id) REFERENCES projects(id)
                    ON DELETE SET NULL ON UPDATE CASCADE");
            } catch (Throwable $e) {}
        }

        $stmt = $db->prepare("SHOW COLUMNS FROM invoices LIKE 'quotation_id'");
        $stmt->execute();
        $hasQuotationId = (bool)$stmt->fetch();
        if (!$hasQuotationId) {
            $db->exec("ALTER TABLE invoices ADD COLUMN quotation_id INT(11) DEFAULT NULL AFTER project_id");
            try { $db->exec("ALTER TABLE invoices ADD KEY idx_invoices_quotation_id (quotation_id)"); } catch (Throwable $e) {}
            try {
                $db->exec("ALTER TABLE invoices
                    ADD CONSTRAINT fk_invoices_quotation
                    FOREIGN KEY (quotation_id) REFERENCES quotations(id)
                    ON DELETE SET NULL ON UPDATE CASCADE");
            } catch (Throwable $e) {}
        }

        $stmt = $db->prepare("SHOW COLUMNS FROM invoices LIKE 'phase'");
        $stmt->execute();
        $hasPhase = (bool)$stmt->fetch();
        if (!$hasPhase) {
            $db->exec("ALTER TABLE invoices ADD COLUMN phase VARCHAR(30) DEFAULT NULL AFTER status");
            try { $db->exec("ALTER TABLE invoices ADD KEY idx_invoices_phase (phase)"); } catch (Throwable $e) {}
        }
    } catch (Throwable $e) {
        error_log('ensureInvoicesProjectPhase error: ' . $e->getMessage());
    }
}

/**
 * Recalculate an invoice's total amount from its invoice_items rows and persist it.
 */
function recalculateInvoiceTotalFromItems(PDO $db, int $invoiceId): float {
    $invoiceId = (int)$invoiceId;
    if ($invoiceId <= 0) {
        return 0.0;
    }

    $sumStmt = $db->prepare("SELECT COALESCE(SUM(total_price), 0) AS total FROM invoice_items WHERE invoice_id = ?");
    $sumStmt->execute([$invoiceId]);
    $total = round((float)($sumStmt->fetch()['total'] ?? 0), 2);

    $currentStmt = $db->prepare("SELECT total_amount FROM invoices WHERE id = ? LIMIT 1");
    $currentStmt->execute([$invoiceId]);
    $currentTotal = round((float)($currentStmt->fetch()['total_amount'] ?? 0), 2);

    if (abs($currentTotal - $total) > 0.00001) {
        $upd = $db->prepare("UPDATE invoices SET total_amount = ?, updated_at = NOW() WHERE id = ?");
        $upd->execute([$total, $invoiceId]);
    }

    return $total;
}
