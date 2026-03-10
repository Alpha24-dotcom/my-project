<?php
require_once '../../config/config.php';
requireLogin();

$db = (new Database())->getConnection();

$id = $_GET['id'] ?? 0;
$stmt = $db->prepare("SELECT * FROM clients WHERE id = ?");
$stmt->execute([$id]);
$client = $stmt->fetch();

if (!$client) {
    $_SESSION['error_message'] = 'Client not found';
    header('Location: list.php');
    exit();
}

// Get related records
$stmt = $db->prepare("SELECT COUNT(*) as count FROM service_requests WHERE client_id = ?");
$stmt->execute([$id]);
$service_requests_count = $stmt->fetch()['count'];

$stmt = $db->prepare("SELECT COUNT(*) as count FROM projects WHERE client_id = ?");
$stmt->execute([$id]);
$projects_count = $stmt->fetch()['count'];

$stmt = $db->prepare("SELECT COUNT(*) as count FROM invoices WHERE client_id = ?");
$stmt->execute([$id]);
$invoices_count = $stmt->fetch()['count'];

$page_title = 'View Client';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Client Details</h5>
                <div>
                    <a href="edit.php?id=<?php echo $client['id']; ?>" class="btn btn-sm btn-warning">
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
                        <td><?php echo $client['id']; ?></td>
                    </tr>
                    <tr>
                        <th>Name:</th>
                        <td><?php echo htmlspecialchars($client['name']); ?></td>
                    </tr>
                    <tr>
                        <th>Email:</th>
                        <td><?php echo htmlspecialchars($client['email'] ?? 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <th>Phone:</th>
                        <td><?php echo htmlspecialchars($client['phone'] ?? 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <th>Address:</th>
                        <td><?php echo htmlspecialchars($client['address'] ?? 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <th>Notes:</th>
                        <td><?php echo nl2br(htmlspecialchars($client['notes'] ?? 'N/A')); ?></td>
                    </tr>
                    <tr>
                        <th>Created:</th>
                        <td><?php echo date('F d, Y H:i', strtotime($client['created_at'])); ?></td>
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
                <p><strong>Service Requests:</strong> <?php echo $service_requests_count; ?></p>
                <p><strong>Job Orders:</strong> <?php echo $projects_count; ?></p>
                <p><strong>Invoices:</strong> <?php echo $invoices_count; ?></p>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>




