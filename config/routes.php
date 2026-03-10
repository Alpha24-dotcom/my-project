<?php
/**
 * Route Configuration
 * Maps clean URLs to PHP controllers
 */

$routes = [
    // Public routes
    'home' => 'home.html',
    '' => 'home.html',
    
    // Admin routes
    'admin' => 'admin/home.html',
    'admin/login' => 'admin/login.html',
    'admin/dashboard' => 'admin/dashboard.html',
    'dashboard' => 'admin/dashboard.html',
    'staff' => 'staff/home.html',
    'staff/login' => 'staff/login.html',
    'staff/dashboard' => 'staff/dashboard.html',
    'staff/hr-dashboard' => 'staff/hr_dashboard.html',
    'staff/inspector-dashboard' => 'staff/inspector_dashboard.html',
    
    // Client routes
    'client' => 'client/index.html',
    'client/login' => 'client/index.html',
    'client/register' => 'client/register.html',
    'client/dashboard' => 'client/dashboard.html',
    'client/service-requests' => 'client/service_requests.html',
    'client/quotations' => 'client/quotations.html',
    'client/projects' => 'client/projects.html',
    'client/invoices' => 'client/invoices.html',
    'client/payments' => 'client/payments.html',
    'client/messages' => 'client/messages.html',
    'client/profile' => 'client/profile.html',
    'client/logout' => 'client/logout.html',
    
    // Module routes - Clients
    'clients' => 'modules/clients/list.php',
    'clients/list' => 'modules/clients/list.php',
    'clients/add' => 'modules/clients/add.php',
    'clients/edit' => 'modules/clients/edit.php',
    'clients/view' => 'modules/clients/view.php',
    
    // Module routes - Service Requests
    'service-requests' => 'modules/service_requests/list.php',
    'service-requests/list' => 'modules/service_requests/list.php',
    'service-requests/add' => 'modules/service_requests/add.php',
    'service-requests/edit' => 'modules/service_requests/edit.php',
    
    // Module routes - Quotations
    'quotations' => 'modules/quotations/list.php',
    'quotations/list' => 'modules/quotations/list.php',
    'quotations/add' => 'modules/quotations/add.php',
    'quotations/edit' => 'modules/quotations/edit.php',
    'quotations/view' => 'modules/quotations/view.php',
    
    // Module routes - Projects
    'projects' => 'modules/projects/list.php',
    'projects/list' => 'modules/projects/list.php',
    'projects/add' => 'modules/projects/add.php',
    'projects/edit' => 'modules/projects/edit.php',
    
    // Module routes - Inspections
    'inspections' => 'modules/inspections/list.php',
    'inspections/list' => 'modules/inspections/list.php',
    'inspections/add' => 'modules/inspections/add.php',
    'inspections/edit' => 'modules/inspections/edit.php',
    
    // Module routes - Invoices
    'invoices' => 'modules/invoices/list.php',
    'invoices/list' => 'modules/invoices/list.php',
    'invoices/add' => 'modules/invoices/add.php',
    'invoices/edit' => 'modules/invoices/edit.php',
    'invoices/view' => 'modules/invoices/view.php',
    
    // Module routes - Payments
    'payments' => 'modules/payments/list.php',
    'payments/list' => 'modules/payments/list.php',
    'payments/add' => 'modules/payments/add.php',
    'payments/edit' => 'modules/payments/edit.php',

    // Module routes - Payroll
    'payroll-workers' => 'modules/payroll_workers/list.php',
    'payroll-workers/list' => 'modules/payroll_workers/list.php',
    'payroll-workers/add' => 'modules/payroll_workers/add.php',
    'payroll-workers/edit' => 'modules/payroll_workers/edit.php',
    'payroll-workers/view' => 'modules/payroll_workers/view.php',
    'payroll-attendance' => 'modules/payroll_attendance/list.php',
    'payroll-attendance/list' => 'modules/payroll_attendance/list.php',
    'payroll-attendance/scan' => 'modules/payroll_attendance/scan.php',
    'payroll-runs' => 'modules/payroll_runs/list.php',
    'payroll-runs/list' => 'modules/payroll_runs/list.php',
    'payroll-runs/view' => 'modules/payroll_runs/view.php',
    
    // Module routes - Users
    'users' => 'modules/users/list.php',
    'users/list' => 'modules/users/list.php',
    'users/add' => 'modules/users/add.php',
    'users/edit' => 'modules/users/edit.php',
    'users/view' => 'modules/users/view.php',
    'users/profile' => 'modules/users/profile.php',

    // Module routes - Messages
    'messages' => 'modules/messages/list.php',
    'messages/list' => 'modules/messages/list.php',
    'messages/view' => 'modules/messages/view.php',

    // Module routes - Services (Master File)
    'services' => 'modules/services/list.php',
    'services/list' => 'modules/services/list.php',
    'services/add' => 'modules/services/add.php',
    'services/edit' => 'modules/services/edit.php',

    // Module routes - Roles (Master File)
    'roles' => 'modules/roles/list.php',
    'roles/list' => 'modules/roles/list.php',
    'roles/add' => 'modules/roles/add.php',
    'roles/edit' => 'modules/roles/edit.php',

    // Module routes - Other
    'audit-logs' => 'modules/audit_logs/list.php',
    'settings' => 'modules/settings/system.php',
    'settings/system' => 'modules/settings/system.php',
    'reports' => 'modules/reports/all_data.php',
    'reports/all-data' => 'modules/reports/all_data.php',
    
    // Auth routes
    'logout' => 'auth/logout.html',
    'client/logout' => 'client/logout.html',
];

/**
 * Get route URL
 */
function route($path) {
    return BASE_URL . $path;
}

/**
 * Get route for module
 */
function moduleRoute($module, $action = 'list') {
    $module_map = [
        'clients' => 'clients',
        'service_requests' => 'service-requests',
        'quotations' => 'quotations',
        'projects' => 'projects',
        'inspections' => 'inspections',
        'invoices' => 'invoices',
        'payments' => 'payments',
        'payroll_workers' => 'payroll-workers',
        'payroll_attendance' => 'payroll-attendance',
        'payroll_runs' => 'payroll-runs',
        'users' => 'users',
        'services' => 'services',
        'roles' => 'roles',
        'messages' => 'messages',
    ];
    
    $route_name = $module_map[$module] ?? $module;
    
    if ($action === 'list') {
        return route($route_name);
    } else {
        return route($route_name . '/' . $action);
    }
}

return $routes;

?>
