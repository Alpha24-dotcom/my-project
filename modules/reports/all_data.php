<?php
require_once '../../config/config.php';
requireRoles([1]);

$page_title = 'All Data - Admin View';
include '../../includes/header.php';

$db = (new Database())->getConnection();

// Get all data
// Clients
$stmt = $db->query("SELECT * FROM clients ORDER BY created_at DESC");
$clients = $stmt->fetchAll();

// Service Requests
$stmt = $db->query("
    SELECT sr.*, c.name as client_name 
    FROM service_requests sr 
    LEFT JOIN clients c ON sr.client_id = c.id 
    ORDER BY sr.created_at DESC
");
$service_requests = $stmt->fetchAll();

// Quotations
$stmt = $db->query("
    SELECT q.*, c.name as client_name 
    FROM quotations q 
    LEFT JOIN clients c ON q.client_id = c.id 
    ORDER BY q.created_at DESC
");
$quotations = $stmt->fetchAll();

// Job Orders
$stmt = $db->query("
    SELECT p.*, c.name as client_name 
    FROM projects p 
    LEFT JOIN clients c ON p.client_id = c.id 
    ORDER BY p.created_at DESC
");
$projects = $stmt->fetchAll();

// Inspections
$stmt = $db->query("
    SELECT i.*, c.name as client_name, pr.name as project_name 
    FROM inspections i 
    LEFT JOIN clients c ON i.client_id = c.id 
    LEFT JOIN projects pr ON i.project_id = pr.id 
    ORDER BY i.created_at DESC
");
$inspections = $stmt->fetchAll();

// Invoices
$stmt = $db->query("
    SELECT inv.*, c.name as client_name 
    FROM invoices inv 
    LEFT JOIN clients c ON inv.client_id = c.id 
    ORDER BY inv.created_at DESC
");
$invoices = $stmt->fetchAll();

// Payments
$stmt = $db->query("
    SELECT p.*, c.name as client_name, inv.id as invoice_number 
    FROM payments p 
    LEFT JOIN clients c ON p.client_id = c.id 
    LEFT JOIN invoices inv ON p.invoice_id = inv.id 
    ORDER BY p.created_at DESC
");
$payments = $stmt->fetchAll();

// Get quotation items
$quotation_items = [];
if (!empty($quotations)) {
    $quotation_ids = array_column($quotations, 'id');
    $placeholders = implode(',', array_fill(0, count($quotation_ids), '?'));
    $stmt = $db->prepare("SELECT * FROM quotation_items WHERE quotation_id IN ($placeholders) ORDER BY quotation_id, id");
    $stmt->execute($quotation_ids);
    $quotation_items = $stmt->fetchAll();
}

// Statistics
$stats = [
    'total_clients' => count($clients),
    'total_service_requests' => count($service_requests),
    'pending_service_requests' => count(array_filter($service_requests, fn($r) => $r['status'] == 'pending')),
    'total_quotations' => count($quotations),
    'pending_quotations' => count(array_filter($quotations, fn($q) => $q['status'] == 'pending')),
    'total_projects' => count($projects),
    'active_projects' => count(array_filter($projects, fn($p) => $p['status'] == 'active')),
    'total_inspections' => count($inspections),
    'total_invoices' => count($invoices),
    'unpaid_invoices' => count(array_filter($invoices, fn($i) => in_array($i['status'], ['unpaid', 'partial']))),
    'total_payments' => count($payments),
    'total_revenue' => array_sum(array_column($payments, 'amount'))
];
?>

<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center">
            <h1><i class="fas fa-database"></i> All Data - Admin View</h1>
            <div>
                <button onclick="window.print()" class="btn btn-secondary">
                    <i class="fas fa-print"></i> Print Report
                </button>
                <a href="<?php echo BASE_URL; ?>admin/dashboard.html" class="btn btn-primary">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
        </div>
        <p class="text-muted">Complete overview of all system data</p>
    </div>
</div>

<!-- Summary Statistics -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-chart-bar"></i> Summary Statistics</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3 mb-3">
                        <div class="border rounded p-3 text-center">
                            <h3 class="text-primary"><?php echo $stats['total_clients']; ?></h3>
                            <small class="text-muted">Total Clients</small>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="border rounded p-3 text-center">
                            <h3 class="text-info"><?php echo $stats['total_service_requests']; ?></h3>
                            <small class="text-muted">Service Requests</small>
                            <br><small class="text-warning"><?php echo $stats['pending_service_requests']; ?> Pending</small>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="border rounded p-3 text-center">
                            <h3 class="text-success"><?php echo $stats['total_projects']; ?></h3>
                            <small class="text-muted">Job Orders</small>
                            <br><small class="text-info"><?php echo $stats['active_projects']; ?> Active</small>
                        </div>
                    </div>
                    <div class="col-md-3 mb-3">
                        <div class="border rounded p-3 text-center">
                            <h3 class="text-danger">$<?php echo number_format($stats['total_revenue'], 2); ?></h3>
                            <small class="text-muted">Total Revenue</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Clients Section -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-users"></i> All Clients (<?php echo count($clients); ?>)</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Address</th>
                                <th>Created</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($clients)): ?>
                                <tr><td colspan="6" class="text-center text-muted">No clients found</td></tr>
                            <?php else: ?>
                                <?php foreach ($clients as $client): ?>
                                    <tr>
                                        <td><?php echo $client['id']; ?></td>
                                        <td><?php echo htmlspecialchars($client['name']); ?></td>
                                        <td><?php echo htmlspecialchars($client['email'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($client['phone'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars(substr($client['address'] ?? 'N/A', 0, 30)); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($client['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Service Requests Section -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-tools"></i> All Service Requests (<?php echo count($service_requests); ?>)</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Client</th>
                                <th>Service Type</th>
                                <th>Status</th>
                                <th>Priority</th>
                                <th>Created</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($service_requests)): ?>
                                <tr><td colspan="6" class="text-center text-muted">No service requests found</td></tr>
                            <?php else: ?>
                                <?php foreach ($service_requests as $sr): ?>
                                    <?php
                                        $serviceType = trim((string)($sr['service_type'] ?? ''));
                                        if ($serviceType !== '') {
                                            $serviceType = ucwords(strtolower(preg_replace('/[_-]+/', ' ', $serviceType)));
                                        }
                                    ?>
                                    <tr>
                                        <td><?php echo $sr['id']; ?></td>
                                        <td><?php echo htmlspecialchars($sr['client_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($serviceType); ?></td>
                                        <td><span class="badge status-<?php echo strtolower($sr['status']); ?>"><?php echo htmlspecialchars($sr['status']); ?></span></td>
                                        <td><span class="badge bg-secondary"><?php echo htmlspecialchars($sr['priority']); ?></span></td>
                                        <td><?php echo date('M d, Y', strtotime($sr['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Quotations Section -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-file-invoice-dollar"></i> All Quotations (<?php echo count($quotations); ?>)</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Client</th>
                                <th>Total Amount</th>
                                <th>Status</th>
                                <th>Created</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($quotations)): ?>
                                <tr><td colspan="5" class="text-center text-muted">No quotations found</td></tr>
                            <?php else: ?>
                                <?php foreach ($quotations as $q): ?>
                                    <tr>
                                        <td><?php echo $q['id']; ?></td>
                                        <td><?php echo htmlspecialchars($q['client_name'] ?? 'N/A'); ?></td>
                                        <td>$<?php echo number_format($q['total_amount'], 2); ?></td>
                                        <td><span class="badge status-<?php echo strtolower($q['status']); ?>"><?php echo htmlspecialchars($q['status']); ?></span></td>
                                        <td><?php echo date('M d, Y', strtotime($q['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Job Orders Section -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-project-diagram"></i> All Job Orders (<?php echo count($projects); ?>)</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Name</th>
                                <th>Client</th>
                                <th>Status</th>
                                <th>Start Date</th>
                                <th>End Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($projects)): ?>
                                <tr><td colspan="6" class="text-center text-muted">No job orders found</td></tr>
                            <?php else: ?>
                                <?php foreach ($projects as $p): ?>
                                    <tr>
                                        <td><?php echo $p['id']; ?></td>
                                        <td><?php echo htmlspecialchars($p['name']); ?></td>
                                        <td><?php echo htmlspecialchars($p['client_name'] ?? 'N/A'); ?></td>
                                        <td><span class="badge status-<?php echo strtolower($p['status']); ?>"><?php echo htmlspecialchars($p['status']); ?></span></td>
                                        <td><?php echo $p['start_date'] ? date('M d, Y', strtotime($p['start_date'])) : 'N/A'; ?></td>
                                        <td><?php echo $p['end_date'] ? date('M d, Y', strtotime($p['end_date'])) : 'N/A'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Inspections Section -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-clipboard-check"></i> All Inspections (<?php echo count($inspections); ?>)</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Client</th>
                                <th>Job Order</th>
                                <th>Type</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($inspections)): ?>
                                <tr><td colspan="6" class="text-center text-muted">No inspections found</td></tr>
                            <?php else: ?>
                                <?php foreach ($inspections as $i): ?>
                                    <tr>
                                        <td><?php echo $i['id']; ?></td>
                                        <td><?php echo htmlspecialchars($i['client_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($i['project_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($i['inspection_type']); ?></td>
                                        <td><?php echo $i['inspection_date'] ? date('M d, Y', strtotime($i['inspection_date'])) : 'N/A'; ?></td>
                                        <td><span class="badge status-<?php echo strtolower($i['status']); ?>"><?php echo htmlspecialchars($i['status']); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Invoices Section -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-file-invoice"></i> All Invoices (<?php echo count($invoices); ?>)</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead>
                            <tr>
                                <th>Invoice #</th>
                                <th>Client</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Invoice Date</th>
                                <th>Due Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($invoices)): ?>
                                <tr><td colspan="6" class="text-center text-muted">No invoices found</td></tr>
                            <?php else: ?>
                                <?php foreach ($invoices as $inv): ?>
                                    <tr>
                                        <td>#<?php echo $inv['id']; ?></td>
                                        <td><?php echo htmlspecialchars($inv['client_name'] ?? 'N/A'); ?></td>
                                        <td>$<?php echo number_format($inv['total_amount'], 2); ?></td>
                                        <td><span class="badge status-<?php echo strtolower($inv['status']); ?>"><?php echo htmlspecialchars($inv['status']); ?></span></td>
                                        <td><?php echo $inv['invoice_date'] ? date('M d, Y', strtotime($inv['invoice_date'])) : 'N/A'; ?></td>
                                        <td><?php echo $inv['due_date'] ? date('M d, Y', strtotime($inv['due_date'])) : 'N/A'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Payments Section -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-money-bill-wave"></i> All Payments (<?php echo count($payments); ?>)</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Client</th>
                                <th>Invoice #</th>
                                <th>Amount</th>
                                <th>Method</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($payments)): ?>
                                <tr><td colspan="7" class="text-center text-muted">No payments found</td></tr>
                            <?php else: ?>
                                <?php foreach ($payments as $pay): ?>
                                    <tr>
                                        <td><?php echo $pay['id']; ?></td>
                                        <td><?php echo htmlspecialchars($pay['client_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo $pay['invoice_number'] ? '#' . $pay['invoice_number'] : 'N/A'; ?></td>
                                        <td>$<?php echo number_format($pay['amount'], 2); ?></td>
                                        <td><?php echo htmlspecialchars($pay['payment_method']); ?></td>
                                        <td><?php echo $pay['payment_date'] ? date('M d, Y', strtotime($pay['payment_date'])) : 'N/A'; ?></td>
                                        <td><span class="badge status-<?php echo strtolower($pay['status']); ?>"><?php echo htmlspecialchars($pay['status']); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Footer with report info -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card bg-light">
            <div class="card-body text-center">
                <p class="mb-0">
                    <strong>Report Generated:</strong> <?php echo date('F d, Y h:i A'); ?> | 
                    <strong>Generated By:</strong> <?php echo htmlspecialchars($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'System'); ?>
                </p>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>




