<?php
/**
 * Client <-> HR messaging schema helpers
 */

function clientHrMessageConstraintExists(PDO $db, string $constraintName): bool
{
    try {
        $stmt = $db->prepare("
            SELECT COUNT(*) AS cnt
            FROM information_schema.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'client_hr_messages'
              AND CONSTRAINT_NAME = ?
        ");
        $stmt->execute([$constraintName]);
        return ((int)($stmt->fetchColumn() ?? 0)) > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function ensureClientHrMessagesSchema(PDO $db): void
{
    static $checked = false;
    if ($checked) {
        return;
    }

    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS client_hr_messages (
                id INT(11) NOT NULL AUTO_INCREMENT,
                client_id INT(11) NOT NULL,
                sender_type ENUM('client', 'hr') NOT NULL,
                sender_client_id INT(11) DEFAULT NULL,
                sender_user_id INT(11) DEFAULT NULL,
                message_text TEXT NOT NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_chm_client_created (client_id, created_at),
                KEY idx_chm_unread (client_id, sender_type, is_read),
                KEY idx_chm_sender_user (sender_user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        error_log('ensureClientHrMessagesSchema create table failed: ' . $e->getMessage());
        return;
    }

    try {
        if (!clientHrMessageConstraintExists($db, 'fk_chm_client')) {
            $db->exec("
                ALTER TABLE client_hr_messages
                ADD CONSTRAINT fk_chm_client
                FOREIGN KEY (client_id) REFERENCES clients(id)
                ON DELETE CASCADE ON UPDATE CASCADE
            ");
        }
    } catch (Throwable $e) {
        // Ignore if FK already exists or cannot be added in this deployment.
    }

    try {
        if (!clientHrMessageConstraintExists($db, 'fk_chm_sender_user')) {
            $db->exec("
                ALTER TABLE client_hr_messages
                ADD CONSTRAINT fk_chm_sender_user
                FOREIGN KEY (sender_user_id) REFERENCES users(id)
                ON DELETE SET NULL ON UPDATE CASCADE
            ");
        }
    } catch (Throwable $e) {
        // Ignore if FK already exists or cannot be added in this deployment.
    }

    try {
        if (!clientHrMessageConstraintExists($db, 'fk_chm_sender_client')) {
            $db->exec("
                ALTER TABLE client_hr_messages
                ADD CONSTRAINT fk_chm_sender_client
                FOREIGN KEY (sender_client_id) REFERENCES clients(id)
                ON DELETE SET NULL ON UPDATE CASCADE
            ");
        }
    } catch (Throwable $e) {
        // Ignore if FK already exists or cannot be added in this deployment.
    }

    $checked = true;
}

