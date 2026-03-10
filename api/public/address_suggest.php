<?php
/**
 * Public Address Suggest API (no auth)
 * Uses OpenStreetMap Nominatim to suggest addresses.
 *
 * Query params:
 * - q: search string
 *
 * Response:
 * - { success: bool, results: [{ label, lat, lon }] }
 */

header('Content-Type: application/json');

$q = trim((string)($_GET['q'] ?? ''));

if ($q === '' || mb_strlen($q) < 2) {
    echo json_encode(['success' => true, 'results' => []]);
    exit();
}

// Avoid abuse
if (mb_strlen($q) > 120) {
    $q = mb_substr($q, 0, 120);
}

$params = [
    'format' => 'jsonv2',
    'q' => $q,
    'addressdetails' => '1',
    'limit' => '6',
    // Bias results to Philippines; remove if you want worldwide
    'countrycodes' => 'ph',
];

$url = 'https://nominatim.openstreetmap.org/search?' . http_build_query($params);

try {
    // Nominatim requires a valid User-Agent.
    $opts = [
        'http' => [
            'method' => 'GET',
            'timeout' => 5,
            'header' => "User-Agent: WRPlumb/1.0 (local)\r\nAccept: application/json\r\n",
        ],
    ];
    $context = stream_context_create($opts);
    $raw = @file_get_contents($url, false, $context);
    if ($raw === false) {
        http_response_code(502);
        echo json_encode(['success' => false, 'error' => 'Address lookup failed.']);
        exit();
    }

    $json = json_decode($raw, true);
    if (!is_array($json)) {
        http_response_code(502);
        echo json_encode(['success' => false, 'error' => 'Invalid address lookup response.']);
        exit();
    }

    $results = [];
    foreach ($json as $row) {
        $label = (string)($row['display_name'] ?? '');
        $lat = (string)($row['lat'] ?? '');
        $lon = (string)($row['lon'] ?? '');
        if ($label === '' || $lat === '' || $lon === '') {
            continue;
        }
        $results[] = [
            'label' => $label,
            'lat' => $lat,
            'lon' => $lon,
        ];
    }

    echo json_encode(['success' => true, 'results' => $results]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error during address lookup.']);
}

