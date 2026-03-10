<?php
/**
 * Client <-> HR Messages API
 */

header('Content-Type: application/json');
require_once '../../config/config.php';
require_once '../../modules/messages/_schema.php';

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

ensureClientHrMessagesSchema($db);

$clientId = (int)($_SESSION['client_id'] ?? 0);
if ($clientId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid client session.']);
    exit();
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

function shortMessagePreview(string $text, int $limit = 80): string
{
    $clean = trim(preg_replace('/\s+/', ' ', $text) ?? '');
    if ($clean === '') {
        return '';
    }
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($clean) <= $limit) {
            return $clean;
        }
        return mb_substr($clean, 0, max(1, $limit - 3)) . '...';
    }
    if (strlen($clean) <= $limit) {
        return $clean;
    }
    return substr($clean, 0, max(1, $limit - 3)) . '...';
}

if ($method === 'GET') {
    try {
        $markReadStmt = $db->prepare("
            UPDATE client_hr_messages
            SET is_read = 1
            WHERE client_id = ?
              AND sender_type = 'hr'
              AND is_read = 0
        ");
        $markReadStmt->execute([$clientId]);

        $stmt = $db->prepare("
            SELECT
                m.id,
                m.client_id,
                m.sender_type,
                m.sender_user_id,
                m.message_text,
                m.is_read,
                m.created_at,
                COALESCE(u.full_name, u.username, 'HR') AS hr_sender_name
            FROM client_hr_messages m
            LEFT JOIN users u ON m.sender_user_id = u.id
            WHERE m.client_id = ?
            ORDER BY m.created_at ASC, m.id ASC
            LIMIT 500
        ");
        $stmt->execute([$clientId]);
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'messages' => $messages
        ]);
    } catch (Throwable $e) {
        error_log('Client messages GET error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Unable to load messages right now.']);
    }
    exit();
}

if ($method === 'POST') {
    $rawBody = file_get_contents('php://input');
    $payload = json_decode((string)$rawBody, true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $messageText = trim((string)($payload['message'] ?? $payload['message_text'] ?? ''));
    if ($messageText === '') {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Please enter a message.']);
        exit();
    }

    $textLength = function_exists('mb_strlen') ? mb_strlen($messageText) : strlen($messageText);
    if ($textLength > 2000) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Message is too long (max 2000 characters).']);
        exit();
    }

    try {
        $insert = $db->prepare("
            INSERT INTO client_hr_messages
            (client_id, sender_type, sender_client_id, sender_user_id, message_text, is_read, created_at)
            VALUES (?, 'client', ?, NULL, ?, 0, NOW())
        ");
        $insert->execute([$clientId, $clientId, $messageText]);
        $messageId = (int)$db->lastInsertId();

        $clientName = trim((string)($_SESSION['client_name'] ?? ''));
        if ($clientName === '') {
            $nameStmt = $db->prepare("SELECT name FROM clients WHERE id = ? LIMIT 1");
            $nameStmt->execute([$clientId]);
            $clientName = trim((string)($nameStmt->fetchColumn() ?? 'Client'));
        }
        if ($clientName === '') {
            $clientName = 'Client';
        }

        $preview = shortMessagePreview($messageText);
        $notifyMessage = $clientName . ' sent a message';
        if ($preview !== '') {
            $notifyMessage .= ': "' . $preview . '"';
        }
        notifyRoles($db, [3], 'New Client Message', $notifyMessage, 'message', 'client_hr_messages', $messageId);

        $fetch = $db->prepare("
            SELECT id, client_id, sender_type, sender_user_id, message_text, is_read, created_at
            FROM client_hr_messages
            WHERE id = ?
            LIMIT 1
        ");
        $fetch->execute([$messageId]);
        $messageRow = $fetch->fetch(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'message' => $messageRow ?: [
                'id' => $messageId,
                'client_id' => $clientId,
                'sender_type' => 'client',
                'sender_user_id' => null,
                'message_text' => $messageText,
                'is_read' => 0,
                'created_at' => date('Y-m-d H:i:s')
            ]
        ]);
    } catch (Throwable $e) {
        error_log('Client messages POST error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Unable to send message right now.']);
    }
    exit();
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Method not allowed.']);

