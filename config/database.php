<?php
/**
 * Database Configuration
 * WRPlumb - Plumbing Service Management System
 */

class Database {
    private $host = 'localhost';
    // Primary DB name; some installs use "weplumb" (see database/weplumb.sql)
    private $db_name = 'wrplumb';
    private $username = 'root';
    private $password = '';
    private $conn;

    public function getConnection() {
        $this->conn = null;

        $dbNamesToTry = array_values(array_unique([$this->db_name, 'weplumb']));
        $lastError = null;

        foreach ($dbNamesToTry as $dbName) {
            try {
                $this->conn = new PDO(
                    "mysql:host=" . $this->host . ";dbname=" . $dbName . ";charset=utf8mb4",
                    $this->username,
                    $this->password,
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false
                    ]
                );
                return $this->conn;
            } catch (PDOException $exception) {
                $lastError = $exception;
                $this->conn = null;
            }
        }

        // Don't echo here (breaks JSON responses). Let callers handle null if needed.
        if ($lastError) {
            error_log('DB connection error: ' . $lastError->getMessage());
        }

        return $this->conn;
    }
}


