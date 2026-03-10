<?php

function inspectionHasColumn(PDO $db, string $column): bool
{
    try {
        $stmt = $db->prepare("
            SELECT 1
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'inspections'
              AND COLUMN_NAME = ?
            LIMIT 1
        ");
        $stmt->execute([$column]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        $quoted = $db->quote($column);
        $stmt = $db->query("SHOW COLUMNS FROM inspections LIKE {$quoted}");
        return $stmt ? (bool)$stmt->fetch() : false;
    }
}

function ensureInspectionsSchema(PDO $db): void
{
    try {
        $idStmt = $db->prepare("SHOW COLUMNS FROM inspections LIKE 'id'");
        $idStmt->execute();
        $idCol = $idStmt->fetch(PDO::FETCH_ASSOC);

        if ($idCol) {
            $pkStmt = $db->query("SHOW INDEX FROM inspections WHERE Key_name = 'PRIMARY'");
            $hasPrimary = (bool)$pkStmt->fetch();
            if (!$hasPrimary) {
                $db->exec("ALTER TABLE inspections ADD PRIMARY KEY (id)");
            }

            $extra = strtolower((string)($idCol['Extra'] ?? ''));
            if (strpos($extra, 'auto_increment') === false) {
                // Normalize legacy id=0 rows before enabling AUTO_INCREMENT.
                $maxStmt = $db->query("SELECT COALESCE(MAX(id), 0) AS max_id FROM inspections");
                $maxId = (int)($maxStmt->fetch(PDO::FETCH_ASSOC)['max_id'] ?? 0);
                $next = $maxId <= 0 ? 1 : ($maxId + 1);
                $db->exec("UPDATE inspections SET id = " . $next . " WHERE id = 0");
                $db->exec("ALTER TABLE inspections MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
            }
        }
    } catch (Throwable $e) {
        error_log('ensureInspectionsSchema id/auto_increment failed: ' . $e->getMessage());
    }

    try {
        if (!inspectionHasColumn($db, 'appointment_id')) {
            $db->exec("ALTER TABLE inspections ADD COLUMN appointment_id INT(11) DEFAULT NULL AFTER updated_at");
        }
    } catch (Throwable $e) {
        error_log('ensureInspectionsSchema appointment_id failed: ' . $e->getMessage());
    }

    try {
        if (!inspectionHasColumn($db, 'inspector_id')) {
            $db->exec("ALTER TABLE inspections ADD COLUMN inspector_id INT(11) DEFAULT NULL AFTER appointment_id");
        }
    } catch (Throwable $e) {
        error_log('ensureInspectionsSchema inspector_id failed: ' . $e->getMessage());
    }
}

function ensureInspectionReportingSchema(PDO $db): void
{
    $columnMap = [
        'inspection_report' => "TEXT DEFAULT NULL",
        'problem_details' => "TEXT DEFAULT NULL",
        'tools_required' => "TEXT DEFAULT NULL",
        'report_submitted_at' => "DATETIME DEFAULT NULL",
        'reported_by' => "INT(11) DEFAULT NULL",
    ];

    foreach ($columnMap as $column => $definition) {
        try {
            if (!inspectionHasColumn($db, $column)) {
                $db->exec("ALTER TABLE inspections ADD COLUMN `$column` $definition");
            }
        } catch (Throwable $e) {
            error_log('ensureInspectionReportingSchema ' . $column . ' failed: ' . $e->getMessage());
        }
    }

    // Generic file attachment registry used for inspection photos/videos.
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS file_attachments (
                id INT(11) NOT NULL AUTO_INCREMENT,
                entity_type VARCHAR(50) NOT NULL,
                entity_id INT(11) NOT NULL,
                uploaded_by_type ENUM('admin','staff','client','system') NOT NULL DEFAULT 'system',
                uploaded_by_id INT(11) DEFAULT NULL,
                original_name VARCHAR(255) NOT NULL,
                file_name VARCHAR(255) NOT NULL,
                file_path VARCHAR(500) NOT NULL,
                mime_type VARCHAR(100) DEFAULT NULL,
                file_size BIGINT(20) NOT NULL DEFAULT 0,
                is_public TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_file_attachments_entity (entity_type, entity_id),
                KEY idx_file_attachments_uploader (uploaded_by_type, uploaded_by_id),
                KEY idx_file_attachments_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        error_log('ensureInspectionReportingSchema file_attachments failed: ' . $e->getMessage());
    }

    try {
        $db->exec("ALTER TABLE inspections ADD KEY idx_inspections_reported_by (reported_by)");
    } catch (Throwable $e) {
        // Ignore if index already exists or DB version rejects duplicate key definitions.
    }

    try {
        $db->exec("
            ALTER TABLE inspections
            ADD CONSTRAINT fk_inspections_reported_by
            FOREIGN KEY (reported_by) REFERENCES users(id)
            ON DELETE SET NULL ON UPDATE CASCADE
        ");
    } catch (Throwable $e) {
        // Ignore if FK already exists or cannot be created in this deployment.
    }
}
