<?php
require_once '../../config/config.php';
requireRoles([1, 3]);
require_once '../../modules/labor_materials/_schema.php';

$db = (new Database())->getConnection();
ensureLaborMaterialsSchema($db);
ensureArchiveSchema($db);
ensureTableArchivable($db, 'labor_materials');
$col = getLaborMaterialsColumnMap($db);

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $res = archiveRecord($db, 'labor_materials', $id, $col['pk']);
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Labor/material record archived successfully'
        : ($res['error'] ?? 'Failed to archive labor/material record');
    header('Location: list.php');
    exit();
}

if (isset($_GET['restore']) && is_numeric($_GET['restore'])) {
    $id = (int)$_GET['restore'];
    $res = restoreArchivedRecord($db, 'labor_materials', $id, $col['pk']);
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Labor/material record restored successfully'
        : ($res['error'] ?? 'Failed to restore labor/material record');
    header('Location: list.php?view=archived');
    exit();
}

$view = (($_GET['view'] ?? 'active') === 'archived') ? 'archived' : 'active';
$isArchived = $view === 'archived' ? 1 : 0;
$orderCol = $col['has_created_at'] ? 'lm.created_at' : "lm.`{$col['pk']}`";

$query = "
    SELECT
        lm.`{$col['pk']}` AS material_id,
        lm.project_id,
        " . ($col['has_section_name'] ? "lm.section_name" : "NULL AS section_name") . ",
        lm.`{$col['name']}` AS item_name,
        lm.quantity,
        " . ($col['has_unit_label'] ? "lm.unit_label" : "'pcs' AS unit_label") . ",
        lm.`{$col['unit']}` AS unit_price,
        lm.`{$col['total']}` AS total_price,
        " . ($col['has_item_type'] ? "lm.item_type" : "'Materials' AS item_type") . ",
        " . ($col['has_responsibility'] ? "lm.responsibility" : "'Company' AS responsibility") . ",
        " . ($col['has_status'] ? "lm.status" : "'Ordered' AS status") . ",
        " . ($col['has_owner_supplied'] ? "lm.is_owner_supplied" : "0 AS is_owner_supplied") . ",
        " . ($col['has_sort_order'] ? "lm.sort_order" : "0 AS sort_order") . ",
        p.name AS project_name
    FROM labor_materials lm
    LEFT JOIN projects p ON lm.project_id = p.id
    WHERE COALESCE(lm.is_archived, 0) = ?
    ORDER BY " . ($col['has_section_name'] ? "COALESCE(lm.section_name,'')," : "") . " " . ($col['has_sort_order'] ? "lm.sort_order ASC," : "") . " {$orderCol} DESC
";

$stmt = $db->prepare($query);
$stmt->execute([$isArchived]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Labor & Materials';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Labor & Materials</h1>
    <div class="d-flex gap-2">
        <div class="btn-group">
            <a href="list.php?view=active" class="btn btn-sm <?php echo $view === 'active' ? 'btn-primary' : 'btn-outline-primary'; ?>">Active</a>
            <a href="list.php?view=archived" class="btn btn-sm <?php echo $view === 'archived' ? 'btn-primary' : 'btn-outline-primary'; ?>">Archived</a>
        </div>
        <a href="add.php" class="btn btn-primary">
            <i class="fas fa-plus"></i> Add Item
        </a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Job Order</th>
                        <th>Section</th>
                        <th>Item</th>
                        <th>Type</th>
                        <th class="text-end">Qty</th>
                        <th>Unit</th>
                        <th class="text-end">Unit Price</th>
                        <th class="text-end">Total</th>
                        <th>Billing</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr><td colspan="12" class="text-center text-muted">No labor/material records found</td></tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?php echo (int)$item['material_id']; ?></td>
                                <td><?php echo htmlspecialchars($item['project_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($item['section_name'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($item['item_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($item['item_type'] ?? 'Materials'); ?></td>
                                <td class="text-end"><?php echo number_format((float)$item['quantity'], 2); ?></td>
                                <td><?php echo htmlspecialchars($item['unit_label'] ?? 'pcs'); ?></td>
                                <td class="text-end"><?php echo number_format((float)$item['unit_price'], 2); ?></td>
                                <td class="text-end"><?php echo number_format((float)$item['total_price'], 2); ?></td>
                                <td>
                                    <?php if ((int)($item['is_owner_supplied'] ?? 0) === 1 || (string)($item['responsibility'] ?? '') === 'Client'): ?>
                                        <span class="badge bg-secondary">Owner Supplied</span>
                                    <?php else: ?>
                                        <span class="badge bg-primary">Billable</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge status-<?php echo strtolower((string)($item['status'] ?? 'ordered')); ?>">
                                        <?php echo htmlspecialchars($item['status'] ?? 'Ordered'); ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="edit.php?id=<?php echo (int)$item['material_id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($view === 'archived'): ?>
                                        <a href="?restore=<?php echo (int)$item['material_id']; ?>" class="btn btn-sm btn-success" title="Restore"><i class="fas fa-undo"></i></a>
                                    <?php else: ?>
                                        <a href="?delete=<?php echo (int)$item['material_id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Archive"><i class="fas fa-archive"></i></a>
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
