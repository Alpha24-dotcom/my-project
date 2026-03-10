<?php
/**
 * Service requests schema helpers
 */

function ensureServiceRequestsSchema(PDO $db): void {
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM service_requests LIKE 'address'");
        $stmt->execute();
        $addressCol = $stmt->fetch();
        if (!$addressCol) {
            $db->exec("ALTER TABLE service_requests ADD COLUMN address VARCHAR(255) DEFAULT NULL AFTER description");
        }

        $stmt = $db->prepare("SHOW COLUMNS FROM service_requests LIKE 'requester_name'");
        $stmt->execute();
        if (!$stmt->fetch()) {
            $db->exec("ALTER TABLE service_requests ADD COLUMN requester_name VARCHAR(100) DEFAULT NULL AFTER client_id");
        }

        $stmt = $db->prepare("SHOW COLUMNS FROM service_requests LIKE 'requester_email'");
        $stmt->execute();
        if (!$stmt->fetch()) {
            $db->exec("ALTER TABLE service_requests ADD COLUMN requester_email VARCHAR(120) DEFAULT NULL AFTER requester_name");
        }

        $stmt = $db->prepare("SHOW COLUMNS FROM service_requests LIKE 'requester_phone'");
        $stmt->execute();
        if (!$stmt->fetch()) {
            $db->exec("ALTER TABLE service_requests ADD COLUMN requester_phone VARCHAR(30) DEFAULT NULL AFTER requester_email");
        }

        $idStmt = $db->prepare("SHOW COLUMNS FROM service_requests LIKE 'id'");
        $idStmt->execute();
        $idCol = $idStmt->fetch();
        if (!$idCol) {
            return;
        }

        $indexStmt = $db->query("SHOW INDEX FROM service_requests WHERE Key_name = 'PRIMARY'");
        $hasPrimary = (bool)$indexStmt->fetch();
        if (!$hasPrimary) {
            $db->exec("ALTER TABLE service_requests ADD PRIMARY KEY (id)");
        }

        $extra = strtolower((string)($idCol['Extra'] ?? ''));
        if (strpos($extra, 'auto_increment') === false) {
            // Normalize legacy id=0 rows so AUTO_INCREMENT can take over.
            $maxStmt = $db->query("SELECT COALESCE(MAX(id), 0) AS max_id FROM service_requests");
            $maxId = (int)($maxStmt->fetch()['max_id'] ?? 0);
            if ($maxId <= 0) {
                $maxId = 1;
            } else {
                $maxId += 1;
            }
            $db->exec("UPDATE service_requests SET id = " . $maxId . " WHERE id = 0");
            $db->exec("ALTER TABLE service_requests MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
        }
    } catch (Throwable $e) {
        error_log('ensureServiceRequestsSchema error: ' . $e->getMessage());
    }
}

function ensureServiceRequestAttachmentsSchema(PDO $db): void {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS service_request_attachments (
                id INT(11) NOT NULL AUTO_INCREMENT,
                service_request_id INT(11) NOT NULL,
                client_id INT(11) DEFAULT NULL,
                original_name VARCHAR(255) NOT NULL,
                file_name VARCHAR(255) NOT NULL,
                file_path VARCHAR(500) NOT NULL,
                mime_type VARCHAR(100) DEFAULT NULL,
                file_size BIGINT(20) NOT NULL DEFAULT 0,
                uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_sra_request (service_request_id),
                KEY idx_sra_client (client_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        error_log('ensureServiceRequestAttachmentsSchema error: ' . $e->getMessage());
    }
}
