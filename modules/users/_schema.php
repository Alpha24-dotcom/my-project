<?php

function ensureUsersIdSchema(PDO $db): void
{
    try {
        $idStmt = $db->prepare("SHOW COLUMNS FROM users LIKE 'id'");
        $idStmt->execute();
        $idCol = $idStmt->fetch(PDO::FETCH_ASSOC);
        if (!$idCol) {
            return;
        }

        $pkStmt = $db->query("SHOW INDEX FROM users WHERE Key_name = 'PRIMARY'");
        $hasPrimary = (bool)$pkStmt->fetch();
        if (!$hasPrimary) {
            $db->exec("ALTER TABLE users ADD PRIMARY KEY (id)");
        }

        $extra = strtolower((string)($idCol['Extra'] ?? ''));
        if (strpos($extra, 'auto_increment') === false) {
            $maxStmt = $db->query("SELECT COALESCE(MAX(id), 0) AS max_id FROM users");
            $maxId = (int)($maxStmt->fetch(PDO::FETCH_ASSOC)['max_id'] ?? 0);
            $next = $maxId <= 0 ? 1 : ($maxId + 1);
            $db->exec("UPDATE users SET id = " . $next . " WHERE id = 0");
            $db->exec("ALTER TABLE users MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
        }
    } catch (Throwable $e) {
        error_log('ensureUsersIdSchema failed: ' . $e->getMessage());
    }
}

function ensureUsersAvailabilitySchema(PDO $db): void
{
    ensureUsersIdSchema($db);

    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM users LIKE 'availability'");
        $stmt->execute();
        if (!$stmt->fetch()) {
            $db->exec("ALTER TABLE users ADD COLUMN availability ENUM('available','busy','unavailable') NOT NULL DEFAULT 'available' AFTER status");
        }
    } catch (Throwable $e) {
        error_log('ensureUsersAvailabilitySchema failed: ' . $e->getMessage());
    }
}
