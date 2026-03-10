<?php
require_once '../../config/config.php';
requireLogin();
require_once '../../modules/projects/_schema.php';
require_once '../../modules/service_requests/_schema.php';

$page_title = 'Service Requests';

$db = (new Database())->getConnection();
ensureProjectsServiceRequestLink($db);
ensureServiceRequestsSchema($db);
ensureServiceRequestAttachmentsSchema($db);
ensureArchiveSchema($db);
ensureTableArchivable($db, 'service_requests');

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $res = archiveRecord($db, 'service_requests', $id, 'id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Service request archived successfully'
        : ($res['error'] ?? 'Failed to archive service request');
    header('Location: list.php');
    exit();
}

if (isset($_GET['restore']) && is_numeric($_GET['restore'])) {
    $id = (int)$_GET['restore'];
    $res = restoreArchivedRecord($db, 'service_requests', $id, 'id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Service request restored successfully'
        : ($res['error'] ?? 'Failed to restore service request');
    header('Location: list.php');
    exit();
}

if (isset($_GET['purge']) && is_numeric($_GET['purge'])) {
    $id = (int)$_GET['purge'];

    $check = $db->prepare("SELECT id, is_archived FROM service_requests WHERE id = ? LIMIT 1");
    $check->execute([$id]);
    $target = $check->fetch(PDO::FETCH_ASSOC);

    if (!$target) {
        $_SESSION['error_message'] = 'Service request not found.';
        header('Location: list.php?view=archived');
        exit();
    }

    if ((int)($target['is_archived'] ?? 0) !== 1) {
        $_SESSION['error_message'] = 'Archive the service request first before permanent delete.';
        header('Location: list.php');
        exit();
    }

    $filePaths = [];
    $ownsTx = !$db->inTransaction();
    if ($ownsTx) {
        $db->beginTransaction();
    }

    try {
        $attStmt = $db->prepare("SELECT file_path FROM service_request_attachments WHERE service_request_id = ?");
        $attStmt->execute([$id]);
        $attachmentRows = $attStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($attachmentRows as $att) {
            $path = trim((string)($att['file_path'] ?? ''));
            if ($path !== '') {
                $filePaths[] = ROOT_PATH . ltrim($path, '/\\');
            }
        }

        // Detach related projects before hard-delete (also safe with FK ON DELETE SET NULL).
        $db->prepare("UPDATE projects SET service_request_id = NULL WHERE service_request_id = ?")->execute([$id]);

        $db->prepare("DELETE FROM service_request_attachments WHERE service_request_id = ?")->execute([$id]);

        // Optional registry cleanup if table exists in this deployment.
        try {
            $db->prepare("DELETE FROM file_attachments WHERE entity_type = 'service_request' AND entity_id = ?")->execute([$id]);
        } catch (Throwable $e) {
            // ignore if table is unavailable
        }

        $db->prepare("DELETE FROM archived_records WHERE table_name = 'service_requests' AND primary_key_name = 'id' AND record_id = ?")->execute([$id]);

        $del = $db->prepare("DELETE FROM service_requests WHERE id = ? AND COALESCE(is_archived, 0) = 1");
        $del->execute([$id]);

        if ((int)$del->rowCount() < 1) {
            throw new RuntimeException('Delete failed.');
        }

        if ($ownsTx) {
            $db->commit();
        }

        foreach ($filePaths as $absPath) {
            if (is_file($absPath)) {
                @unlink($absPath);
            }
        }

        try {
            logAudit('delete', "Permanently deleted service request #$id", 'service_requests', $id);
        } catch (Throwable $e) {
            // ignore audit failures
        }

        $_SESSION['success_message'] = 'Service request permanently deleted.';
    } catch (Throwable $e) {
        if ($ownsTx && $db->inTransaction()) {
            $db->rollBack();
        }
        $_SESSION['error_message'] = 'Failed to permanently delete service request.';
    }

    header('Location: list.php?view=archived');
    exit();
}

$search = $_GET['search'] ?? '';
$view = (($_GET['view'] ?? 'active') === 'archived') ? 'archived' : 'active';
$isArchived = $view === 'archived' ? 1 : 0;
$listReturnUrl = 'list.php?view=' . urlencode($view);
if (!empty($search)) {
    $listReturnUrl .= '&search=' . urlencode($search);
}
$query = "
    SELECT
        sr.*,
        c.name AS client_name,
        c.email AS client_email,
        c.address AS client_address,
        p.id AS project_id,
        p.name AS project_name,
        (
            SELECT COUNT(*)
            FROM service_request_attachments sra
            WHERE sra.service_request_id = sr.id
        ) AS attachment_count,
        (
            SELECT sra.id
            FROM service_request_attachments sra
            WHERE sra.service_request_id = sr.id
            ORDER BY sra.uploaded_at DESC, sra.id DESC
            LIMIT 1
        ) AS latest_attachment_id
    FROM service_requests sr
    LEFT JOIN clients c ON sr.client_id = c.id
    LEFT JOIN projects p ON p.service_request_id = sr.id
    WHERE COALESCE(sr.is_archived, 0) = ?
";
$params = [$isArchived];

if (!empty($search)) {
    $query .= " AND (sr.service_type LIKE ? OR sr.description LIKE ? OR c.name LIKE ? OR c.email LIKE ? OR sr.requester_name LIKE ? OR sr.requester_email LIKE ?)";
    $searchParam = "%$search%";
    $params = [$isArchived, $searchParam, $searchParam, $searchParam, $searchParam, $searchParam, $searchParam];
}

$query .= " ORDER BY sr.created_at ASC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$requests = $stmt->fetchAll();
$activeProjectDisplayMap = getProjectDisplayMap($db, true);

include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Service Requests</h1>
    <div class="btn-group">
        <a href="list.php?view=active" class="btn btn-sm <?php echo $view === 'active' ? 'btn-primary' : 'btn-outline-primary'; ?>">Active</a>
        <a href="list.php?view=archived" class="btn btn-sm <?php echo $view === 'archived' ? 'btn-primary' : 'btn-outline-primary'; ?>">Archived</a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form method="GET" class="mb-3">
            <input type="hidden" name="view" value="<?php echo htmlspecialchars($view); ?>">
            <div class="row g-2 align-items-center">
                <div class="col-md-7 col-lg-6">
                    <input type="text" name="search" class="form-control" placeholder="Search..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-3 col-lg-2">
                    <button type="submit" class="btn btn-secondary w-100"><i class="fas fa-search"></i> Search</button>
                </div>
                <?php if (!empty($search)): ?>
                    <div class="col-md-2 col-lg-2"><a href="list.php?view=<?php echo htmlspecialchars($view); ?>" class="btn btn-outline-secondary w-100">Clear</a></div>
                <?php endif; ?>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover align-middle service-requests-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Client</th>
                        <th>Email</th>
                        <th>Service Type</th>
                        <th>Description</th>
                        <th>Address</th>
                        <th>Job Order</th>
                        <th>Files</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($requests)): ?>
                        <tr><td colspan="11" class="text-center text-muted">No service requests found</td></tr>
                    <?php else: ?>
                        <?php foreach ($requests as $idx => $req): ?>
                            <?php
                                $address = trim((string)($req['address'] ?? ''));
                                if ($address === '') {
                                    $address = trim((string)($req['client_address'] ?? ''));
                                }
                                $mapUrl = $address !== '' ? ('https://www.google.com/maps/search/?api=1&query=' . rawurlencode($address)) : '';
                                $addressShort = $address !== '' ? (mb_strlen($address) > 40 ? (mb_substr($address, 0, 40) . '...') : $address) : '-';
                                $projectId = (int)($req['project_id'] ?? 0);
                                $displayProjectId = $projectId > 0
                                    ? (int)($activeProjectDisplayMap[$projectId] ?? 0)
                                    : 0;
                                $projectName = trim((string)($req['project_name'] ?? ''));
                                if (
                                    $displayProjectId > 0
                                    && preg_match('/^Service Request #\d+\s*-\s*/i', $projectName)
                                ) {
                                    $projectName = preg_replace(
                                        '/^Service Request #\d+\s*-\s*/i',
                                        'Job Order #' . $displayProjectId . ' - ',
                                        $projectName
                                    ) ?? $projectName;
                                } elseif (
                                    $displayProjectId > 0
                                    && preg_match('/^Job Order\s*-\s*/i', $projectName)
                                ) {
                                    $projectName = preg_replace(
                                        '/^Job Order\s*-\s*/i',
                                        'Job Order #' . $displayProjectId . ' - ',
                                        $projectName
                                    ) ?? $projectName;
                                }
                                $status = strtolower((string)($req['status'] ?? 'pending'));
                                $attachmentCount = (int)($req['attachment_count'] ?? 0);
                                $latestAttachmentId = (int)($req['latest_attachment_id'] ?? 0);
                                $attachmentViewerUrl = $latestAttachmentId > 0
                                    ? ('view_attachment.php?attachment_id=' . $latestAttachmentId . '&return=' . urlencode($listReturnUrl))
                                    : '';
                                $serviceType = trim((string)($req['service_type'] ?? 'N/A'));
                                if ($serviceType !== '' && $serviceType !== 'N/A') {
                                    $serviceType = ucwords(strtolower(preg_replace('/[_-]+/', ' ', $serviceType)));
                                }
                                $description = trim((string)($req['description'] ?? ''));
                                $descriptionShort = $description !== '' ? (mb_strlen($description) > 70 ? (mb_substr($description, 0, 70) . '...') : $description) : '-';
                            ?>
                            <tr>
                                <td class="text-nowrap"><?php echo (int)$idx + 1; ?></td>
                                <td class="col-client">
                                    <?php
                                        $displayName = trim((string)($req['client_name'] ?? ''));
                                        if ($displayName === '') {
                                            $displayName = trim((string)($req['requester_name'] ?? ''));
                                        }
                                    ?>
                                    <?php echo $displayName !== '' ? htmlspecialchars($displayName) : 'N/A'; ?>
                                </td>
                                <td class="col-email">
                                    <?php
                                        $displayEmail = trim((string)($req['client_email'] ?? ''));
                                        if ($displayEmail === '') {
                                            $displayEmail = trim((string)($req['requester_email'] ?? ''));
                                        }
                                    ?>
                                    <?php if ($displayEmail !== ''): ?>
                                        <a href="mailto:<?php echo htmlspecialchars($displayEmail); ?>" class="cell-ellipsis d-inline-block" title="<?php echo htmlspecialchars($displayEmail); ?>">
                                            <?php echo htmlspecialchars($displayEmail); ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-service" title="<?php echo htmlspecialchars($serviceType); ?>">
                                    <span class="cell-ellipsis"><?php echo htmlspecialchars($serviceType); ?></span>
                                </td>
                                <td class="col-description" title="<?php echo htmlspecialchars($description); ?>">
                                    <span class="cell-ellipsis"><?php echo htmlspecialchars($descriptionShort); ?></span>
                                </td>
                                <td class="col-address" title="<?php echo htmlspecialchars($address); ?>">
                                    <?php echo htmlspecialchars($addressShort); ?>
                                </td>
                                <td class="col-project">
                                    <?php if ($projectId > 0): ?>
                                        <a class="btn btn-sm btn-outline-success" href="<?php echo BASE_URL; ?>modules/projects/edit.php?id=<?php echo $projectId; ?>" title="Open Job Order">
                                            #<?php echo $displayProjectId > 0 ? $displayProjectId : $projectId; ?>
                                        </a>
                                        <?php if ($projectName !== ''): ?>
                                            <div class="small text-muted mt-1 cell-ellipsis" title="<?php echo htmlspecialchars($projectName); ?>"><?php echo htmlspecialchars($projectName); ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?php if ($status === 'pending'): ?>
                                            <span class="badge bg-secondary">Awaiting approval</span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap">
                                    <?php if ($attachmentCount > 0): ?>
                                        <?php if ($attachmentCount === 1 && $attachmentViewerUrl !== ''): ?>
                                            <a
                                                href="<?php echo htmlspecialchars($attachmentViewerUrl); ?>"
                                                class="btn btn-sm btn-outline-primary"
                                                title="Open uploaded file"
                                            >
                                                <i class="fas fa-paperclip me-1"></i><?php echo $attachmentCount; ?>
                                            </a>
                                        <?php else: ?>
                                            <a href="edit.php?id=<?php echo $req['id']; ?>&return=<?php echo urlencode($listReturnUrl); ?>#client-attachments" class="btn btn-sm btn-outline-primary" title="View attachments">
                                                <i class="fas fa-paperclip me-1"></i><?php echo $attachmentCount; ?>
                                            </a>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap"><span class="badge status-<?php echo strtolower($req['status'] ?? 'pending'); ?>"><?php echo htmlspecialchars($req['status'] ?? 'Pending'); ?></span></td>
                                <td class="text-nowrap"><?php echo date('M d, Y', strtotime($req['created_at'])); ?></td>
                                <td class="text-nowrap">
                                    <div class="action-buttons">
                                    <a href="edit.php?id=<?php echo $req['id']; ?>&return=<?php echo urlencode($listReturnUrl); ?>" class="btn btn-sm btn-warning"><i class="fas fa-edit"></i></a>
                                    <?php if ($mapUrl): ?>
                                        <a href="<?php echo htmlspecialchars($mapUrl); ?>" class="btn btn-sm btn-info" rel="noopener noreferrer" title="View on Map"><i class="fas fa-map-marked-alt"></i></a>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-info" title="No address provided" disabled><i class="fas fa-map-marked-alt"></i></button>
                                    <?php endif; ?>
                                    <?php if ($view === 'archived'): ?>
                                        <a href="?restore=<?php echo $req['id']; ?>" class="btn btn-sm btn-success" title="Restore"><i class="fas fa-undo"></i></a>
                                        <a
                                            href="?purge=<?php echo $req['id']; ?>"
                                            class="btn btn-sm btn-danger"
                                            title="Permanently Delete"
                                            onclick="return confirm('Permanently delete this archived service request? This cannot be undone.');"
                                        ><i class="fas fa-trash-alt"></i></a>
                                    <?php else: ?>
                                        <a href="?delete=<?php echo $req['id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Archive"><i class="fas fa-archive"></i></a>
                                    <?php endif; ?>
                                    </div>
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
