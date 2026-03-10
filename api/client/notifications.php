<?php
/**
 * Client Notifications API
 */

header('Content-Type: application/json');
require_once '../../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isClientLoggedIn()) {
    echo json_encode(['success' => false, 'redirect' => BASE_URL . 'client/index.html']);
    exit();
}

$db = (new Database())->getConnection();
if (!$db instanceof PDO) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database connection failed.']);
    exit();
}

ensureNotificationsSchema($db);
$clientId = (int)($_SESSION['client_id'] ?? 0);
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    try {
        $stmt = $db->prepare("
            SELECT id, title, message, category, related_table, related_id, created_at
            FROM notifications
            WHERE recipient_type = 'client'
              AND (recipient_id IS NULL OR recipient_id = ?)
              AND is_read = 0
            ORDER BY created_at DESC
            LIMIT 10
        ");
        $stmt->execute([$clientId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id' => (int)($row['id'] ?? 0),
                'title' => (string)($row['title'] ?? 'Notification'),
                'message' => (string)($row['message'] ?? ''),
                'category' => (string)($row['category'] ?? ''),
                'related_table' => (string)($row['related_table'] ?? ''),
                'related_id' => isset($row['related_id']) ? (int)$row['related_id'] : null,
                'created_at' => (string)($row['created_at'] ?? ''),
                'link' => getClientDocumentLink((string)($row['related_table'] ?? '')),
            ];
        }

        echo json_encode([
            'success' => true,
            'count' => count($items),
            'items' => $items,
        ]);
    } catch (Throwable $e) {
        error_log('Client notifications GET error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Unable to load notifications right now.']);
    }
    exit();
}

if ($method === 'POST') {
    $rawBody = file_get_contents('php://input');
    $payload = json_decode((string)$rawBody, true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $action = strtolower(trim((string)($payload['action'] ?? 'mark_all_read')));
    $notificationId = isset($payload['notification_id']) ? (int)$payload['notification_id'] : 0;

    try {
        if ($action === 'mark_read' && $notificationId > 0) {
            $stmt = $db->prepare("
                UPDATE notifications
                SET is_read = 1
                WHERE id = ?
                  AND recipient_type = 'client'
                  AND (recipient_id IS NULL OR recipient_id = ?)
            ");
            $stmt->execute([$notificationId, $clientId]);
        } else {
            $stmt = $db->prepare("
                UPDATE notifications
                SET is_read = 1
                WHERE recipient_type = 'client'
                  AND (recipient_id IS NULL OR recipient_id = ?)
                  AND is_read = 0
            ");
            $stmt->execute([$clientId]);
        }

        echo json_encode(['success' => true]);
    } catch (Throwable $e) {
        error_log('Client notifications POST error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Unable to update notifications right now.']);
    }
    exit();
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Method not allowed.']);

