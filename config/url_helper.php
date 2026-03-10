<?php
/**
 * URL Helper Functions
 * Generate clean URLs without .php extension
 */

/**
 * Generate URL for a route - ALL URLs use .html
 */
function url($path = '') {
    $path = ltrim($path, '/');
    
    // Map clean URLs to .html files
    $route_map = [
        'home' => 'home.html',
        'dashboard' => 'admin/dashboard.html',
        'staff/dashboard' => 'staff/dashboard.html',
        'staff' => 'staff/home.html',
        'admin' => 'admin/home.html',
        'admin/login' => 'admin/login.html',
        'staff/login' => 'staff/login.html',
        'logout' => 'auth/logout.html',
        // Use real PHP files for admin modules so links work
        'settings' => 'modules/settings/system.php',
        'reports' => 'modules/reports/all_data.php',
    ];
    
    // Check if it's a mapped route
    if (isset($route_map[$path])) {
        return appendPortalParam(BASE_URL . $route_map[$path]);
    }
    
    // Add .html if not present
    if (!str_ends_with($path, '.html') && !str_ends_with($path, '.php')) {
        $path .= '.html';
    }
    
    return appendPortalParam(BASE_URL . $path);
}

/**
 * Generate URL for admin routes - ALL .html
 */
function adminUrl($path = '') {
    $path = ltrim($path, '/');
    $admin_map = [
        'dashboard' => 'admin/dashboard.html',
        'login' => 'admin/login.html',
    ];
    
    if (isset($admin_map[$path])) {
        return appendPortalParam(BASE_URL . $admin_map[$path], 'admin');
    }
    
    // Add .html if not present
    if (!str_ends_with($path, '.html') && !str_ends_with($path, '.php')) {
        $path .= '.html';
    }
    
    return appendPortalParam(BASE_URL . 'admin/' . $path, 'admin');
}

/**
 * Generate URL for client routes - ALL .html
 */
function clientUrl($path = '') {
    $path = ltrim($path, '/');
    
    $client_map = [
        'dashboard' => 'client/dashboard.html',
        'login' => 'client/index.html',
        'register' => 'client/register.html',
        'verify-phone' => 'client/verify_phone.html',
        'resend-verification' => 'client/resend_verification.html',
        'service-requests' => 'client/service_requests.html',
        'quotations' => 'client/quotations.html',
        'projects' => 'client/projects.html',
        'invoices' => 'client/invoices.html',
        'payments' => 'client/payments.html',
        'messages' => 'client/messages.html',
        'profile' => 'client/profile.html',
        'logout' => 'client/logout.html',
    ];
    
    if (isset($client_map[$path])) {
        return appendPortalParam(BASE_URL . $client_map[$path], 'client');
    }
    
    // Add .html if not present
    if (!str_ends_with($path, '.html') && !str_ends_with($path, '.php')) {
        $path .= '.html';
    }
    
    return appendPortalParam(BASE_URL . 'client/' . $path, 'client');
}

/**
 * Generate URL for module routes - ALL .html
 */
function moduleUrl($module, $action = 'list', $id = null) {
    // Map module names to their paths
    $module_paths = [
        'clients' => 'modules/clients/',
        'service_requests' => 'modules/service_requests/',
        'quotations' => 'modules/quotations/',
        'projects' => 'modules/projects/',
        'inspections' => 'modules/inspections/',
        'invoices' => 'modules/invoices/',
        'payments' => 'modules/payments/',
        'users' => 'modules/users/',
        'audit_logs' => 'modules/audit_logs/',
        'services' => 'modules/services/',
        'roles' => 'modules/roles/',
        'payroll_workers' => 'modules/payroll_workers/',
        'payroll_attendance' => 'modules/payroll_attendance/',
        'payroll_runs' => 'modules/payroll_runs/',
        'messages' => 'modules/messages/',
    ];
    
    $path = $module_paths[$module] ?? 'modules/' . $module . '/';
    // Module pages are implemented as PHP files
    $file = $action . '.php';
    
    $url = BASE_URL . $path . $file;

    if ($id) {
        $url .= '?id=' . urlencode((string) $id);
    }

    return appendPortalParam($url);
}

?>
