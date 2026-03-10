<?php
require_once '../../config/config.php';
requireRoles([1]);

$db = (new Database())->getConnection();

$export_type = $_GET['type'] ?? 'all';

// Get all data
$data = [];

if ($export_type == 'all' || $export_type == 'clients') {
    $stmt = $db->query("SELECT * FROM clients ORDER BY id");
    $data['clients'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if ($export_type == 'all' || $export_type == 'projects') {
    $stmt = $db->query("SELECT p.*, c.name as client_name FROM projects p LEFT JOIN clients c ON p.client_id = c.id ORDER BY p.id");
    $data['projects'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if ($export_type == 'all' || $export_type == 'invoices') {
    $stmt = $db->query("SELECT i.*, c.name as client_name FROM invoices i LEFT JOIN clients c ON i.client_id = c.id ORDER BY i.id");
    $data['invoices'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Generate CSV
$filename = 'wrplumb_export_' . date('Y-m-d_His') . '.csv';
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'w');

// Add BOM for Excel compatibility
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

foreach ($data as $table_name => $rows) {
    if (!empty($rows)) {
        fputcsv($output, ["=== $table_name ==="]);
        fputcsv($output, array_keys($rows[0]));
        foreach ($rows as $row) {
            fputcsv($output, $row);
        }
        fputcsv($output, []); // Empty line between tables
    }
}

fclose($output);
exit();
?>




