<?php
/**
 * Receipts schema helpers
 */

function ensureReceiptsSchema(PDO $db): void {
    try {
        $idStmt = $db->prepare("SHOW COLUMNS FROM receipts LIKE 'receipt_id'");
        $idStmt->execute();
        $idCol = $idStmt->fetch(PDO::FETCH_ASSOC);
        if (!$idCol) {
            return;
        }

        $pkStmt = $db->query("SHOW INDEX FROM receipts WHERE Key_name = 'PRIMARY'");
        $hasPrimary = (bool)$pkStmt->fetch();
        if (!$hasPrimary) {
            $db->exec("ALTER TABLE receipts ADD PRIMARY KEY (receipt_id)");
        }

        $extra = strtolower((string)($idCol['Extra'] ?? ''));
        if (strpos($extra, 'auto_increment') === false) {
            $maxStmt = $db->query("SELECT COALESCE(MAX(receipt_id), 0) AS max_id FROM receipts");
            $maxId = (int)($maxStmt->fetch(PDO::FETCH_ASSOC)['max_id'] ?? 0);
            $next = $maxId <= 0 ? 1 : ($maxId + 1);
            $db->exec("UPDATE receipts SET receipt_id = " . $next . " WHERE receipt_id = 0");
            $db->exec("ALTER TABLE receipts MODIFY receipt_id INT(11) NOT NULL AUTO_INCREMENT");
        }
    } catch (Throwable $e) {
        error_log('ensureReceiptsSchema failed: ' . $e->getMessage());
    }
}

