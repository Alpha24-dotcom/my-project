<?php
require_once '../../config/config.php';
requireRoles([1]);
require_once '../../modules/users/_schema.php';

$db = (new Database())->getConnection();
ensureUsersAvailabilitySchema($db);

$id = $_GET['id'] ?? 0;
$stmt = $db->prepare("SELECT id, username, full_name, email, status, availability, created_at, updated_at FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();

if (!$user) {
    $_SESSION['error_message'] = 'User not found';
    header('Location: list.php');
    exit();
}

// Get user activity stats
$stmt = $db->prepare("SELECT COUNT(*) as count FROM audit_logs WHERE user_id = ?");
$stmt->execute([$id]);
$activity_count = $stmt->fetch()['count'];

// Get recent activity
$stmt = $db->prepare("SELECT * FROM audit_logs WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
$stmt->execute([$id]);
$recent_activity = $stmt->fetchAll();

$page_title = 'View User';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">User Details</h5>
                <div>
                    <a href="edit.php?id=<?php echo $user['id']; ?>" class="btn btn-sm btn-warning">
                        <i class="fas fa-edit"></i> Edit
                    </a>
                    <a href="list.php" class="btn btn-sm btn-secondary">
                        <i class="fas fa-arrow-left"></i> Back
                    </a>
                </div>
            </div>
            <div class="card-body">
                <table class="table">
                    <tr>
                        <th width="200">#:</th>
                        <td><?php echo $user['id']; ?></td>
                    </tr>
                    <tr>
                        <th>Username:</th>
                        <td><?php echo htmlspecialchars($user['username']); ?></td>
                    </tr>
                    <tr>
                        <th>Full Name:</th>
                        <td><?php echo htmlspecialchars($user['full_name'] ?? 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <th>Email:</th>
                        <td><?php echo htmlspecialchars($user['email'] ?? 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <th>Status:</th>
                        <td>
                            <?php if (($user['status'] ?? 'active') === 'archived'): ?>
                                <span class="badge bg-secondary">Archived</span>
                            <?php elseif (($user['status'] ?? 'active') === 'inactive'): ?>
                                <span class="badge bg-warning text-dark">Inactive</span>
                            <?php else: ?>
                                <span class="badge bg-success">Active</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Availability:</th>
                        <td>
                            <?php if (($user['availability'] ?? 'available') === 'busy'): ?>
                                <span class="badge bg-warning text-dark">Busy</span>
                            <?php elseif (($user['availability'] ?? 'available') === 'unavailable'): ?>
                                <span class="badge bg-danger">Unavailable</span>
                            <?php else: ?>
                                <span class="badge bg-success">Available</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Created:</th>
                        <td><?php echo date('F d, Y H:i', strtotime($user['created_at'])); ?></td>
                    </tr>
                    <tr>
                        <th>Last Updated:</th>
                        <td><?php echo $user['updated_at'] ? date('F d, Y H:i', strtotime($user['updated_at'])) : 'Never'; ?></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Statistics</h5>
            </div>
            <div class="card-body">
                <p><strong>Total Activities:</strong> <?php echo $activity_count; ?></p>
            </div>
        </div>
        
        <?php if (!empty($recent_activity)): ?>
        <div class="card mt-3">
            <div class="card-header">
                <h5 class="mb-0">Recent Activity</h5>
            </div>
            <div class="card-body">
                <div class="list-group list-group-flush">
                    <?php foreach ($recent_activity as $activity): ?>
                        <div class="list-group-item px-0 py-2">
                            <small class="text-muted"><?php echo date('M d, Y H:i', strtotime($activity['created_at'])); ?></small><br>
                            <strong><?php echo htmlspecialchars($activity['action']); ?></strong><br>
                            <small><?php echo htmlspecialchars($activity['description']); ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>





