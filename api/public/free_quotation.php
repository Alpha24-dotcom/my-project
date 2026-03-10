<?php
/**
 * Public Free Quotation API (no account required)
 *
 * Creates/uses a client record and creates a pending service request so admins
 * can see it in the Service Requests module + notifications.
 *
 * Accepts JSON (recommended) or form POST.
 */

header('Content-Type: application/json');
require_once '../../config/config.php';
require_once '../../modules/service_requests/_schema.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit();
}

$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
$isMultipart = strpos($contentType, 'multipart/form-data') !== false;

$data = [];
if (!$isMultipart) {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        $data = [];
    }
}

// Allow both JSON and multipart/form POST
$name = trim((string)($_POST['name'] ?? ($data['name'] ?? '')));
$firstName = trim((string)($_POST['first_name'] ?? ($data['first_name'] ?? '')));
$lastName = trim((string)($_POST['last_name'] ?? ($data['last_name'] ?? '')));
$middleInitialRaw = trim((string)($_POST['middle_initial'] ?? ($data['middle_initial'] ?? '')));
$middleInitial = strtoupper(substr((string)preg_replace('/[^a-zA-Z]/', '', $middleInitialRaw), 0, 1));
$email = trim((string)($_POST['email'] ?? ($data['email'] ?? '')));
$phone = trim((string)($_POST['phone'] ?? ($data['phone'] ?? '')));
$serviceCategory = trim((string)($_POST['service_category'] ?? ($data['service_category'] ?? '')));
$serviceType = trim((string)($_POST['service_type'] ?? ($data['service_type'] ?? '')));
$projectType = trim((string)($_POST['project_type'] ?? ($data['project_type'] ?? '')));
$preferredDate = trim((string)($_POST['preferred_date'] ?? ($data['preferred_date'] ?? '')));
$address = trim((string)($_POST['address'] ?? ($data['address'] ?? '')));
$details = trim((string)($_POST['details'] ?? ($data['details'] ?? '')));
$addressLat = trim((string)($_POST['address_lat'] ?? ($data['address_lat'] ?? '')));
$addressLon = trim((string)($_POST['address_lon'] ?? ($data['address_lon'] ?? '')));

if ($name === '' && $firstName !== '' && $lastName !== '') {
    $name = $firstName . ($middleInitial !== '' ? ' ' . $middleInitial . '.' : '') . ' ' . $lastName;
}

if ($name === '' || $email === '' || $phone === '' || $serviceType === '' || $projectType === '' || $address === '' || $details === '') {
    echo json_encode(['success' => false, 'error' => 'Please fill in all required fields.']);
    exit();
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'error' => 'Please enter a valid email address.']);
    exit();
}

// Basic allow-listing on category (optional field)
if ($serviceCategory !== '' && !in_array($serviceCategory, ['plumbing', 'construction'], true)) {
    $serviceCategory = '';
}

/**
 * Self-heal legacy clients/service_requests schema so public quotation can insert safely.
 */
function ensureFreeQuotationSchema(PDO $db): void {
    // clients.id must be AUTO_INCREMENT
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM clients LIKE 'id'");
        $stmt->execute();
        $idCol = $stmt->fetch();
        $extra = strtolower((string)($idCol['Extra'] ?? ''));

        // Add PRIMARY if missing
        $idx = $db->query("SHOW INDEX FROM clients WHERE Key_name = 'PRIMARY'");
        $hasPrimary = (bool)$idx->fetch();
        if (!$hasPrimary) {
            $db->exec("ALTER TABLE clients ADD PRIMARY KEY (id)");
        }

        if (strpos($extra, 'auto_increment') === false) {
            // Normalize legacy id=0 before switching to AUTO_INCREMENT
            $maxStmt = $db->query("SELECT COALESCE(MAX(id), 0) AS max_id FROM clients");
            $maxId = (int)($maxStmt->fetch()['max_id'] ?? 0);
            $next = $maxId > 0 ? $maxId + 1 : 1;
            $db->exec("UPDATE clients SET id = " . $next . " WHERE id = 0");
            $db->exec("ALTER TABLE clients MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
        }
    } catch (Throwable $e) {
        error_log('ensureFreeQuotationSchema clients fix failed: ' . $e->getMessage());
    }

    // service_requests.address may be missing on older DBs
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM service_requests LIKE 'address'");
        $stmt->execute();
        if (!$stmt->fetch()) {
            $db->exec("ALTER TABLE service_requests ADD COLUMN address VARCHAR(255) DEFAULT NULL AFTER description");
        }
    } catch (Throwable $e) {
        error_log('ensureFreeQuotationSchema service_requests fix failed: ' . $e->getMessage());
    }

    // Ensure requester contact columns exist for public submissions
    try {
        ensureServiceRequestsSchema($db);
        ensureServiceRequestAttachmentsSchema($db);
    } catch (Throwable $e) {
        error_log('ensureFreeQuotationSchema requester columns fix failed: ' . $e->getMessage());
    }
}

