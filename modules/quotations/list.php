<?php
require_once '../../config/config.php';
requireRoles([1, 3]);
require_once '../../modules/quotations/_schema.php';

$page_title = 'Quotations';

$db = (new Database())->getConnection();
if ($db instanceof PDO) {
    ensureQuotationsProjectUnique($db);
    ensureArchiveSchema($db);
    ensureTableArchivable($db, 'quotations');
}

$currentRoleId = (int)(getCurrentUserRoleId() ?? 0);
$isHrUser = $currentRoleId === 3;
$isAdminUser = $currentRoleId === 1 || $currentRoleId === 0;

if (isset($_GET['approve']) && is_numeric($_GET['approve']) && $isAdminUser) {
    $id = (int)$_GET['approve'];
    $fetch = $db->prepare("SELECT id, client_id, status FROM quotations WHERE id = ? LIMIT 1");
    $fetch->execute([$id]);
    $row = $fetch->fetch(PDO::FETCH_ASSOC);
    if (!$row || (string)($row['status'] ?? '') !== 'pending') {
        $_SESSION['error_message'] = 'Only pending quotations can be approved.';
    } else {
        $upd = $db->prepare("UPDATE quotations SET status = 'approved', updated_at = NOW() WHERE id = ? AND status = 'pending'");
        $upd->execute([$id]);
        if ($upd->rowCount() > 0) {
            notifyClientDocumentDelivery(
                $db,
                (int)($row['client_id'] ?? 0),
                'Quotation Approved',
                "Your quotation #{$id} has been approved by admin and is ready for review.",
                'quotation',
                'quotations',
                (int)$id
            );
            logAudit('update', "Admin approved quotation #{$id}", 'quotations', (int)$id);
            $_SESSION['success_message'] = 'Quotation approved.';
        } else {
            $_SESSION['error_message'] = 'Failed to approve quotation.';
        }
    }
    header('Location: list.php');
    exit();
}

if (isset($_GET['reject']) && is_numeric($_GET['reject']) && $isAdminUser) {
    $id = (int)$_GET['reject'];
    $fetch = $db->prepare("SELECT id, client_id, status FROM quotations WHERE id = ? LIMIT 1");
    $fetch->execute([$id]);
    $row = $fetch->fetch(PDO::FETCH_ASSOC);
    if (!$row || (string)($row['status'] ?? '') !== 'pending') {
        $_SESSION['error_message'] = 'Only pending quotations can be rejected.';
    } else {
        $upd = $db->prepare("UPDATE quotations SET status = 'rejected', updated_at = NOW() WHERE id = ? AND status = 'pending'");
        $upd->execute([$id]);
        if ($upd->rowCount() > 0) {
            notifyClientDocumentDelivery(
                $db,
                (int)($row['client_id'] ?? 0),
                'Quotation Rejected',
                "Your quotation #{$id} was rejected during admin confirmation. HR will update it.",
                'quotation',
                'quotations',
                (int)$id
            );
            logAudit('update', "Admin rejected quotation #{$id}", 'quotations', (int)$id);
            $_SESSION['success_message'] = 'Quotation rejected.';
        } else {
            $_SESSION['error_message'] = 'Failed to reject quotation.';
        }
    }
    header('Location: list.php');
    exit();
}

if ($isHrUser && isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $res = archiveRecord($db, 'quotations', $id, 'id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Quotation archived successfully'
        : ($res['error'] ?? 'Failed to archive quotation');
    header('Location: list.php');
    exit();
}

if ($isHrUser && isset($_GET['restore']) && is_numeric($_GET['restore'])) {
    $id = (int)$_GET['restore'];
    $res = restoreArchivedRecord($db, 'quotations', $id, 'id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Quotation restored successfully'
        : ($res['error'] ?? 'Failed to restore quotation');
    header('Location: list.php');
    exit();
}

$view = (($_GET['view'] ?? 'active') === 'archived') ? 'archived' : 'active';
$isArchived = $view === 'archived' ? 1 : 0;

$stmt = $db->query("
    SELECT q.*, c.name as client_name, p.name AS project_name
    FROM quotations q 
    LEFT JOIN clients c ON q.client_id = c.id 
    LEFT JOIN projects p ON q.project_id = p.id
    WHERE COALESCE(q.is_archived, 0) = " . (int)$isArchived . "
    ORDER BY q.created_at DESC
");
$quotations = $stmt->fetchAll();

include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Quotations</h1>
    <div class="d-flex gap-2">
        <div class="btn-group">
            <a href="list.php?view=active" class="btn btn-sm <?php echo $view === 'active' ? 'btn-primary' : 'btn-outline-primary'; ?>">Active</a>
            <a href="list.php?view=archived" class="btn btn-sm <?php echo $view === 'archived' ? 'btn-primary' : 'btn-outline-primary'; ?>">Archived</a>
        </div>
        <?php if ($isHrUser): ?>
            <a href="add.php" class="btn btn-primary"><i class="fas fa-plus"></i> Create Quotation</a>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Client</th>
                        <th>Job Order</th>
                        <th>Total Amount</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($quotations)): ?>
                        <tr><td colspan="7" class="text-center text-muted">No quotations found</td></tr>
                    <?php else: ?>
                        <?php foreach ($quotations as $q): ?>
                            <tr>
                                <td><?php echo $q['id']; ?></td>
                                <td><?php echo htmlspecialchars($q['client_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($q['project_name'] ?? '-'); ?></td>
                                <td>$<?php echo number_format($q['total_amount'] ?? 0, 2); ?></td>
                                <td><span class="badge status-<?php echo strtolower($q['status'] ?? 'pending'); ?>"><?php echo htmlspecialchars($q['status'] ?? 'Pending'); ?></span></td>
                                <td><?php echo date('M d, Y', strtotime($q['created_at'])); ?></td>
                                <td>
                                    <a href="view.php?id=<?php echo $q['id']; ?>" class="btn btn-sm btn-info"><i class="fas fa-eye"></i></a>
                                    <?php if ($isAdminUser): ?>
                                        <?php if ($view !== 'archived' && strtolower((string)($q['status'] ?? 'pending')) === 'pending'): ?>
                                            <a href="?approve=<?php echo $q['id']; ?>" class="btn btn-sm btn-success" title="Approve"><i class="fas fa-check"></i></a>
                                            <a href="?reject=<?php echo $q['id']; ?>" class="btn btn-sm btn-danger" title="Reject"><i class="fas fa-times"></i></a>
                                        <?php else: ?>
                                            <span class="text-muted small">Read only</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <a href="../quotation_items/list.php" class="btn btn-sm btn-secondary" title="Edit in Quotation Items"><i class="fas fa-list"></i></a>
                                        <?php if ($view === 'archived'): ?>
                                            <a href="?restore=<?php echo $q['id']; ?>" class="btn btn-sm btn-success" title="Restore"><i class="fas fa-undo"></i></a>
                                        <?php else: ?>
                                            <a href="?delete=<?php echo $q['id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Archive"><i class="fas fa-archive"></i></a>
                                        <?php endif; ?>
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
