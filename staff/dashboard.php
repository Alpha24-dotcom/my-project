<?php
require_once '../config/config.php';

if (!isLoggedIn()) {
    header('Location: ' . BASE_URL . 'staff/home.html');
    exit();
}

$roleId = (int)(getCurrentUserRoleId() ?? 0);
if ($roleId === 1 || $roleId === 0) {
    header('Location: ' . BASE_URL . 'admin/dashboard.html');
    exit();
}

if (!in_array($roleId, [3, 4], true)) {
    http_response_code(403);
    echo 'Access denied.';
    exit();
}

header('Location: ' . getStaffDashboardUrl($roleId));
exit();
