<?php
/**
 * Roles Master File - schema helper
 * Adds soft-delete status + timestamps if missing.
 */

function ensureRolesSchema(PDO $db): void {
    try {
        $idStmt = $db->prepare("SHOW COLUMNS FROM roles LIKE 'role_id'");
        $idStmt->execute();
        $idCol = $idStmt->fetch(PDO::FETCH_ASSOC);
        if ($idCol) {
            $pkStmt = $db->query("SHOW INDEX FROM roles WHERE Key_name = 'PRIMARY'");
            $hasPrimary = (bool)$pkStmt->fetch();
            if (!$hasPrimary) {
                $db->exec("ALTER TABLE roles ADD PRIMARY KEY (role_id)");
            }

            $extra = strtolower((string)($idCol['Extra'] ?? ''));
            if (strpos($extra, 'auto_increment') === false) {
                $maxStmt = $db->query("SELECT COALESCE(MAX(role_id), 0) AS max_id FROM roles");
                $maxId = (int)($maxStmt->fetch(PDO::FETCH_ASSOC)['max_id'] ?? 0);
                $next = $maxId <= 0 ? 1 : ($maxId + 1);
                $db->exec("UPDATE roles SET role_id = " . $next . " WHERE role_id = 0");
                $db->exec("ALTER TABLE roles MODIFY role_id INT(11) NOT NULL AUTO_INCREMENT");
            }
        }
    } catch (Throwable $e) {
        error_log('ensureRolesSchema id/auto_increment failed: ' . $e->getMessage());
    }

    // Check if is_active exists
    $stmt = $db->prepare("SHOW COLUMNS FROM roles LIKE 'is_active'");
    $stmt->execute();
    $hasIsActive = (bool) $stmt->fetch();

    if (!$hasIsActive) {
        // Add columns in a single ALTER when possible
        try {
            $db->exec("
                ALTER TABLE roles
                    ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role_name,
                    ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER is_active,
                    ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at,
                    ADD KEY idx_roles_is_active (is_active)
            ");
        } catch (Throwable $e) {
            // In case partial changes occurred, re-check and apply minimally
            // is_active
            $stmt = $db->prepare("SHOW COLUMNS FROM roles LIKE 'is_active'");
            $stmt->execute();
            if (!$stmt->fetch()) {
                $db->exec("ALTER TABLE roles ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER role_name");
            }

            // created_at
            $stmt = $db->prepare("SHOW COLUMNS FROM roles LIKE 'created_at'");
            $stmt->execute();
            if (!$stmt->fetch()) {
                $db->exec("ALTER TABLE roles ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
            }

            // updated_at
            $stmt = $db->prepare("SHOW COLUMNS FROM roles LIKE 'updated_at'");
            $stmt->execute();
            if (!$stmt->fetch()) {
                $db->exec("ALTER TABLE roles ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
            }

            // index
            try {
                $db->exec("ALTER TABLE roles ADD KEY idx_roles_is_active (is_active)");
            } catch (Throwable $e2) {
                // ignore if already exists
            }
        }
    }
}



