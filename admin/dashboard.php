<?php
require_once '../config/config.php';
requireLogin();

$roleId = (int)(getCurrentUserRoleId() ?? 0);
if (in_array($roleId, [3, 4], true)) {
    header('Location: ' . getStaffDashboardUrl($roleId));
    exit();
}
if ($roleId !== 1 && $roleId !== 0) {
    http_response_code(403);
    echo 'Access denied.';
    exit();
}

$page_title = 'Dashboard';
include '../includes/header.php';
?>

<div class="dashboard-header">
    <div class="row align-items-end">
        <div class="col-md-12">
            <h1 class="dashboard-title">Dashboard Overview</h1>
            <p class="dashboard-subtitle">Welcome to WR Plumbing & Construction Admin Panel</p>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #e3f2fd; color: #1976d2;">
                <i class="fas fa-folder-open"></i>
            </div>
            <div class="metric-value" id="active-projects">0</div>
            <div class="metric-label">Active Projects</div>
            <div class="metric-trend" id="active-projects-trend">+12%</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #e8f5e9; color: #388e3c;">
                <i class="fas fa-users"></i>
            </div>
            <div class="metric-value" id="total-employees">0</div>
            <div class="metric-label">Total Employees</div>
            <div class="metric-trend" id="employees-trend">+5%</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #f3e5f5; color: #7b1fa2;">
                <i class="fas fa-user-friends"></i>
            </div>
            <div class="metric-value" id="total-customers">0</div>
            <div class="metric-label">Total Customers</div>
            <div class="metric-trend" id="customers-trend">+18%</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #e8f5e9; color: #388e3c;">
                <i class="fas fa-dollar-sign"></i>
            </div>
            <div class="metric-value" id="monthly-revenue">PHP 0</div>
            <div class="metric-label">Monthly Revenue</div>
            <div class="metric-trend" id="revenue-trend">+23%</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #fff3e0; color: #f57c00;">
                <i class="fas fa-file-invoice"></i>
            </div>
            <div class="metric-value" id="unpaid-invoices">0</div>
            <div class="metric-label">Unpaid Invoices</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #ffebee; color: #d32f2f;">
                <i class="fas fa-box"></i>
            </div>
            <div class="metric-value" id="low-stock">0</div>
            <div class="metric-label">Low Stock Items</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #e8f5e9; color: #388e3c;">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="metric-value" id="completed-projects">0</div>
            <div class="metric-label">Completed Projects</div>
            <div class="metric-trend" id="completed-trend">+8%</div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="metric-card">
            <div class="metric-icon" style="background: #fff9c4; color: #f9a825;">
                <i class="fas fa-clock"></i>
            </div>
            <div class="metric-value" id="pending-projects">0</div>
            <div class="metric-label">Pending Projects</div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="chart-section h-100">
            <h3 class="chart-title">Project Status Distribution</h3>
            <p class="chart-subtitle">Current project breakdown</p>
            <canvas id="projectStatusChart" height="80"></canvas>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-body">
                <h3 class="chart-title mb-3"><i class="fas fa-stream"></i> Recent Activity</h3>
                <ul class="nav nav-tabs mb-3" id="recentActivityTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="recent-requests-tab" data-bs-toggle="tab" data-bs-target="#recent-requests" type="button" role="tab">
                            Service Requests
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="recent-projects-tab" data-bs-toggle="tab" data-bs-target="#recent-projects" type="button" role="tab">
                            Projects
                        </button>
                    </li>
                </ul>
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="recent-requests" role="tabpanel">
                        <div id="recent-requests-list" class="small text-muted">
                            <p class="mb-0">Loading recent service requests...</p>
                        </div>
                    </div>
                    <div class="tab-pane fade" id="recent-projects" role="tabpanel">
                        <div id="recent-projects-list" class="small text-muted">
                            <p class="mb-0">Loading recent projects...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="<?php echo ASSETS_PATH; ?>js/api.js"></script>
<script src="<?php echo ASSETS_PATH; ?>js/dashboard.js"></script>

<?php include '../includes/footer.php'; ?>
