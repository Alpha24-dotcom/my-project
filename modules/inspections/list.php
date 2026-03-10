<?php
require_once '../../config/config.php';
requireLogin();
require_once '../../modules/inspections/_schema.php';

$page_title = 'Inspections';

$db = (new Database())->getConnection();
ensureInspectionsSchema($db);
ensureInspectionReportingSchema($db);
ensureArchiveSchema($db);
ensureTableArchivable($db, 'inspections');

$currentRoleId = (int)(getCurrentUserRoleId() ?? 0);
$isStaffInspector = $currentRoleId === 4;
$currentUserId = (int)(getCurrentUserId() ?? 0);

if (!$isStaffInspector && isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $res = archiveRecord($db, 'inspections', $id, 'id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Inspection archived successfully'
        : ($res['error'] ?? 'Failed to archive inspection');
    header('Location: list.php');
    exit();
}

if (!$isStaffInspector && isset($_GET['restore']) && is_numeric($_GET['restore'])) {
    $id = (int)$_GET['restore'];
    $res = restoreArchivedRecord($db, 'inspections', $id, 'id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Inspection restored successfully'
        : ($res['error'] ?? 'Failed to restore inspection');
    header('Location: list.php');
    exit();
}

if ($isStaffInspector) {
    $view = 'active';
    $isArchived = 0;
} else {
    $view = (($_GET['view'] ?? 'active') === 'archived') ? 'archived' : 'active';
    $isArchived = $view === 'archived' ? 1 : 0;
}

$sql = "
    SELECT
        i.*,
        p.name AS project_name,
        c.name AS client_name,
        COALESCE(u.full_name, u.username) AS inspector_name,
        COALESCE(rep.full_name, rep.username) AS reported_by_name
    FROM inspections i
    LEFT JOIN projects p ON i.project_id = p.id
    LEFT JOIN clients c ON i.client_id = c.id
    LEFT JOIN users u ON i.inspector_id = u.id
    LEFT JOIN users rep ON i.reported_by = rep.id
    WHERE COALESCE(i.is_archived, 0) = :is_archived
";

if ($isStaffInspector) {
    $sql .= " AND i.inspector_id = :inspector_id";
}

$sql .= " ORDER BY i.inspection_date DESC, i.id DESC";

$stmt = $db->prepare($sql);
$stmt->bindValue(':is_archived', (int)$isArchived, PDO::PARAM_INT);
if ($isStaffInspector) {
    $stmt->bindValue(':inspector_id', (int)$currentUserId, PDO::PARAM_INT);
}
$stmt->execute();
$inspections = $stmt->fetchAll(PDO::FETCH_ASSOC);

include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="mb-1"><?php echo $isStaffInspector ? 'My Assigned Inspections' : 'Inspections'; ?></h1>
        <?php if ($isStaffInspector): ?>
            <p class="text-muted mb-0">Submit findings, tools needed, detailed materials/cost breakdown, and media evidence for your assigned inspections.</p>
        <?php endif; ?>
    </div>
    <?php if (!$isStaffInspector): ?>
        <div class="btn-group">
            <a href="list.php?view=active" class="btn btn-sm <?php echo $view === 'active' ? 'btn-primary' : 'btn-outline-primary'; ?>">Active</a>
            <a href="list.php?view=archived" class="btn btn-sm <?php echo $view === 'archived' ? 'btn-primary' : 'btn-outline-primary'; ?>">Archived</a>
        </div>
    <?php endif; ?>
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
                        <th>Inspection Date</th>
                        <th>Type</th>
                        <th>Personnel</th>
                        <th>Status</th>
                        <th>Report</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($inspections)): ?>
                        <tr><td colspan="9" class="text-center text-muted">No inspections found</td></tr>
                    <?php else: ?>
                        <?php foreach ($inspections as $i): ?>
                            <?php
                                $submittedAt = trim((string)($i['report_submitted_at'] ?? ''));
                                $hasReport = $submittedAt !== '';
                                $submittedBy = trim((string)($i['reported_by_name'] ?? ''));
                            ?>
                            <tr>
                                <td><?php echo (int)$i['id']; ?></td>
                                <td><?php echo htmlspecialchars($i['client_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($i['project_name'] ?? 'N/A'); ?></td>
                                <td><?php echo $i['inspection_date'] ? date('M d, Y', strtotime((string)$i['inspection_date'])) : 'N/A'; ?></td>
                                <td><?php echo htmlspecialchars($i['inspection_type'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($i['inspector_name'] ?? 'Unassigned'); ?></td>
                                <td><span class="badge status-<?php echo strtolower((string)($i['status'] ?? 'pending')); ?>"><?php echo htmlspecialchars($i['status'] ?? 'Pending'); ?></span></td>
                                <td>
                                    <?php if ($hasReport): ?>
                                        <span class="badge bg-success">Submitted</span>
                                        <div class="small text-muted mt-1">
                                            <?php echo date('M d, Y h:i A', strtotime($submittedAt)); ?>
                                            <?php if ($submittedBy !== ''): ?>
                                                <br>by <?php echo htmlspecialchars($submittedBy); ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Not submitted</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isStaffInspector): ?>
                                        <a href="<?php echo htmlspecialchars(appendPortalParam('report.php?id=' . (int)$i['id'], 'inspector')); ?>" class="btn btn-sm <?php echo $hasReport ? 'btn-outline-primary' : 'btn-primary'; ?>">
                                            <i class="fas fa-clipboard-check"></i> <?php echo $hasReport ? 'Update Report' : 'Submit Report'; ?>
                                        </a>
                                    <?php else: ?>
                                        <a href="edit.php?id=<?php echo (int)$i['id']; ?>" class="btn btn-sm btn-warning" title="Edit"><i class="fas fa-edit"></i></a>
                                        <?php if ($view === 'archived'): ?>
                                            <a href="?restore=<?php echo (int)$i['id']; ?>" class="btn btn-sm btn-success" title="Restore"><i class="fas fa-undo"></i></a>
                                        <?php else: ?>
                                            <a href="?delete=<?php echo (int)$i['id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Archive"><i class="fas fa-archive"></i></a>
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
