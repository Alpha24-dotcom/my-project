<?php
/**
 * Appointment invoice link schema helpers
 */

function ensureAppointmentInvoicesSchema(PDO $db): void {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS appointment_invoices (
                id INT(11) NOT NULL AUTO_INCREMENT,
                appointment_id INT(11) NOT NULL,
                invoice_id INT(11) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_ai_appointment (appointment_id),
                KEY idx_ai_invoice (invoice_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        error_log('ensureAppointmentInvoicesSchema create table failed: ' . $e->getMessage());
    }

    try {
        $idStmt = $db->prepare("SHOW COLUMNS FROM appointment_invoices LIKE 'id'");
        $idStmt->execute();
        $idCol = $idStmt->fetch(PDO::FETCH_ASSOC);
        if (!$idCol) {
            return;
        }

        $pkStmt = $db->query("SHOW INDEX FROM appointment_invoices WHERE Key_name = 'PRIMARY'");
        $hasPrimary = (bool)$pkStmt->fetch();
        if (!$hasPrimary) {
            $db->exec("ALTER TABLE appointment_invoices ADD PRIMARY KEY (id)");
        }

        $extra = strtolower((string)($idCol['Extra'] ?? ''));
        if (strpos($extra, 'auto_increment') === false) {
            $maxStmt = $db->query("SELECT COALESCE(MAX(id), 0) AS max_id FROM appointment_invoices");
            $maxId = (int)($maxStmt->fetch(PDO::FETCH_ASSOC)['max_id'] ?? 0);
            $next = $maxId <= 0 ? 1 : ($maxId + 1);
            $db->exec("UPDATE appointment_invoices SET id = " . $next . " WHERE id = 0");
            $db->exec("ALTER TABLE appointment_invoices MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
        }
    } catch (Throwable $e) {
        error_log('ensureAppointmentInvoicesSchema id/auto_increment failed: ' . $e->getMessage());
    }

    try {
        $stmt = $db->prepare("SHOW INDEX FROM appointment_invoices WHERE Key_name = 'idx_ai_appointment'");
        $stmt->execute();
        if (!$stmt->fetch()) {
            $db->exec("ALTER TABLE appointment_invoices ADD KEY idx_ai_appointment (appointment_id)");
        }
    } catch (Throwable $e) {
        // Ignore index creation failures on restrictive environments.
    }

    try {
        $stmt = $db->prepare("SHOW INDEX FROM appointment_invoices WHERE Key_name = 'idx_ai_invoice'");
        $stmt->execute();
        if (!$stmt->fetch()) {
            $db->exec("ALTER TABLE appointment_invoices ADD KEY idx_ai_invoice (invoice_id)");
        }
    } catch (Throwable $e) {
        // Ignore index creation failures on restrictive environments.
    }
}

