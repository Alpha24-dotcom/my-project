<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title . ' - ' : ''; ?>WRPlumb - Plumbing Service Management</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo ASSETS_PATH; ?>css/style.css?v=20260226a">
    <!-- Admin Dashboard Layout CSS (for sidebar + top header) -->
    <link rel="stylesheet" href="<?php echo ASSETS_PATH; ?>css/dashboard.css?v=20260226a">
</head>
<body>
    <?php
    // Get notifications once for use in navbar and alert bar
    $notifications = isLoggedIn() ? getNotifications() : ['count' => 0, 'items' => []];
    $currentRoleId = isLoggedIn() ? (int)(getCurrentUserRoleId() ?? 0) : 0;
    $isStaffPortal = in_array($currentRoleId, [3, 4], true);
    $isHrPortal = $currentRoleId === 3;
    $isInspectorPortal = $currentRoleId === 4;
    $staffDashboardHref = $isHrPortal
        ? getStaffDashboardUrl(3)
        : ($isInspectorPortal ? getStaffDashboardUrl(4) : appendPortalParam(BASE_URL . 'staff/dashboard.html'));
    $currentUserDisplayName = trim((string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'User'));
    if ($currentUserDisplayName === '') {
        $currentUserDisplayName = 'User';
    }
    $requestUri = strtolower((string)($_SERVER['REQUEST_URI'] ?? ''));
    $requestPath = strtolower((string)(parse_url($requestUri, PHP_URL_PATH) ?? ''));
    if ($requestPath === '') {
        $requestPath = $requestUri;
    }
    $isOperationsMenuPage = (bool)preg_match(
        '#/(?:modules/(service_requests|inspections|projects|appointments)/|service-requests(?:/|$)|inspections(?:/|$)|projects(?:/|$)|appointments(?:/|$))#',
        $requestPath
    );
    $isManageUsersMenuPage = (bool)preg_match(
        '#/(?:modules/(clients|users|roles)/|clients(?:/|$)|users(?:/|$)|roles(?:/|$))#',
        $requestPath
    );
    $isFinancialMenuPage = (bool)preg_match(
        '#/(?:modules/(payments|quotations)/|payments(?:/|$)|quotations(?:/|$))#',
        $requestPath
    );
    if (isLoggedIn()):
    ?>
    <!-- Top header bar (same as dashboard) -->
    <div class="top-header">
        <div class="top-header-left">
            <div class="header-status-block">
                <div class="emergency-text">
                    <i class="fas fa-clock"></i> 24/7 Emergency Service Available
                </div>
            </div>
        </div>
        <div class="top-header-center">
            <img src="<?php echo BASE_URL; ?>image/294539416_407599744767669_1937739510480713048_n.jpg" alt="WRPlumb Logo" class="logo-img-header">
        </div>
        <div class="top-header-right">
            <div class="top-header-account-row">
                <div class="dropdown header-notification-menu">
                    <button
                        class="btn btn-sm btn-outline-secondary dropdown-toggle position-relative"
                        type="button"
                        id="headerNotificationMenu"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        title="Notifications"
                    >
                        <i class="fas fa-bell"></i>
                        <?php if ((int)($notifications['count'] ?? 0) > 0): ?>
                            <span class="header-notification-badge">
                                <?php echo (int)$notifications['count'] > 99 ? '99+' : (int)$notifications['count']; ?>
                            </span>
                        <?php endif; ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end notification-dropdown-menu" aria-labelledby="headerNotificationMenu">
                        <li>
                            <h6 class="dropdown-header">
                                Notifications
                                <?php if ((int)($notifications['count'] ?? 0) > 0): ?>
                                    <span class="badge bg-danger ms-1"><?php echo (int)$notifications['count']; ?></span>
                                <?php endif; ?>
                            </h6>
                        </li>
                        <?php if (empty($notifications['items'])): ?>
                            <li><span class="dropdown-item-text text-muted">No new notifications.</span></li>
                        <?php else: ?>
                            <?php foreach (array_slice($notifications['items'], 0, 6) as $item): ?>
                                <?php
                                    $itemLink = (string)($item['link'] ?? appendPortalParam(BASE_URL . 'admin/dashboard.html'));
                                    $itemMessage = trim((string)($item['message'] ?? 'Notification update'));
                                    if ($itemMessage === '') {
                                        $itemMessage = 'Notification update';
                                    }
                                    if (function_exists('mb_strimwidth')) {
                                        $itemMessage = mb_strimwidth($itemMessage, 0, 95, '...');
                                    } elseif (strlen($itemMessage) > 95) {
                                        $itemMessage = substr($itemMessage, 0, 92) . '...';
                                    }
                                ?>
                                <li>
                                    <a class="dropdown-item notification-dropdown-item" href="<?php echo htmlspecialchars($itemLink); ?>">
                                        <i class="fas fa-bell text-primary me-2"></i>
                                        <span><?php echo htmlspecialchars($itemMessage); ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item text-center fw-semibold" href="<?php echo $isHrPortal ? moduleUrl('messages', 'list') : ($isInspectorPortal ? moduleUrl('inspections', 'list') : url('dashboard')); ?>">
                                    Open Notifications Area
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
                <div class="dropdown header-user-menu">
                    <button
                        class="btn btn-sm btn-outline-secondary dropdown-toggle"
                        type="button"
                        id="headerUserMenu"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                    >
                        <i class="fas fa-user-circle"></i>
                        <span><?php echo htmlspecialchars($currentUserDisplayName); ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="headerUserMenu">
                        <li>
                            <h6 class="dropdown-header"><?php echo htmlspecialchars($currentUserDisplayName); ?></h6>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?php echo moduleUrl('users', 'profile'); ?>">
                                <i class="fas fa-id-badge"></i> Profile
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item text-danger" href="<?php echo url('logout'); ?>">
                                <i class="fas fa-sign-out-alt"></i> Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Sidebar navigation (same structure as dashboard) -->
    <div class="sidebar">
        <div class="sidebar-header">
            <img src="<?php echo BASE_URL; ?>image/294539416_407599744767669_1937739510480713048_n.jpg" alt="WRPlumb Logo" class="logo-img-sidebar">
            <div class="sidebar-title">
                <?php
                    if ($isHrPortal) {
                        echo 'HR Panel';
                    } elseif ($isInspectorPortal) {
                        echo 'Inspector Panel';
                    } else {
                        echo 'Admin Panel';
                    }
                ?>
            </div>
        </div>
        <ul class="sidebar-menu">
            <?php if ($isStaffPortal): ?>
                <li><a href="<?php echo $staffDashboardHref; ?>"><i class="fas fa-home"></i> Dashboard</a></li>
                <?php if ($isInspectorPortal): ?>
                    <li><a href="<?php echo moduleUrl('inspections', 'list'); ?>"><i class="fas fa-clipboard-check"></i> Inspections</a></li>
                <?php elseif ($isHrPortal): ?>
                    <li><a href="<?php echo moduleUrl('messages', 'list'); ?>"><i class="fas fa-comments"></i> Client Messages</a></li>
                    <li><a href="<?php echo moduleUrl('payments', 'list'); ?>"><i class="fas fa-credit-card"></i> Payments</a></li>
                    <li><a href="<?php echo moduleUrl('payment_schedules', 'list'); ?>"><i class="fas fa-calendar-day"></i> Payment Schedules</a></li>
                    <li><a href="<?php echo moduleUrl('receipts', 'list'); ?>"><i class="fas fa-file-invoice"></i> Receipts</a></li>
                    <li><a href="<?php echo moduleUrl('invoices', 'list'); ?>"><i class="fas fa-file-invoice-dollar"></i> Invoices</a></li>
                    <li><a href="<?php echo moduleUrl('quotations', 'list'); ?>"><i class="fas fa-file-signature"></i> Quotations</a></li>
                    <li><a href="<?php echo moduleUrl('quotation_items', 'list'); ?>"><i class="fas fa-file-alt"></i> Quotation Items</a></li>
                <?php endif; ?>
            <?php else: ?>
                <li><a href="<?php echo url('dashboard'); ?>"><i class="fas fa-home"></i> Dashboard</a></li>

                <li class="sidebar-collapsible">
                    <a
                        href="#operations-submenu"
                        data-bs-toggle="collapse"
                        aria-expanded="<?php echo $isOperationsMenuPage ? 'true' : 'false'; ?>"
                        aria-controls="operations-submenu"
                        class="<?php echo $isOperationsMenuPage ? '' : 'collapsed'; ?>"
                    >
                        <i class="fas fa-tools"></i> Operations
                    </a>
                    <ul class="collapse sidebar-submenu <?php echo $isOperationsMenuPage ? 'show' : ''; ?>" id="operations-submenu">
                        <li><a href="<?php echo moduleUrl('service_requests', 'list'); ?>"><i class="fas fa-tools"></i> Service Requests</a></li>
                        <li><a href="<?php echo moduleUrl('inspections', 'list'); ?>"><i class="fas fa-clipboard-check"></i> Inspections</a></li>
                        <li><a href="<?php echo moduleUrl('projects', 'list'); ?>"><i class="fas fa-project-diagram"></i> Job Orders & Appointments</a></li>
                    </ul>
                </li>

                <li class="sidebar-collapsible">
                    <a
                        href="#manage-users-submenu"
                        data-bs-toggle="collapse"
                        aria-expanded="<?php echo $isManageUsersMenuPage ? 'true' : 'false'; ?>"
                        aria-controls="manage-users-submenu"
                        class="<?php echo $isManageUsersMenuPage ? '' : 'collapsed'; ?>"
                    >
                        <i class="fas fa-users"></i> Manage Users
                    </a>
                    <ul class="collapse sidebar-submenu <?php echo $isManageUsersMenuPage ? 'show' : ''; ?>" id="manage-users-submenu">
                        <li><a href="<?php echo moduleUrl('clients', 'list'); ?>"><i class="fas fa-user-friends"></i> Customers</a></li>
                        <li><a href="<?php echo moduleUrl('users', 'list'); ?>"><i class="fas fa-users"></i> Staff Users</a></li>
                        <li><a href="<?php echo moduleUrl('roles', 'list'); ?>"><i class="fas fa-user-tag"></i> Roles</a></li>
                    </ul>
                </li>

                <li class="sidebar-collapsible">
                    <a
                        href="#financial-submenu"
                        data-bs-toggle="collapse"
                        aria-expanded="<?php echo $isFinancialMenuPage ? 'true' : 'false'; ?>"
                        aria-controls="financial-submenu"
                        class="<?php echo $isFinancialMenuPage ? '' : 'collapsed'; ?>"
                    >
                        <i class="fas fa-hand-holding-dollar"></i> Financial Control
                    </a>
                    <ul class="collapse sidebar-submenu <?php echo $isFinancialMenuPage ? 'show' : ''; ?>" id="financial-submenu">
                        <li><a href="<?php echo moduleUrl('quotations', 'list'); ?>"><i class="fas fa-file-signature"></i> Quotation Approvals</a></li>
                        <li><a href="<?php echo moduleUrl('payments', 'list'); ?>"><i class="fas fa-credit-card"></i> Payment Approvals</a></li>
                    </ul>
                </li>

                <li><a href="<?php echo moduleUrl('services', 'list'); ?>"><i class="fas fa-list-ul"></i> Services</a></li>
                <li><a href="<?php echo url('settings'); ?>"><i class="fas fa-cog"></i> System Settings</a></li>
            <?php endif; ?>
        </ul>
    </div>
    <?php endif; ?>
    
    <div class="main-content">
        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error_message'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
