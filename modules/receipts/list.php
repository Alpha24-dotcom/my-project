<?php
require_once '../../config/config.php';
requireRoles([3]);
require_once '../../modules/receipts/_schema.php';

$page_title = 'Receipts';

$db = (new Database())->getConnection();
ensureReceiptsSchema($db);
ensureArchiveSchema($db);
ensureTableArchivable($db, 'receipts');
$currentRoleId = (int)(getCurrentUserRoleId() ?? 0);
$isHrUser = $currentRoleId === 3;

if ($isHrUser && isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    $res = archiveRecord($db, 'receipts', $id, 'receipt_id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Receipt archived successfully.'
        : ($res['error'] ?? 'Failed to archive receipt.');
    header('Location: list.php');
    exit();
}

if ($isHrUser && isset($_GET['restore']) && is_numeric($_GET['restore'])) {
    $id = (int) $_GET['restore'];
    $res = restoreArchivedRecord($db, 'receipts', $id, 'receipt_id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Receipt restored successfully.'
        : ($res['error'] ?? 'Failed to restore receipt.');
    header('Location: list.php?view=archived');
    exit();
}

$view = (($_GET['view'] ?? 'active') === 'archived') ? 'archived' : 'active';
$isArchived = $view === 'archived' ? 1 : 0;

$query = "
    SELECT r.receipt_id, r.payment_id, r.receipt_date, r.amount, r.receipt_number,
           c.name AS client_name
    FROM receipts r
    LEFT JOIN payments p ON r.payment_id = p.id
    LEFT JOIN clients c ON p.client_id = c.id
    WHERE COALESCE(r.is_archived, 0) = " . (int)$isArchived . "
    ORDER BY r.receipt_date DESC
";

$receipts = $db->query($query)->fetchAll();

include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Receipts</h1>
    <div class="d-flex gap-2">
        <div class="btn-group">
            <a href="list.php?view=active" class="btn btn-sm <?php echo $view === 'active' ? 'btn-primary' : 'btn-outline-primary'; ?>">Active</a>
            <a href="list.php?view=archived" class="btn btn-sm <?php echo $view === 'archived' ? 'btn-primary' : 'btn-outline-primary'; ?>">Archived</a>
        </div>
        <?php if ($isHrUser): ?>
            <a href="add.php" class="btn btn-primary"><i class="fas fa-plus"></i> Add Receipt</a>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Receipt #</th>
                        <th>Client</th>
                        <th>Payment</th>
                        <th>Date</th>
                        <th class="text-end">Amount</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($receipts)): ?>
                        <tr><td colspan="7" class="text-center text-muted">No receipts found</td></tr>
                    <?php else: ?>
                        <?php foreach ($receipts as $receipt): ?>
                            <tr>
                                <td><?php echo (int) $receipt['receipt_id']; ?></td>
                                <td><?php echo htmlspecialchars($receipt['receipt_number'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($receipt['client_name'] ?? 'N/A'); ?></td>
                                <td>#<?php echo (int) $receipt['payment_id']; ?></td>
                                <td><?php echo $receipt['receipt_date'] ? date('M d, Y', strtotime($receipt['receipt_date'])) : '-'; ?></td>
                                <td class="text-end"><?php echo number_format((float) $receipt['amount'], 2); ?></td>
                                <td>
                                    <?php if ($isHrUser): ?>
                                        <a href="edit.php?id=<?php echo (int) $receipt['receipt_id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <?php if ($view === 'archived'): ?>
                                            <a href="?restore=<?php echo (int) $receipt['receipt_id']; ?>" class="btn btn-sm btn-success" title="Restore"><i class="fas fa-undo"></i></a>
                                        <?php else: ?>
                                            <a href="?delete=<?php echo (int) $receipt['receipt_id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Archive"><i class="fas fa-archive"></i></a>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted small">Read only</span>
                                    <?php endif; ?>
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
