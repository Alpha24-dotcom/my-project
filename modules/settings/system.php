<?php
require_once '../../config/config.php';
requireRoles([1]);

$page_title = 'System Settings';
include '../../includes/header.php';

$db = (new Database())->getConnection();

// Get system information
$system_info = [
    'php_version' => PHP_VERSION,
    'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
    'database_version' => 'MySQL/MariaDB',
    'current_time' => date('Y-m-d H:i:s'),
    'timezone' => date_default_timezone_get()
];

// Get database stats
$stats = [];
$stmt = $db->query("SELECT COUNT(*) as count FROM clients");
$stats['clients'] = $stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM users");
$stats['users'] = $stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM projects");
$stats['projects'] = $stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM invoices");
$stats['invoices'] = $stmt->fetch()['count'];

$stmt = $db->query("SELECT SUM(amount) as total FROM payments WHERE status = 'completed'");
$stats['total_revenue'] = $stmt->fetch()['total'] ?? 0;

// Get database size (approximate)
$stmt = $db->query("SELECT 
    ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS 'size_mb'
    FROM information_schema.tables 
    WHERE table_schema = 'wrplumb'");
$db_size = $stmt->fetch();
$stats['database_size'] = $db_size['size_mb'] ?? 0;
?>

<div class="row mb-4">
    <div class="col-12">
        <h1><i class="fas fa-cog"></i> System Settings</h1>
    </div>
</div>

<div class="row">
    <div class="col-md-12 mb-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-chart-pie"></i> System Statistics</h5>
            </div>
            <div class="card-body">
                <table class="table">
                    <tr>
                        <th width="200">Total Users:</th>
                        <td><?php echo $stats['users']; ?></td>
                    </tr>
                    <tr>
                        <th>Total Clients:</th>
                        <td><?php echo $stats['clients']; ?></td>
                    </tr>
                    <tr>
                        <th>Total Job Orders:</th>
                        <td><?php echo $stats['projects']; ?></td>
                    </tr>
                    <tr>
                        <th>Total Invoices:</th>
                        <td><?php echo $stats['invoices']; ?></td>
                    </tr>
                    <tr>
                        <th>Total Revenue:</th>
                        <td>$<?php echo number_format($stats['total_revenue'], 2); ?></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-database"></i> Database Operations</h5>
            </div>
            <div class="card-body">
                <p class="text-muted">Database management and backup options</p>
                <div class="d-grid gap-2">
                    <a href="<?php echo BASE_URL; ?>modules/settings/export_data.php" class="btn btn-secondary">
                        <i class="fas fa-file-export"></i> Export All Data (CSV)
                    </a>
                    <a href="<?php echo url('reports'); ?>" class="btn btn-primary">
                        <i class="fas fa-database"></i> Open All Data View
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-shield-alt"></i> Security</h5>
            </div>
            <div class="card-body">
                <p class="text-muted">Security settings and audit information</p>
                <div class="d-grid gap-2">
                    <a href="<?php echo BASE_URL; ?>modules/audit_logs/list.php" class="btn btn-info">
                        <i class="fas fa-history"></i> View Audit Logs
                    </a>
                    <a href="<?php echo BASE_URL; ?>modules/users/list.php" class="btn btn-warning">
                        <i class="fas fa-users-cog"></i> Manage Users
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-building"></i> Company Information</h5>
            </div>
            <div class="card-body">
                <p class="text-muted">Update company details that appear on contracts, invoices, and quotations.</p>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> 
                    <strong>Note:</strong> Company information is currently hardcoded in contract templates.
                    To update, edit the contract.php file in the job orders module.
                </div>
                <table class="table">
                    <tr>
                        <th width="200">Company Name:</th>
                        <td>WRPlumb</td>
                    </tr>
                    <tr>
                        <th>Address:</th>
                        <td>123 Plumbing Street, Metro City, Philippines</td>
                    </tr>
                    <tr>
                        <th>Phone:</th>
                        <td>(000) 000-0000</td>
                    </tr>
                    <tr>
                        <th>Email:</th>
                        <td>info@wrplumb.com</td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>




