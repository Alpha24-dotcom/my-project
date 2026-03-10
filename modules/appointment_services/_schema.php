<?php
/**
 * Appointment services schema helpers
 */

function ensureAppointmentServicesSchema(PDO $db): void {
    try {
        $idStmt = $db->prepare("SHOW COLUMNS FROM appointment_services LIKE 'id'");
        $idStmt->execute();
        $idCol = $idStmt->fetch(PDO::FETCH_ASSOC);
        if (!$idCol) {
            return;
        }

        $pkStmt = $db->query("SHOW INDEX FROM appointment_services WHERE Key_name = 'PRIMARY'");
        $hasPrimary = (bool)$pkStmt->fetch();
        if (!$hasPrimary) {
            $db->exec("ALTER TABLE appointment_services ADD PRIMARY KEY (id)");
        }

        $extra = strtolower((string)($idCol['Extra'] ?? ''));
        if (strpos($extra, 'auto_increment') === false) {
            $maxStmt = $db->query("SELECT COALESCE(MAX(id), 0) AS max_id FROM appointment_services");
            $maxId = (int)($maxStmt->fetch(PDO::FETCH_ASSOC)['max_id'] ?? 0);
            $next = $maxId <= 0 ? 1 : ($maxId + 1);
            $db->exec("UPDATE appointment_services SET id = " . $next . " WHERE id = 0");
            $db->exec("ALTER TABLE appointment_services MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
        }
    } catch (Throwable $e) {
        error_log('ensureAppointmentServicesSchema failed: ' . $e->getMessage());
    }
}

