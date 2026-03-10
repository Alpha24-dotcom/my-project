<?php
require_once '../../config/config.php';
requireRoles([3]);

$page_title = 'Invoices';

$db = (new Database())->getConnection();
ensureArchiveSchema($db);
ensureTableArchivable($db, 'invoices');
$currentRoleId = (int)(getCurrentUserRoleId() ?? 0);
$isHrUser = $currentRoleId === 3;

if ($isHrUser && isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $res = archiveRecord($db, 'invoices', $id, 'id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Invoice archived successfully'
        : ($res['error'] ?? 'Failed to archive invoice');
    header('Location: list.php');
    exit();
}

if ($isHrUser && isset($_GET['restore']) && is_numeric($_GET['restore'])) {
    $id = (int)$_GET['restore'];
    $res = restoreArchivedRecord($db, 'invoices', $id, 'id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Invoice restored successfully'
        : ($res['error'] ?? 'Failed to restore invoice');
    header('Location: list.php');
    exit();
}

$view = (($_GET['view'] ?? 'active') === 'archived') ? 'archived' : 'active';
$isArchived = $view === 'archived' ? 1 : 0;

$stmt = $db->query("
    SELECT i.*, c.name AS client_name,
           COALESCE((SELECT SUM(ii.total_price) FROM invoice_items ii WHERE ii.invoice_id = i.id), 0) AS computed_total
    FROM invoices i 
    LEFT JOIN clients c ON i.client_id = c.id 
    WHERE COALESCE(i.is_archived, 0) = " . (int)$isArchived . "
    ORDER BY i.invoice_date DESC
");
$invoices = $stmt->fetchAll();

include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Invoices</h1>
    <div class="d-flex gap-2">
        <div class="btn-group">
            <a href="list.php?view=active" class="btn btn-sm <?php echo $view === 'active' ? 'btn-primary' : 'btn-outline-primary'; ?>">Active</a>
            <a href="list.php?view=archived" class="btn btn-sm <?php echo $view === 'archived' ? 'btn-primary' : 'btn-outline-primary'; ?>">Archived</a>
        </div>
        <?php if ($isHrUser): ?>
            <a href="add.php" class="btn btn-primary"><i class="fas fa-plus"></i> Create Invoice</a>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Invoice #</th>
                        <th>Client</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Invoice Date</th>
                        <th>Due Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($invoices)): ?>
                        <tr><td colspan="7" class="text-center text-muted">No invoices found</td></tr>
                    <?php else: ?>
                        <?php foreach ($invoices as $inv): ?>
                            <tr>
                                <td>#<?php echo $inv['id']; ?></td>
                                <td><?php echo htmlspecialchars($inv['client_name'] ?? 'N/A'); ?></td>
                                <td>$<?php echo number_format((float)($inv['computed_total'] ?? 0), 2); ?></td>
                                <td><span class="badge status-<?php echo strtolower($inv['status'] ?? 'unpaid'); ?>"><?php echo htmlspecialchars($inv['status'] ?? 'Unpaid'); ?></span></td>
                                <td><?php echo $inv['invoice_date'] ? date('M d, Y', strtotime($inv['invoice_date'])) : 'N/A'; ?></td>
                                <td><?php echo $inv['due_date'] ? date('M d, Y', strtotime($inv['due_date'])) : 'N/A'; ?></td>
                                <td>
                                    <a href="view.php?id=<?php echo $inv['id']; ?>" class="btn btn-sm btn-info"><i class="fas fa-eye"></i></a>
                                    <?php if (strtolower((string)($inv['status'] ?? '')) === 'paid'): ?>
                                        <button type="button" class="btn btn-sm btn-secondary" disabled title="Paid invoice items are locked"><i class="fas fa-lock"></i></button>
                                    <?php else: ?>
                                        <a href="../invoice_items/list.php?invoice_id=<?php echo $inv['id']; ?>" class="btn btn-sm btn-secondary" title="Manage Items"><i class="fas fa-list"></i></a>
                                    <?php endif; ?>
                                    <?php if ($isHrUser): ?>
                                        <a href="edit.php?id=<?php echo $inv['id']; ?>" class="btn btn-sm btn-warning"><i class="fas fa-edit"></i></a>
                                        <?php if ($view === 'archived'): ?>
                                            <a href="?restore=<?php echo $inv['id']; ?>" class="btn btn-sm btn-success" title="Restore"><i class="fas fa-undo"></i></a>
                                        <?php else: ?>
                                            <a href="?delete=<?php echo $inv['id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Archive"><i class="fas fa-archive"></i></a>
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
