<?php
require_once '../../config/config.php';
requireRoles([1]);

$page_title = 'System Records';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>System Records</h1>
    <a href="<?php echo url('dashboard'); ?>" class="btn btn-secondary">
        <i class="fas fa-arrow-left"></i> Back to Dashboard
    </a>
</div>

<div class="row g-4">
    <div class="col-md-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="me-3 text-primary">
                        <i class="fas fa-users fa-2x"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0">Staff Users</h5>
                        <small class="text-muted">Accounts & status management</small>
                    </div>
                </div>
                <p class="card-text">Add, update, archive, and restore staff user accounts.</p>
                <a href="<?php echo moduleUrl('users', 'list'); ?>" class="btn btn-primary">Manage Users</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="me-3 text-success">
                        <i class="fas fa-user-tag fa-2x"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0">Roles</h5>
                        <small class="text-muted">Permissions & role setup</small>
                    </div>
                </div>
                <p class="card-text">Maintain role names and active/inactive status.</p>
                <a href="<?php echo moduleUrl('roles', 'list'); ?>" class="btn btn-success">Manage Roles</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="me-3 text-warning">
                        <i class="fas fa-list-ul fa-2x"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0">Services</h5>
                        <small class="text-muted">Service types & pricing</small>
                    </div>
                </div>
                <p class="card-text">Manage service catalog, pricing, and availability.</p>
                <a href="<?php echo moduleUrl('services', 'list'); ?>" class="btn btn-warning">Manage Services</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="me-3 text-info">
                        <i class="fas fa-calendar-check fa-2x"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0">Job Orders & Appointments</h5>
                        <small class="text-muted">Unified scheduling workflow</small>
                    </div>
                </div>
                <p class="card-text">Manage job orders and their appointment schedules in one module.</p>
                <a href="<?php echo moduleUrl('projects', 'list'); ?>" class="btn btn-info">Manage Job Orders</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="me-3 text-secondary">
                        <i class="fas fa-clipboard-list fa-2x"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0">Appointment Services</h5>
                        <small class="text-muted">Line items & pricing</small>
                    </div>
                </div>
                <p class="card-text">Track services assigned to each appointment.</p>
                <a href="<?php echo moduleUrl('appointment_services', 'list'); ?>" class="btn btn-secondary">Manage Appointment Services</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="me-3 text-dark">
                        <i class="fas fa-link fa-2x"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0">Appointment Invoices</h5>
                        <small class="text-muted">Appointment to invoice mapping</small>
                    </div>
                </div>
                <p class="card-text">Link appointments with issued invoices.</p>
                <a href="<?php echo moduleUrl('appointment_invoices', 'list'); ?>" class="btn btn-dark">Manage Appointment Invoices</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="me-3 text-primary">
                        <i class="fas fa-file-alt fa-2x"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0">Quotation Items</h5>
                        <small class="text-muted">Quotation line items</small>
                    </div>
                </div>
                <p class="card-text">Maintain items and pricing for quotations.</p>
                <a href="<?php echo moduleUrl('quotation_items', 'list'); ?>" class="btn btn-primary">Manage Quotation Items</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="me-3 text-success">
                        <i class="fas fa-receipt fa-2x"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0">Invoice Items</h5>
                        <small class="text-muted">Invoice line items</small>
                    </div>
                </div>
                <p class="card-text">Keep invoice details aligned with services.</p>
                <a href="<?php echo moduleUrl('invoices', 'list'); ?>" class="btn btn-success">Manage via Invoices</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="me-3 text-warning">
                        <i class="fas fa-calendar-day fa-2x"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0">Payment Schedules</h5>
                        <small class="text-muted">Planned payment dates</small>
                    </div>
                </div>
                <p class="card-text">Track upcoming payment milestones.</p>
                <a href="<?php echo moduleUrl('payment_schedules', 'list'); ?>" class="btn btn-warning">Manage Payment Schedules</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="me-3 text-danger">
                        <i class="fas fa-file-invoice fa-2x"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0">Receipts</h5>
                        <small class="text-muted">Payment receipts</small>
                    </div>
                </div>
                <p class="card-text">Store official receipt numbers and amounts.</p>
                <a href="<?php echo moduleUrl('receipts', 'list'); ?>" class="btn btn-danger">Manage Receipts</a>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center mb-3">
                    <div class="me-3 text-muted">
                        <i class="fas fa-toolbox fa-2x"></i>
                    </div>
                    <div>
                        <h5 class="card-title mb-0">Labor & Materials</h5>
                        <small class="text-muted">Project resource tracking</small>
                    </div>
                </div>
                <p class="card-text">Capture labor and material costs per project.</p>
                <a href="<?php echo moduleUrl('labor_materials', 'list'); ?>" class="btn btn-secondary">Manage Labor & Materials</a>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
