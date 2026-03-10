<?php
require_once '../../config/config.php';
requireRoles([1]);

$page_title = 'Audit Logs';
include '../../includes/header.php';

$db = (new Database())->getConnection();

$search = $_GET['search'] ?? '';
$query = "
    SELECT al.*, u.username, u.role_id, r.role_name
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    LEFT JOIN roles r ON u.role_id = r.role_id
";
$params = [];

if (!empty($search)) {
    $query .= " WHERE al.action LIKE ? OR al.description LIKE ? OR u.username LIKE ? OR r.role_name LIKE ?";
    $searchParam = "%$search%";
    $params = [$searchParam, $searchParam, $searchParam, $searchParam];
}

$query .= " ORDER BY al.created_at DESC LIMIT 500";
$stmt = $db->prepare($query);
$stmt->execute($params);
$logs = $stmt->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Audit Logs</h1>
</div>

<div class="card">
    <div class="card-body">
        <form method="GET" class="mb-3">
            <div class="row">
                <div class="col-md-6">
                    <input type="text" name="search" class="form-control" placeholder="Search by action, description, or username..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-secondary"><i class="fas fa-search"></i> Search</button>
                </div>
                <?php if (!empty($search)): ?>
                    <div class="col-md-2">
                        <a href="list.php" class="btn btn-outline-secondary">Clear</a>
                    </div>
                <?php endif; ?>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover table-sm">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>User</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>Table</th>
                        <th>Record #</th>
                        <th>Date & Time</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="7" class="text-center text-muted">No audit logs found</td></tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?php echo $log['id']; ?></td>
                                <td>
                                    <?php
                                        $username = $log['username'] ?? null;
                                        $roleName = $log['role_name'] ?? null;
                                        if ($username) {
                                            echo htmlspecialchars($username);
                                            if ($roleName) {
                                                echo ' <span class="text-muted">(' . htmlspecialchars($roleName) . ')</span>';
                                            }
                                        } elseif ($log['user_id']) {
                                            echo 'Deleted User';
                                        } else {
                                            echo 'System';
                                        }
                                    ?>
                                </td>
                                <td><span class="badge bg-info"><?php echo htmlspecialchars($log['action']); ?></span></td>
                                <td><?php echo htmlspecialchars($log['description']); ?></td>
                                <td><?php echo htmlspecialchars($log['table_name'] ?? 'N/A'); ?></td>
                                <td><?php echo $log['record_id'] ?? 'N/A'; ?></td>
                                <td><?php echo date('M d, Y H:i:s', strtotime($log['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>





