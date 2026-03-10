<?php
require_once '../../config/config.php';
requireRoles([1]);

$db = (new Database())->getConnection();

// Generate SQL backup
$backup_file = 'wrplumb_backup_' . date('Y-m-d_His') . '.sql';
$backup_content = "-- WRPlumb Database Backup\n";
$backup_content .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
$backup_content .= "-- Database: wrplumb\n\n";

// Get all tables
$tables = ['users', 'clients', 'service_requests', 'quotations', 'quotation_items', 
           'projects', 'inspections', 'invoices', 'payments', 'audit_logs'];

foreach ($tables as $table) {
    $backup_content .= "\n-- Table: $table\n";
    $stmt = $db->query("SELECT * FROM $table");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (!empty($rows)) {
        $columns = array_keys($rows[0]);
        $backup_content .= "INSERT INTO `$table` (`" . implode('`, `', $columns) . "`) VALUES\n";
        
        $values = [];
        foreach ($rows as $row) {
            $row_values = [];
            foreach ($row as $value) {
                if ($value === null) {
                    $row_values[] = 'NULL';
                } else {
                    $row_values[] = $db->quote($value);
                }
            }
            $values[] = "(" . implode(", ", $row_values) . ")";
        }
        $backup_content .= implode(",\n", $values) . ";\n";
    }
}

// Set headers for download
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $backup_file . '"');
header('Content-Length: ' . strlen($backup_content));

echo $backup_content;
exit();
?>




