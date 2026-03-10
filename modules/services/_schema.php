<?php
/**
 * Services schema helpers
 */

function ensureServicesSchema(PDO $db): void {
    try {
        $idStmt = $db->prepare("SHOW COLUMNS FROM services LIKE 'service_id'");
        $idStmt->execute();
        $idCol = $idStmt->fetch(PDO::FETCH_ASSOC);
        if (!$idCol) {
            return;
        }

        $pkStmt = $db->query("SHOW INDEX FROM services WHERE Key_name = 'PRIMARY'");
        $hasPrimary = (bool)$pkStmt->fetch();
        if (!$hasPrimary) {
            $db->exec("ALTER TABLE services ADD PRIMARY KEY (service_id)");
        }

        $extra = strtolower((string)($idCol['Extra'] ?? ''));
        if (strpos($extra, 'auto_increment') === false) {
            $maxStmt = $db->query("SELECT COALESCE(MAX(service_id), 0) AS max_id FROM services");
            $maxId = (int)($maxStmt->fetch(PDO::FETCH_ASSOC)['max_id'] ?? 0);
            $next = $maxId <= 0 ? 1 : ($maxId + 1);
            $db->exec("UPDATE services SET service_id = " . $next . " WHERE service_id = 0");
            $db->exec("ALTER TABLE services MODIFY service_id INT(11) NOT NULL AUTO_INCREMENT");
        }

        ensureDefaultServicesCatalog($db);
    } catch (Throwable $e) {
        error_log('ensureServicesSchema failed: ' . $e->getMessage());
    }
}

/**
 * Ensure baseline plumbing/construction service templates exist.
 * Missing defaults are inserted without removing custom services.
 */
function ensureDefaultServicesCatalog(PDO $db): void {
    try {
        $defaults = [
            ['Residential Plumbing & Repair', 'plumbing'],
            ['Waste Line Installation', 'plumbing'],
            ['Water Line Installation', 'plumbing'],
            ['Downspout & Sewer Line Installation', 'plumbing'],
            ['Transfer & Jockey Pump Installation', 'plumbing'],
            ['Plumbing Fixtures & Accessories Installation', 'plumbing'],
            ['Fire Sprinkler System Installation', 'plumbing'],
            ['New Home & Commercial Building & Renovation', 'construction'],
            ['Masonry Works', 'construction'],
            ['Carpentry', 'construction'],
            ['Finishing Works', 'construction'],
            ['Tile Installation', 'construction'],
            ['Steel Works', 'construction'],
            ['New & Renovation Paint Works', 'construction'],
        ];

        $existingStmt = $db->query("SELECT name FROM services");
        $existingRows = $existingStmt ? $existingStmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $existingMap = [];
        foreach ($existingRows as $row) {
            $key = strtolower(trim((string)($row['name'] ?? '')));
            if ($key !== '') {
                $existingMap[$key] = true;
            }
        }

        $insertStmt = $db->prepare("
            INSERT INTO services (name, category, base_price, default_duration_minutes, is_active, created_at, updated_at)
            VALUES (?, ?, ?, ?, 1, NOW(), NOW())
        ");

        foreach ($defaults as [$name, $category]) {
            $key = strtolower(trim($name));
            if (isset($existingMap[$key])) {
                continue;
            }
            // Defaults: base price 0.00, duration 1 week (stored in minutes).
            $insertStmt->execute([$name, $category, 0.00, 7 * 24 * 60]);
            $existingMap[$key] = true;
        }
    } catch (Throwable $e) {
        error_log('ensureDefaultServicesCatalog failed: ' . $e->getMessage());
    }
}
