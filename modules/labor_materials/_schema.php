<?php
/**
 * Labor & Materials schema helpers
 */

function lmHasColumn(PDO $db, string $column): bool {
    try {
        $stmt = $db->prepare("
            SELECT 1
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'labor_materials'
              AND COLUMN_NAME = ?
            LIMIT 1
        ");
        $stmt->execute([$column]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        $quoted = $db->quote($column);
        $stmt = $db->query("SHOW COLUMNS FROM labor_materials LIKE {$quoted}");
        return $stmt ? (bool)$stmt->fetch() : false;
    }
}

function ensureLaborMaterialsSchema(PDO $db): void {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS labor_materials (
                material_id INT(11) NOT NULL AUTO_INCREMENT,
                project_id INT(11) NOT NULL,
                section_name VARCHAR(120) DEFAULT NULL,
                item_name VARCHAR(150) NOT NULL,
                item_type ENUM('Labor','Materials') NOT NULL DEFAULT 'Materials',
                quantity DECIMAL(10,2) NOT NULL DEFAULT 1.00,
                unit_label VARCHAR(20) DEFAULT 'pcs',
                unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                total_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                responsibility ENUM('Company','Client') DEFAULT 'Company',
                is_owner_supplied TINYINT(1) NOT NULL DEFAULT 0,
                status ENUM('Ordered','Received','Used') DEFAULT 'Ordered',
                sort_order INT(11) NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (material_id),
                KEY idx_lm_project (project_id),
                KEY idx_lm_section (section_name),
                KEY idx_lm_type (item_type),
                KEY idx_lm_status (status),
                KEY idx_lm_sort_order (sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema create table failed: ' . $e->getMessage());
    }

    // Legacy column compatibility upgrades.
    try {
        if (!lmHasColumn($db, 'item_name') && lmHasColumn($db, 'description')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN item_name VARCHAR(150) DEFAULT NULL");
            $db->exec("UPDATE labor_materials SET item_name = description WHERE item_name IS NULL OR item_name = ''");
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema item_name migration failed: ' . $e->getMessage());
    }

    try {
        if (!lmHasColumn($db, 'unit_price') && lmHasColumn($db, 'unit_cost')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00");
            $db->exec("UPDATE labor_materials SET unit_price = unit_cost WHERE unit_price = 0");
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema unit_price migration failed: ' . $e->getMessage());
    }

    try {
        if (!lmHasColumn($db, 'total_price') && lmHasColumn($db, 'total_cost')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN total_price DECIMAL(10,2) NOT NULL DEFAULT 0.00");
            $db->exec("UPDATE labor_materials SET total_price = total_cost WHERE total_price = 0");
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema total_price migration failed: ' . $e->getMessage());
    }

    try {
        if (!lmHasColumn($db, 'item_type')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN item_type ENUM('Labor','Materials') NOT NULL DEFAULT 'Materials'");
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema item_type add failed: ' . $e->getMessage());
    }

    try {
        if (!lmHasColumn($db, 'responsibility')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN responsibility ENUM('Company','Client') DEFAULT 'Company'");
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema responsibility add failed: ' . $e->getMessage());
    }

    try {
        if (!lmHasColumn($db, 'status')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN status ENUM('Ordered','Received','Used') DEFAULT 'Ordered'");
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema status add failed: ' . $e->getMessage());
    }

    try {
        if (!lmHasColumn($db, 'section_name')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN section_name VARCHAR(120) DEFAULT NULL");
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema section_name add failed: ' . $e->getMessage());
    }

    try {
        if (!lmHasColumn($db, 'unit_label')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN unit_label VARCHAR(20) DEFAULT 'pcs'");
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema unit_label add failed: ' . $e->getMessage());
    }

    try {
        if (!lmHasColumn($db, 'is_owner_supplied')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN is_owner_supplied TINYINT(1) NOT NULL DEFAULT 0");
            if (lmHasColumn($db, 'responsibility')) {
                $db->exec("UPDATE labor_materials SET is_owner_supplied = 1 WHERE responsibility = 'Client'");
            }
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema is_owner_supplied add failed: ' . $e->getMessage());
    }

    try {
        if (!lmHasColumn($db, 'sort_order')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN sort_order INT(11) NOT NULL DEFAULT 0");
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema sort_order add failed: ' . $e->getMessage());
    }

    try {
        if (!lmHasColumn($db, 'created_at')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema created_at add failed: ' . $e->getMessage());
    }

    try {
        if (!lmHasColumn($db, 'updated_at')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema updated_at add failed: ' . $e->getMessage());
    }

    try {
        if (!lmHasColumn($db, 'material_id') && lmHasColumn($db, 'id')) {
            $db->exec("ALTER TABLE labor_materials ADD COLUMN material_id INT(11) DEFAULT NULL");
            $db->exec("UPDATE labor_materials SET material_id = id WHERE material_id IS NULL");
        }
    } catch (Throwable $e) {
        error_log('ensureLaborMaterialsSchema material_id migration failed: ' . $e->getMessage());
    }

    try {
        if (lmHasColumn($db, 'material_id')) {
            $pkStmt = $db->query("SHOW INDEX FROM labor_materials WHERE Key_name = 'PRIMARY'");
            $pk = $pkStmt->fetch();
            if (!$pk) {
                $db->exec("ALTER TABLE labor_materials ADD PRIMARY KEY (material_id)");
            }
            $idStmt = $db->prepare("
                SELECT EXTRA AS extra
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'labor_materials'
                  AND COLUMN_NAME = 'material_id'
                LIMIT 1
            ");
            $idStmt->execute();
            $idCol = $idStmt->fetch(PDO::FETCH_ASSOC);
            $extra = strtolower((string)($idCol['extra'] ?? ''));
            if (strpos($extra, 'auto_increment') === false) {
                $db->exec("ALTER TABLE labor_materials MODIFY material_id INT(11) NOT NULL AUTO_INCREMENT");
            }
        }
    } catch (Throwable $e) {
        // Ignore if another primary key exists in legacy schemas.
    }

    try {
        $db->exec("ALTER TABLE labor_materials ADD KEY idx_lm_project (project_id)");
    } catch (Throwable $e) {
        // Ignore duplicate key errors.
    }
    try {
        $db->exec("ALTER TABLE labor_materials ADD KEY idx_lm_section (section_name)");
    } catch (Throwable $e) {
        // Ignore duplicate key errors.
    }
    try {
        $db->exec("ALTER TABLE labor_materials ADD KEY idx_lm_sort_order (sort_order)");
    } catch (Throwable $e) {
        // Ignore duplicate key errors.
    }
}

function getLaborMaterialsColumnMap(PDO $db): array {
    $pk = lmHasColumn($db, 'material_id') ? 'material_id' : 'id';
    $name = lmHasColumn($db, 'item_name') ? 'item_name' : 'description';
    $unit = lmHasColumn($db, 'unit_price') ? 'unit_price' : 'unit_cost';
    $total = lmHasColumn($db, 'total_price') ? 'total_price' : 'total_cost';

    return [
        'pk' => $pk,
        'name' => $name,
        'unit' => $unit,
        'total' => $total,
        'has_item_type' => lmHasColumn($db, 'item_type'),
        'has_responsibility' => lmHasColumn($db, 'responsibility'),
        'has_status' => lmHasColumn($db, 'status'),
        'has_section_name' => lmHasColumn($db, 'section_name'),
        'has_unit_label' => lmHasColumn($db, 'unit_label'),
        'has_owner_supplied' => lmHasColumn($db, 'is_owner_supplied'),
        'has_sort_order' => lmHasColumn($db, 'sort_order'),
        'has_created_at' => lmHasColumn($db, 'created_at'),
    ];
}
