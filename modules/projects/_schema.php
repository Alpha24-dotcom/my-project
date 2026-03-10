<?php
/**
 * Projects schema helpers
 */

/**
 * Ensure projects has a nullable service_request_id column for linking approved
 * service requests to projects.
 */
function ensureProjectsServiceRequestLink(PDO $db): void {
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM projects LIKE 'service_request_id'");
        $stmt->execute();
        $col = $stmt->fetch();
        if ($col) {
            return;
        }

        // Add column + index. FK is optional; some installs may not allow it.
        $db->exec("ALTER TABLE projects ADD COLUMN service_request_id INT(11) DEFAULT NULL AFTER client_id");
        try {
            $db->exec("ALTER TABLE projects ADD KEY idx_projects_service_request_id (service_request_id)");
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $db->exec("ALTER TABLE projects
                ADD CONSTRAINT fk_projects_service_request
                FOREIGN KEY (service_request_id) REFERENCES service_requests(id)
                ON DELETE SET NULL ON UPDATE CASCADE");
        } catch (Throwable $e) {
            // ignore if FK cannot be created
        }
    } catch (Throwable $e) {
        // If the schema check fails, don't break the app.
        error_log('ensureProjectsServiceRequestLink error: ' . $e->getMessage());
    }
}

/**
 * Ensure projects has a nullable appointment_id column used to link an
 * initial appointment generated from approved service requests.
 */
function ensureProjectsAppointmentLink(PDO $db): void {
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM projects LIKE 'appointment_id'");
        $stmt->execute();
        $col = $stmt->fetch();
        if ($col) {
            return;
        }

        // Add column + index. FK is optional and may fail on legacy installs.
        $db->exec("ALTER TABLE projects ADD COLUMN appointment_id INT(11) DEFAULT NULL");
        try {
            $db->exec("ALTER TABLE projects ADD KEY idx_projects_appointment_id (appointment_id)");
        } catch (Throwable $e) {
            // ignore
        }
        try {
            $db->exec("ALTER TABLE projects
                ADD CONSTRAINT fk_projects_appointment
                FOREIGN KEY (appointment_id) REFERENCES appointments(appointment_id)
                ON DELETE SET NULL ON UPDATE CASCADE");
        } catch (Throwable $e) {
            // ignore if FK cannot be created
        }
    } catch (Throwable $e) {
        error_log('ensureProjectsAppointmentLink error: ' . $e->getMessage());
    }
}

/**
 * Check whether the projects table has a specific column.
 */
function projectsHasColumn(PDO $db, string $column): bool {
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM projects LIKE ?");
        $stmt->execute([$column]);
        return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Build a dense project display-number map (project_id => 1..N).
 * Useful for UI numbering that must stay contiguous even if old rows were archived/deleted.
 */
function getProjectDisplayMap(PDO $db, bool $activeOnly = true): array {
    $map = [];
    try {
        $where = '';
        if ($activeOnly && projectsHasColumn($db, 'is_archived')) {
            $where = 'WHERE COALESCE(is_archived, 0) = 0';
        }

        $rows = [];
        try {
            $stmt = $db->query("SELECT id FROM projects {$where} ORDER BY created_at DESC, id DESC");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable $e) {
            $stmt = $db->query("SELECT id FROM projects {$where} ORDER BY id DESC");
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        }

        $counter = 1;
        foreach ($rows as $row) {
            $projectId = (int)($row['id'] ?? 0);
            if ($projectId <= 0) {
                continue;
            }
            $map[$projectId] = $counter;
            $counter++;
        }
    } catch (Throwable $e) {
        error_log('getProjectDisplayMap error: ' . $e->getMessage());
    }

    return $map;
}
