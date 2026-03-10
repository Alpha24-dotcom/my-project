<?php
/**
 * Client Service Requests API
 */

header('Content-Type: application/json');
require_once '../../config/config.php';
require_once '../../modules/service_requests/_schema.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check authentication
if (!isClientLoggedIn()) {
    echo json_encode(['success' => false, 'redirect' => BASE_URL . 'client/index.html']);
    exit();
}

$db = (new Database())->getConnection();
ensureServiceRequestsSchema($db);
ensureServiceRequestAttachmentsSchema($db);
$client_id = $_SESSION['client_id'];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $db->prepare("
            SELECT
                sr.*,
                (
                    SELECT COALESCE(NULLIF(TRIM(u.full_name), ''), NULLIF(TRIM(u.username), ''))
                    FROM projects p
                    INNER JOIN inspections i ON i.project_id = p.id
                    LEFT JOIN users u ON u.id = i.inspector_id
                    WHERE p.service_request_id = sr.id
                    ORDER BY i.id DESC
                    LIMIT 1
                ) AS assigned_personnel,
                (
                    SELECT i.inspection_date
                    FROM projects p
                    INNER JOIN inspections i ON i.project_id = p.id
                    WHERE p.service_request_id = sr.id
                    ORDER BY i.id DESC
                    LIMIT 1
                ) AS inspection_date
            FROM service_requests sr
            WHERE sr.client_id = ?
            ORDER BY created_at DESC
        ");
        $stmt->execute([$client_id]);
        $requests = $stmt->fetchAll();

        echo json_encode([
            'success' => true,
            'requests' => $requests
        ]);
        exit();
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($contentType, 'multipart/form-data') !== false) {
            $service_type = $_POST['service_type'] ?? '';
            $description = $_POST['description'] ?? '';
            $priority = $_POST['priority'] ?? 'medium';
            $address = $_POST['address'] ?? '';
        } else {
            $data = json_decode(file_get_contents('php://input'), true);
            $service_type = $data['service_type'] ?? '';
            $description = $data['description'] ?? '';
            $priority = $data['priority'] ?? 'medium';
            $address = $data['address'] ?? '';
        }

        if (empty($service_type)) {
            echo json_encode(['success' => false, 'error' => 'Service type is required']);
            exit();
        }

        $db->beginTransaction();

        $stmt = $db->prepare("
            INSERT INTO service_requests (client_id, service_type, description, priority, address, status, created_at)
            VALUES (?, ?, ?, ?, ?, 'pending', NOW())
        ");
        $stmt->execute([$client_id, $service_type, $description, $priority, $address]);

        $request_id = (int)$db->lastInsertId();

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

                $tmp = $_FILES['attachments']['tmp_name'][$i] ?? '';
                $orig = $_FILES['attachments']['name'][$i] ?? 'attachment';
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
                $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));

                if ($size <= 0 || $size > $maxSize) {
                    continue;
                }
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
                $safeName = 'sr_' . $request_id . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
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
                $ins->execute([$request_id, $client_id, $orig, $safeName, $relativePath, $mime, $size]);

                // Optional generic attachment registry
                try {
                    $fa = $db->prepare("
                        INSERT INTO file_attachments
                        (entity_type, entity_id, uploaded_by_type, uploaded_by_id, original_name, file_name, file_path, mime_type, file_size, is_public, created_at)
                        VALUES ('service_request', ?, 'client', ?, ?, ?, ?, ?, ?, 0, NOW())
                    ");
                    $fa->execute([$request_id, $client_id, $orig, $safeName, $relativePath, $mime, $size]);
                } catch (Throwable $e) {
                    // Ignore if generic table is not yet migrated.
                }
                $uploadedCount++;
            }
        }

        // Notify admin + staff users about new client request
        $notifTitle = 'New Service Request';
        $serviceTypeLabel = ucwords(strtolower(preg_replace('/[_-]+/', ' ', (string)$service_type)));
        $notifMsg = 'Client #' . $client_id . ' submitted request #' . $request_id . ' (' . $serviceTypeLabel . ').';
        notifyRoles($db, [1, 3, 4], $notifTitle, $notifMsg, 'service_request', 'service_requests', $request_id);

        if ($db->inTransaction()) {
            $db->commit();
        }

        echo json_encode([
            'success' => true,
            'message' => 'Service request created successfully',
            'request_id' => $request_id,
            'uploaded_attachments' => $uploadedCount
        ]);
        exit();
    }

    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
} catch (Throwable $e) {
    if ($db && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Client service requests API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Unable to process your request right now.'
    ]);
}







