<?php
require_once '../../config/config.php';
require_once '../../modules/messages/_schema.php';
requireRoles([3]);

$db = (new Database())->getConnection();
ensureClientHrMessagesSchema($db);

$clientId = (int)($_GET['client_id'] ?? 0);
if ($clientId <= 0) {
    $_SESSION['error_message'] = 'Invalid customer selected.';
    header('Location: list.php');
    exit();
}

$clientStmt = $db->prepare("SELECT id, name, email, phone FROM clients WHERE id = ? LIMIT 1");
$clientStmt->execute([$clientId]);
$client = $clientStmt->fetch(PDO::FETCH_ASSOC);
if (!$client) {
    $_SESSION['error_message'] = 'Customer not found.';
    header('Location: list.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $messageText = trim((string)($_POST['message_text'] ?? ''));
    $textLength = function_exists('mb_strlen') ? mb_strlen($messageText) : strlen($messageText);

    if ($messageText === '') {
        $_SESSION['error_message'] = 'Please enter a message.';
        header('Location: view.php?client_id=' . $clientId);
        exit();
    }
    if ($textLength > 2000) {
        $_SESSION['error_message'] = 'Message is too long (max 2000 characters).';
        header('Location: view.php?client_id=' . $clientId);
        exit();
    }

    try {
        $insert = $db->prepare("
            INSERT INTO client_hr_messages
            (client_id, sender_type, sender_client_id, sender_user_id, message_text, is_read, created_at)
            VALUES (?, 'hr', NULL, ?, ?, 0, NOW())
        ");
        $insert->execute([$clientId, (int)(getCurrentUserId() ?? 0), $messageText]);
        $messageId = (int)$db->lastInsertId();

        createNotification(
            $db,
            'client',
            $clientId,
            'Message from HR',
            'HR replied to your message. Open Messages in your client portal to view it.',
            'message',
            'client_hr_messages',
            $messageId
        );
        logAudit('create', 'HR sent message to client #' . $clientId, 'client_hr_messages', $messageId);
        $_SESSION['success_message'] = 'Message sent.';
    } catch (Throwable $e) {
        $_SESSION['error_message'] = 'Failed to send message.';
    }

    header('Location: view.php?client_id=' . $clientId);
    exit();
}

try {
    $markRead = $db->prepare("
        UPDATE client_hr_messages
        SET is_read = 1
        WHERE client_id = ?
          AND sender_type = 'client'
          AND is_read = 0
    ");
    $markRead->execute([$clientId]);
} catch (Throwable $e) {
    // Non-fatal
}

$msgStmt = $db->prepare("
    SELECT
        m.id,
        m.sender_type,
        m.message_text,
        m.created_at,
        m.sender_user_id,
        COALESCE(u.full_name, u.username, 'HR') AS hr_sender_name
    FROM client_hr_messages m
    LEFT JOIN users u ON u.id = m.sender_user_id
    WHERE m.client_id = ?
    ORDER BY m.created_at ASC, m.id ASC
");
$msgStmt->execute([$clientId]);
$messages = $msgStmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Message Thread';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="mb-1">Message Thread</h1>
        <div class="text-muted">
            Customer: <strong><?php echo htmlspecialchars((string)($client['name'] ?? 'Customer')); ?></strong>
            <?php if (!empty($client['email'])): ?>
                | <?php echo htmlspecialchars((string)$client['email']); ?>
            <?php endif; ?>
            <?php if (!empty($client['phone'])): ?>
                | <?php echo htmlspecialchars((string)$client['phone']); ?>
            <?php endif; ?>
        </div>
    </div>
    <a href="list.php" class="btn btn-outline-secondary"><i class="fas fa-arrow-left"></i> Back to Inbox</a>
</div>

<div class="card mb-3">
    <div class="card-body" id="hr-thread-box" style="max-height: 60vh; overflow-y: auto;">
        <?php if (empty($messages)): ?>
            <p class="text-muted mb-0">No messages yet. Send a first reply if needed.</p>
        <?php else: ?>
            <?php foreach ($messages as $message): ?>
                <?php
                    $isHr = (string)($message['sender_type'] ?? '') === 'hr';
                    $bubbleClass = $isHr ? 'bg-primary text-white ms-auto' : 'bg-light border';
                    $label = $isHr
                        ? ('HR' . (!empty($message['hr_sender_name']) ? ' (' . (string)$message['hr_sender_name'] . ')' : ''))
                        : ((string)($client['name'] ?? 'Customer'));
                ?>
                <div class="mb-2 d-flex <?php echo $isHr ? 'justify-content-end' : 'justify-content-start'; ?>">
                    <div class="p-3 rounded <?php echo $bubbleClass; ?>" style="max-width: 75%;">
                        <div class="small fw-bold mb-1"><?php echo htmlspecialchars($label); ?></div>
                        <div><?php echo nl2br(htmlspecialchars((string)($message['message_text'] ?? ''))); ?></div>
                        <div class="small mt-2 <?php echo $isHr ? 'text-white-50' : 'text-muted'; ?>">
                            <?php echo date('M d, Y h:i A', strtotime((string)$message['created_at'])); ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST">
            <label for="message_text" class="form-label fw-semibold">Reply as HR</label>
            <textarea
                class="form-control mb-2"
                id="message_text"
                name="message_text"
                rows="4"
                maxlength="2000"
                placeholder="Type your message to the customer..."
                required
            ></textarea>
            <div class="d-flex justify-content-between align-items-center">
                <small class="text-muted">This conversation is visible only to the customer and HR.</small>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i> Send Message
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var box = document.getElementById('hr-thread-box');
    if (box) {
        box.scrollTop = box.scrollHeight;
    }
});
</script>

<?php include '../../includes/footer.php'; ?>

