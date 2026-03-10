<?php
/**
 * Public Services Catalog API
 *
 * Returns active services grouped by category for dropdowns.
 */

header('Content-Type: application/json');
require_once '../../config/config.php';
require_once '../../modules/services/_schema.php';

try {
    $db = (new Database())->getConnection();
    ensureServicesSchema($db);

    $catalog = [
        'plumbing' => [],
        'construction' => [],
    ];

    $stmt = $db->query("SELECT name, category FROM services WHERE is_active = 1 ORDER BY category ASC, name ASC");
    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

    foreach ($rows as $row) {
        $name = trim((string)($row['name'] ?? ''));
        $category = strtolower(trim((string)($row['category'] ?? '')));
        if ($name === '' || !isset($catalog[$category])) {
            continue;
        }
        if (!in_array($name, $catalog[$category], true)) {
            $catalog[$category][] = $name;
        }
    }

    echo json_encode([
        'success' => true,
        'services' => $catalog,
    ]);
} catch (Throwable $e) {
    error_log('services_catalog API failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Unable to load services catalog.',
        'services' => [
            'plumbing' => [],
            'construction' => [],
        ],
    ]);
}

