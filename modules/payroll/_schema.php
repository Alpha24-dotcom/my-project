<?php
/**
 * Payroll schema and utility helpers.
 */

function payrollTableExists(PDO $db, string $table): bool
{
    try {
        $stmt = $db->prepare("
            SELECT COUNT(*) AS cnt
            FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
        ");
        $stmt->execute([$table]);
        return ((int)($stmt->fetchColumn() ?? 0)) > 0;
    } catch (Throwable $e) {
        try {
            $stmt = $db->query("SHOW TABLES LIKE " . $db->quote($table));
            return (bool)$stmt->fetch();
        } catch (Throwable $inner) {
            return false;
        }
    }
}

function payrollConstraintExists(PDO $db, string $constraintName): bool
{
    try {
        $stmt = $db->prepare("
            SELECT COUNT(*) AS cnt
            FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA = DATABASE()
              AND CONSTRAINT_NAME = ?
        ");
        $stmt->execute([$constraintName]);
        return ((int)($stmt->fetchColumn() ?? 0)) > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function payrollEnsureConstraint(PDO $db, string $constraintName, string $sql): void
{
    if (payrollConstraintExists($db, $constraintName)) {
        return;
    }
    try {
        $db->exec($sql);
    } catch (Throwable $e) {
        // Constraint creation should not block app execution on legacy schemas.
    }
}

function ensurePayrollSchema(PDO $db): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $db->exec("
        CREATE TABLE IF NOT EXISTS payroll_workers (
            worker_id INT(11) NOT NULL AUTO_INCREMENT,
            employee_code VARCHAR(30) NOT NULL,
            full_name VARCHAR(120) NOT NULL,
            job_title VARCHAR(100) DEFAULT NULL,
            contact_number VARCHAR(30) DEFAULT NULL,
            hourly_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            overtime_multiplier DECIMAL(5,2) NOT NULL DEFAULT 1.25,
            assigned_supervisor_id INT(11) DEFAULT NULL,
            qr_token VARCHAR(80) NOT NULL,
            qr_last_generated_at DATETIME DEFAULT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (worker_id),
            UNIQUE KEY uq_payroll_workers_employee_code (employee_code),
            UNIQUE KEY uq_payroll_workers_qr_token (qr_token),
            KEY idx_payroll_workers_active (is_active),
            KEY idx_payroll_workers_supervisor (assigned_supervisor_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $db->exec("
        CREATE TABLE IF NOT EXISTS payroll_runs (
            run_id INT(11) NOT NULL AUTO_INCREMENT,
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            status ENUM('draft','approved','posted','cancelled') NOT NULL DEFAULT 'draft',
            generated_by INT(11) DEFAULT NULL,
            approved_by INT(11) DEFAULT NULL,
            approved_at DATETIME DEFAULT NULL,
            total_regular_hours DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            total_overtime_hours DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            total_gross_pay DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (run_id),
            KEY idx_payroll_runs_period (period_start, period_end),
            KEY idx_payroll_runs_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $db->exec("
        CREATE TABLE IF NOT EXISTS payroll_attendance (
            attendance_id INT(11) NOT NULL AUTO_INCREMENT,
            worker_id INT(11) NOT NULL,
            project_id INT(11) NOT NULL,
            work_date DATE NOT NULL,
            time_in DATETIME DEFAULT NULL,
            time_out DATETIME DEFAULT NULL,
            worked_hours DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            overtime_hours DECIMAL(6,2) NOT NULL DEFAULT 0.00,
            status ENUM('open','pending_supervisor','verified','approved_hr','rejected','payrolled') NOT NULL DEFAULT 'open',
            supervisor_id INT(11) DEFAULT NULL,
            supervisor_verified_at DATETIME DEFAULT NULL,
            hr_approved_by INT(11) DEFAULT NULL,
            hr_approved_at DATETIME DEFAULT NULL,
            payroll_run_id INT(11) DEFAULT NULL,
            fraud_flag TINYINT(1) NOT NULL DEFAULT 0,
            fraud_notes VARCHAR(255) DEFAULT NULL,
            time_in_ip VARCHAR(45) DEFAULT NULL,
            time_out_ip VARCHAR(45) DEFAULT NULL,
            time_in_user_agent VARCHAR(255) DEFAULT NULL,
            time_out_user_agent VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (attendance_id),
            KEY idx_payroll_attendance_worker (worker_id),
            KEY idx_payroll_attendance_project (project_id),
            KEY idx_payroll_attendance_work_date (work_date),
            KEY idx_payroll_attendance_status (status),
            KEY idx_payroll_attendance_run (payroll_run_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $db->exec("
        CREATE TABLE IF NOT EXISTS payroll_run_items (
            item_id INT(11) NOT NULL AUTO_INCREMENT,
            run_id INT(11) NOT NULL,
            worker_id INT(11) NOT NULL,
            attendance_count INT(11) NOT NULL DEFAULT 0,
            regular_hours DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            overtime_hours DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            hourly_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            overtime_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            gross_pay DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (item_id),
            UNIQUE KEY uq_payroll_run_items_run_worker (run_id, worker_id),
            KEY idx_payroll_run_items_worker (worker_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $db->exec("
        CREATE TABLE IF NOT EXISTS payroll_run_project_allocations (
            allocation_id INT(11) NOT NULL AUTO_INCREMENT,
            run_id INT(11) NOT NULL,
            project_id INT(11) NOT NULL,
            regular_hours DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            overtime_hours DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            labor_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (allocation_id),
            UNIQUE KEY uq_payroll_alloc_run_project (run_id, project_id),
            KEY idx_payroll_alloc_project (project_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    payrollEnsureConstraint(
        $db,
        'fk_payroll_workers_supervisor',
        "ALTER TABLE payroll_workers
         ADD CONSTRAINT fk_payroll_workers_supervisor
         FOREIGN KEY (assigned_supervisor_id) REFERENCES users(id)
         ON DELETE SET NULL ON UPDATE CASCADE"
    );
    payrollEnsureConstraint(
        $db,
        'fk_payroll_attendance_worker',
        "ALTER TABLE payroll_attendance
         ADD CONSTRAINT fk_payroll_attendance_worker
         FOREIGN KEY (worker_id) REFERENCES payroll_workers(worker_id)
         ON DELETE RESTRICT ON UPDATE CASCADE"
    );
    payrollEnsureConstraint(
        $db,
        'fk_payroll_attendance_project',
        "ALTER TABLE payroll_attendance
         ADD CONSTRAINT fk_payroll_attendance_project
         FOREIGN KEY (project_id) REFERENCES projects(id)
         ON DELETE RESTRICT ON UPDATE CASCADE"
    );
    payrollEnsureConstraint(
        $db,
        'fk_payroll_attendance_supervisor',
        "ALTER TABLE payroll_attendance
         ADD CONSTRAINT fk_payroll_attendance_supervisor
         FOREIGN KEY (supervisor_id) REFERENCES users(id)
         ON DELETE SET NULL ON UPDATE CASCADE"
    );
    payrollEnsureConstraint(
        $db,
        'fk_payroll_attendance_hr_approver',
        "ALTER TABLE payroll_attendance
         ADD CONSTRAINT fk_payroll_attendance_hr_approver
         FOREIGN KEY (hr_approved_by) REFERENCES users(id)
         ON DELETE SET NULL ON UPDATE CASCADE"
    );
    payrollEnsureConstraint(
        $db,
        'fk_payroll_attendance_run',
        "ALTER TABLE payroll_attendance
         ADD CONSTRAINT fk_payroll_attendance_run
         FOREIGN KEY (payroll_run_id) REFERENCES payroll_runs(run_id)
         ON DELETE SET NULL ON UPDATE CASCADE"
    );
    payrollEnsureConstraint(
        $db,
        'fk_payroll_runs_generated_by',
        "ALTER TABLE payroll_runs
         ADD CONSTRAINT fk_payroll_runs_generated_by
         FOREIGN KEY (generated_by) REFERENCES users(id)
         ON DELETE SET NULL ON UPDATE CASCADE"
    );
    payrollEnsureConstraint(
        $db,
        'fk_payroll_runs_approved_by',
        "ALTER TABLE payroll_runs
         ADD CONSTRAINT fk_payroll_runs_approved_by
         FOREIGN KEY (approved_by) REFERENCES users(id)
         ON DELETE SET NULL ON UPDATE CASCADE"
    );
    payrollEnsureConstraint(
        $db,
        'fk_payroll_run_items_run',
        "ALTER TABLE payroll_run_items
         ADD CONSTRAINT fk_payroll_run_items_run
         FOREIGN KEY (run_id) REFERENCES payroll_runs(run_id)
         ON DELETE CASCADE ON UPDATE CASCADE"
    );
    payrollEnsureConstraint(
        $db,
        'fk_payroll_run_items_worker',
        "ALTER TABLE payroll_run_items
         ADD CONSTRAINT fk_payroll_run_items_worker
         FOREIGN KEY (worker_id) REFERENCES payroll_workers(worker_id)
         ON DELETE RESTRICT ON UPDATE CASCADE"
    );
    payrollEnsureConstraint(
        $db,
        'fk_payroll_alloc_run',
        "ALTER TABLE payroll_run_project_allocations
         ADD CONSTRAINT fk_payroll_alloc_run
         FOREIGN KEY (run_id) REFERENCES payroll_runs(run_id)
         ON DELETE CASCADE ON UPDATE CASCADE"
    );
    payrollEnsureConstraint(
        $db,
        'fk_payroll_alloc_project',
        "ALTER TABLE payroll_run_project_allocations
         ADD CONSTRAINT fk_payroll_alloc_project
         FOREIGN KEY (project_id) REFERENCES projects(id)
         ON DELETE RESTRICT ON UPDATE CASCADE"
    );

    ensureArchiveSchema($db);
    ensureTableArchivable($db, 'payroll_workers');
}

function payrollGenerateRandomToken(int $length = 48): string
{
    $bytes = (int)ceil(max(16, $length) / 2);
    try {
        return substr(bin2hex(random_bytes($bytes)), 0, $length);
    } catch (Throwable $e) {
        return substr(hash('sha256', uniqid((string)mt_rand(), true)), 0, $length);
    }
}

function payrollGenerateEmployeeCode(PDO $db): string
{
    $prefix = 'WRK-';
    $nextNumber = 1;

    try {
        $stmt = $db->query("SELECT COALESCE(MAX(worker_id), 0) + 1 AS next_id FROM payroll_workers");
        $nextNumber = (int)($stmt->fetchColumn() ?? 1);
    } catch (Throwable $e) {
        $nextNumber = random_int(1, 9999);
    }

    for ($attempt = 0; $attempt < 20; $attempt++) {
        $candidate = $prefix . str_pad((string)$nextNumber, 4, '0', STR_PAD_LEFT);
        $chk = $db->prepare("SELECT COUNT(*) FROM payroll_workers WHERE employee_code = ?");
        $chk->execute([$candidate]);
        if ((int)$chk->fetchColumn() === 0) {
            return $candidate;
        }
        $nextNumber++;
    }

    return $prefix . strtoupper(substr(payrollGenerateRandomToken(8), 0, 8));
}

function payrollGetWorkerScanUrl(string $token): string
{
    return BASE_URL . 'modules/payroll_attendance/scan.php?token=' . rawurlencode($token);
}

function payrollComputeHours(DateTimeInterface $timeIn, DateTimeInterface $timeOut, float $regularCapHours = 8.0, float $maxShiftHours = 16.0): array
{
    $seconds = max(0, $timeOut->getTimestamp() - $timeIn->getTimestamp());
    $hours = round($seconds / 3600, 2);
    $fraudFlag = false;
    $fraudNotes = '';

    if ($hours > $maxShiftHours) {
        $hours = $maxShiftHours;
        $fraudFlag = true;
        $fraudNotes = 'Shift exceeded max limit; capped to ' . number_format($maxShiftHours, 2) . ' hours.';
    }

    $regularHours = min($hours, $regularCapHours);
    $overtimeHours = max(0, $hours - $regularCapHours);

    return [
        'regular_hours' => round($regularHours, 2),
        'overtime_hours' => round($overtimeHours, 2),
        'total_hours' => round($hours, 2),
        'fraud_flag' => $fraudFlag ? 1 : 0,
        'fraud_notes' => $fraudNotes,
    ];
}

function payrollGetClientIpAddress(): string
{
    $keys = ['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
    foreach ($keys as $key) {
        $raw = trim((string)($_SERVER[$key] ?? ''));
        if ($raw === '') {
            continue;
        }
        if ($key === 'HTTP_X_FORWARDED_FOR') {
            $parts = array_map('trim', explode(',', $raw));
            foreach ($parts as $part) {
                if (filter_var($part, FILTER_VALIDATE_IP)) {
                    return $part;
                }
            }
            continue;
        }
        if (filter_var($raw, FILTER_VALIDATE_IP)) {
            return $raw;
        }
    }
    return '';
}