try {
    $db = (new Database())->getConnection();
    if (!$db) {
        throw new RuntimeException('Database connection failed.');
    }

    ensureFreeQuotationSchema($db);

    $db->beginTransaction();

    // Reuse an existing client if email matches (simple heuristic)
    $stmt = $db->prepare("SELECT id FROM clients WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $existing = $stmt->fetch();

    if ($existing && isset($existing['id'])) {
        $clientId = (int)$existing['id'];

        // Keep client record up to date (do not overwrite username/password)
        $stmt = $db->prepare("UPDATE clients SET name = ?, email = ?, phone = ?, address = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$name, $email, $phone, $address, $clientId]);
    } else {
        $stmt = $db->prepare("INSERT INTO clients (name, email, phone, address, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())");
        $stmt->execute([$name, $email, $phone, $address]);
        $clientId = (int)$db->lastInsertId();
    }

    // Build a richer description so admin can see the context even if DB lacks extra columns
    $meta = [];
    if ($serviceCategory !== '') $meta[] = 'Category: ' . $serviceCategory;
    if ($projectType !== '') $meta[] = 'Project Type: ' . $projectType;
    if ($preferredDate !== '') $meta[] = 'Preferred Date: ' . $preferredDate;
    if ($addressLat !== '' && $addressLon !== '') $meta[] = 'Geo: ' . $addressLat . ', ' . $addressLon;

    $fullDescription = '';
    if (!empty($meta)) {
        $fullDescription .= implode(' | ', $meta) . "\n\n";
    }
    $fullDescription .= $details;

    // Try insert with address column; fallback if column doesn't exist in this DB.
    try {
        $stmt = $db->prepare("
            INSERT INTO service_requests (client_id, requester_name, requester_email, requester_phone, service_type, description, priority, address, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())
        ");
        $stmt->execute([$clientId, $name, $email, $phone, $serviceType, $fullDescription, 'medium', $address]);
    } catch (Throwable $e) {
        // Fallback (older schema): no address column
        $stmt = $db->prepare("
            INSERT INTO service_requests (client_id, requester_name, requester_email, requester_phone, service_type, description, priority, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', NOW())
        ");
        $stmt->execute([$clientId, $name, $email, $phone, $serviceType, "Address: {$address}\n\n" . $fullDescription, 'medium']);
    }

    $requestId = (int)$db->lastInsertId();

    $uploadedCount = 0;
    if (!empty($_FILES['attachments']['name']) && is_array($_FILES['attachments']['name'])) {
        $allowedMimes = [
            'image/jpeg', 'image/png', 'image/webp', 'image/gif',
            'video/mp4', 'video/webm', 'video/quicktime'
        ];
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'webm', 'mov'];
        $maxSize = 25 * 1024 * 1024; // 25MB each
        $baseDir = ROOT_PATH . 'uploads/service_requests/' . date('Y/m') . '/';
        if (!is_dir($baseDir)) {
            mkdir($baseDir, 0775, true);
        }

        $totalFiles = count($_FILES['attachments']['name']);
        for ($i = 0; $i < $totalFiles; $i++) {
            if (($_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }

            $tmp = (string)($_FILES['attachments']['tmp_name'][$i] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp)) {
                continue;
            }

            $orig = (string)($_FILES['attachments']['name'][$i] ?? 'attachment');
            $size = (int)($_FILES['attachments']['size'][$i] ?? 0);
            $browserType = strtolower((string)($_FILES['attachments']['type'][$i] ?? ''));

            $mime = '';
            if (function_exists('mime_content_type')) {
                $detected = @mime_content_type($tmp);
                if (is_string($detected)) {
                    $mime = strtolower($detected);
                }
            }
            if ($mime === '' || $mime === 'application/octet-stream') {
                $mime = $browserType;
            }

            if ($size <= 0 || $size > $maxSize) {
                continue;
            }

            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            if (!in_array($mime, $allowedMimes, true) && !in_array($ext, $allowedExtensions, true)) {
                continue;
            }

            if ($ext === '') {
                if ($mime === 'video/webm') $ext = 'webm';
                elseif ($mime === 'video/quicktime') $ext = 'mov';
                elseif (strpos($mime, 'video/') === 0) $ext = 'mp4';
                elseif ($mime === 'image/png') $ext = 'png';
                elseif ($mime === 'image/webp') $ext = 'webp';
                elseif ($mime === 'image/gif') $ext = 'gif';
                else $ext = 'jpg';
            }

            $safeName = 'sr_' . $requestId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $fullPath = $baseDir . $safeName;

            if (!move_uploaded_file($tmp, $fullPath)) {
                continue;
            }

            $relativePath = 'uploads/service_requests/' . date('Y/m') . '/' . $safeName;
            $ins = $db->prepare("
                INSERT INTO service_request_attachments
                (service_request_id, client_id, original_name, file_name, file_path, mime_type, file_size, uploaded_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $ins->execute([$requestId, $clientId, $orig, $safeName, $relativePath, $mime ?: null, $size]);

            // Optional generic attachment registry
            try {
                $fa = $db->prepare("
                    INSERT INTO file_attachments
                    (entity_type, entity_id, uploaded_by_type, uploaded_by_id, original_name, file_name, file_path, mime_type, file_size, is_public, created_at)
                    VALUES ('service_request', ?, 'client', ?, ?, ?, ?, ?, ?, 0, NOW())
                ");
                $fa->execute([$requestId, $clientId, $orig, $safeName, $relativePath, $mime ?: null, $size]);
            } catch (Throwable $e) {
                // Ignore if generic table is not yet migrated.
            }

            $uploadedCount++;
        }
    }

    $db->commit();

    // This will store audit with user_id NULL (public action), which is fine
    try {
        logAudit('client_action', 'Public free quotation created service request: ' . $serviceType, 'service_requests', $requestId);
    } catch (Throwable $e) {
        // ignore audit failures
    }

    echo json_encode([
        'success' => true,
        'message' => 'Your free quotation request has been submitted.',
        'request_id' => $requestId,
        'uploaded_attachments' => $uploadedCount,
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Free quotation error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server connection error. Please try again later.']);
}
