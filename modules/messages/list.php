<?php
require_once '../../config/config.php';
require_once '../../modules/messages/_schema.php';
requireRoles([3]);

$page_title = 'Client Messages';

$db = (new Database())->getConnection();
ensureClientHrMessagesSchema($db);

$clientsStmt = $db->query("
    SELECT
        c.id,
        c.name,
        c.email,
        c.phone,
        COALESCE(msg.total_messages, 0) AS total_messages,
        COALESCE(msg.unread_from_client, 0) AS unread_from_client,
        lm.message_text AS last_message_text,
        lm.created_at AS last_message_at
    FROM clients c
    LEFT JOIN (
        SELECT
            client_id,
            MAX(id) AS last_message_id,
            COUNT(*) AS total_messages,
            SUM(CASE WHEN sender_type = 'client' AND is_read = 0 THEN 1 ELSE 0 END) AS unread_from_client
        FROM client_hr_messages
        GROUP BY client_id
    ) msg ON msg.client_id = c.id
    LEFT JOIN client_hr_messages lm ON lm.id = msg.last_message_id
    ORDER BY
        CASE WHEN lm.created_at IS NULL THEN 1 ELSE 0 END ASC,
        lm.created_at DESC,
        c.name ASC
");
$clients = $clientsStmt ? $clientsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Client Messages</h1>
    <span class="text-muted">HR-only conversation inbox</span>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Last Message</th>
                        <th>Unread (Client)</th>
                        <th>Last Activity</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($clients)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted">No customers found.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($clients as $client): ?>
                            <?php
                                $clientId = (int)($client['id'] ?? 0);
                                $unread = (int)($client['unread_from_client'] ?? 0);
                                $totalMessages = (int)($client['total_messages'] ?? 0);
                                $lastMessage = trim((string)($client['last_message_text'] ?? ''));
                                if ($lastMessage !== '' && strlen($lastMessage) > 90) {
                                    $lastMessage = substr($lastMessage, 0, 87) . '...';
                                }
                            ?>
                            <tr>
                                <td>
                                    <div><strong><?php echo htmlspecialchars((string)($client['name'] ?? 'Customer')); ?></strong></div>
                                    <div class="small text-muted">
                                        <?php echo htmlspecialchars((string)($client['email'] ?? 'No email')); ?>
                                        <?php if (!empty($client['phone'])): ?>
                                            | <?php echo htmlspecialchars((string)$client['phone']); ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($totalMessages > 0): ?>
                                        <?php echo htmlspecialchars($lastMessage !== '' ? $lastMessage : '[Empty message]'); ?>
                                    <?php else: ?>
                                        <span class="text-muted">No messages yet.</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($unread > 0): ?>
                                        <span class="badge bg-danger"><?php echo $unread; ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($client['last_message_at'])): ?>
                                        <?php echo date('M d, Y h:i A', strtotime((string)$client['last_message_at'])); ?>
                                    <?php else: ?>
                                        <span class="text-muted">No activity</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="view.php?client_id=<?php echo $clientId; ?>" class="btn btn-sm btn-primary">
                                        <i class="fas fa-comments"></i> Open Chat
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

