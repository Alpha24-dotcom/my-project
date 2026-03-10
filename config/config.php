<?php
/**
 * Application Configuration
 * WRPlumb - Plumbing Service Management System
 */

function normalizePortalContext($portal): ?string {
    $portal = strtolower(trim((string)$portal));
    if ($portal === '') {
        return null;
    }
    // Backward compatibility for older "staff" marker.
    if ($portal === 'staff') {
        return 'hr';
    }
    if (in_array($portal, ['admin', 'hr', 'inspector', 'client'], true)) {
        return $portal;
    }
    return null;
}

function getSessionCookieForPortal(string $portal): string {
    switch ($portal) {
        case 'client':
            return 'WRPLUMB_CLIENT_SESSID';
        case 'hr':
            return 'WRPLUMB_HR_SESSID';
        case 'inspector':
            return 'WRPLUMB_INSPECTOR_SESSID';
        case 'admin':
        default:
            return 'WRPLUMB_ADMIN_SESSID';
    }
}

function detectPortalFromScriptPath(string $scriptPath): ?string {
    $path = strtolower(str_replace('\\', '/', $scriptPath));
    if (strpos($path, '/client/') !== false || strpos($path, '/api/client/') !== false) {
        return 'client';
    }
    if (strpos($path, '/modules/inspections/report.php') !== false) {
        return 'inspector';
    }
    if (strpos($path, '/hr_dashboard') !== false) {
        return 'hr';
    }
    if (strpos($path, '/inspector_dashboard') !== false) {
        return 'inspector';
    }
    if (
        strpos($path, '/dashboard') !== false
        || strpos($path, '/admin_login') !== false
        || strpos($path, '/admin_home') !== false
        || strpos($path, '/staff_home') !== false
        || strpos($path, '/staff_login') !== false
        || strpos($path, '/api/admin/') !== false
    ) {
        return 'admin';
    }
    return null;
}

function detectPortalContext(string $scriptPath): string {
    $requestedPortal = normalizePortalContext($_GET['portal'] ?? $_POST['portal'] ?? $_SERVER['HTTP_X_WRPLUMB_PORTAL'] ?? null);
    if ($requestedPortal !== null) {
        return $requestedPortal;
    }

    $referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
    if ($referer !== '') {
        $refererHost = strtolower((string)(parse_url($referer, PHP_URL_HOST) ?? ''));
        $currentHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($refererHost === '' || $currentHost === '' || $refererHost === $currentHost) {
            $refererQuery = parse_url($referer, PHP_URL_QUERY);
            if (is_string($refererQuery) && $refererQuery !== '') {
                parse_str($refererQuery, $refererParams);
                $refererPortal = normalizePortalContext($refererParams['portal'] ?? null);
                if ($refererPortal !== null) {
                    return $refererPortal;
                }
            }
        }
    }

    $pathPortal = detectPortalFromScriptPath($scriptPath);
    return $pathPortal ?? 'admin';
}

function getCurrentPortalContext(): string {
    $portal = normalizePortalContext($GLOBALS['WRPLUMB_PORTAL_CONTEXT'] ?? null);
    if ($portal !== null) {
        return $portal;
    }

    if (array_key_exists('client_id', $_SESSION) && $_SESSION['client_id'] !== null && $_SESSION['client_id'] !== '') {
        return 'client';
    }

    $roleId = isset($_SESSION['role_id']) ? (int)$_SESSION['role_id'] : 0;
    if ($roleId === 3) {
        return 'hr';
    }
    if ($roleId === 4) {
        return 'inspector';
    }

    return 'admin';
}

function appendPortalParam(string $url, ?string $portal = null): string {
    $resolvedPortal = normalizePortalContext($portal ?? getCurrentPortalContext());
    if ($resolvedPortal === null || $resolvedPortal === '') {
        return $url;
    }
    if (stripos($url, 'javascript:') === 0 || stripos($url, 'mailto:') === 0 || stripos($url, 'tel:') === 0) {
        return $url;
    }
    if (strpos($url, 'portal=') !== false) {
        return $url;
    }
    $separator = strpos($url, '?') !== false ? '&' : '?';
    return $url . $separator . 'portal=' . rawurlencode($resolvedPortal);
}

function switchSessionPortal(string $portal): string {
    $resolvedPortal = normalizePortalContext($portal) ?? 'admin';
    $targetSessionName = getSessionCookieForPortal($resolvedPortal);

    if (session_status() === PHP_SESSION_ACTIVE) {
        if (session_name() === $targetSessionName) {
            $GLOBALS['WRPLUMB_PORTAL_CONTEXT'] = $resolvedPortal;
            return $targetSessionName;
        }
        session_write_close();
    }

    session_name($targetSessionName);
    session_start();
    $GLOBALS['WRPLUMB_PORTAL_CONTEXT'] = $resolvedPortal;

    return $targetSessionName;
}

$scriptPath = strtolower(str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '')));
$resolvedPortalContext = detectPortalContext($scriptPath);
$GLOBALS['WRPLUMB_PORTAL_CONTEXT'] = $resolvedPortalContext;
$sessionCookieName = getSessionCookieForPortal($resolvedPortalContext);

if (session_status() === PHP_SESSION_NONE) {
    if (session_name() !== $sessionCookieName) {
        session_name($sessionCookieName);
    }
    session_start();
}

// Prevent stale page rendering from browser cache while iterating UI changes.
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: Tue, 01 Jan 1980 00:00:00 GMT');
}

// Define base URL
// For local development, use: http://localhost/WRPlumb/
// For production, use: https://yourdomain.com/
define('BASE_URL', 'http://localhost/WRPlumb/');

// Define application paths
define('ROOT_PATH', dirname(__DIR__) . '/');
define('INCLUDES_PATH', ROOT_PATH . 'includes/');
define('MODULES_PATH', ROOT_PATH . 'modules/');
define('ASSETS_PATH', BASE_URL . 'assets/');

// Phone verification settings
// Set to false to allow clients to login without phone verification
define('REQUIRE_PHONE_VERIFICATION', false);

// Include database
require_once ROOT_PATH . 'config/database.php';

// Include email functions
require_once ROOT_PATH . 'config/email.php';

// Include SMS functions
require_once ROOT_PATH . 'config/sms.php';

// Include template functions
require_once ROOT_PATH . 'config/template.php';

// Include routes
require_once ROOT_PATH . 'config/routes.php';

// Include URL helpers
require_once ROOT_PATH . 'config/url_helper.php';

// Helper function to check if user is logged in (admin)
function isLoggedIn() {
    return array_key_exists('user_id', $_SESSION)
        && $_SESSION['user_id'] !== null
        && $_SESSION['user_id'] !== '';
}

// Helper function to check if client is logged in
function isClientLoggedIn() {
    return array_key_exists('client_id', $_SESSION)
        && $_SESSION['client_id'] !== null
        && $_SESSION['client_id'] !== '';
}

// Helper: check if role is admin (legacy null role is treated as admin)
function isAdminRole(?int $roleId = null): bool {
    if ($roleId === null) {
        $roleId = getCurrentUserRoleId();
    }
    return $roleId === null || $roleId === 1;
}

// Helper: check if role is staff (HR/Inspector)
function isStaffRole(?int $roleId = null): bool {
    if ($roleId === null) {
        $roleId = getCurrentUserRoleId();
    }
    return in_array((int)$roleId, [3, 4], true);
}

// Helper: resolve the correct staff dashboard URL by role.
function getStaffDashboardUrl(?int $roleId = null): string {
    if ($roleId === null) {
        $roleId = getCurrentUserRoleId();
    }
    $roleId = (int)($roleId ?? 0);
    if ($roleId === 3) {
        return appendPortalParam(BASE_URL . 'staff/hr_dashboard.html', 'hr');
    }
    if ($roleId === 4) {
        return appendPortalParam(BASE_URL . 'staff/inspector_dashboard.html', 'inspector');
    }
    return appendPortalParam(BASE_URL . 'staff/home.html');
}

function getInspectorAllowedModuleSuffixes(): array {
    return [
        '/modules/inspections/list.php',
        '/modules/inspections/report.php',
        '/modules/users/profile.php',
    ];
}

function getHrAllowedModuleSuffixes(): array {
    return [
        '/modules/quotations/list.php',
        '/modules/quotations/add.php',
        '/modules/quotations/edit.php',
        '/modules/quotations/view.php',
        '/modules/quotation_items/list.php',
        '/modules/quotation_items/add.php',
        '/modules/quotation_items/edit.php',
        '/modules/invoices/list.php',
        '/modules/invoices/add.php',
        '/modules/invoices/edit.php',
        '/modules/invoices/view.php',
        '/modules/invoice_items/list.php',
        '/modules/invoice_items/add.php',
        '/modules/invoice_items/edit.php',
        '/modules/payments/list.php',
        '/modules/payments/add.php',
        '/modules/payments/edit.php',
        '/modules/payments/print.php',
        '/modules/payment_schedules/list.php',
        '/modules/payment_schedules/add.php',
        '/modules/payment_schedules/edit.php',
        '/modules/receipts/list.php',
        '/modules/receipts/add.php',
        '/modules/receipts/edit.php',
        '/modules/messages/list.php',
        '/modules/messages/view.php',
        '/modules/users/profile.php',
    ];
}

function getStaffAllowedModuleSuffixes(): array {
    return array_values(array_unique(array_merge(
        getInspectorAllowedModuleSuffixes(),
        getHrAllowedModuleSuffixes()
    )));
}

// Helper: allow HR and Inspector access only to their assigned module scopes.
function canStaffAccessModulePath(string $scriptPath): bool {
    $path = strtolower(str_replace('\\', '/', $scriptPath));
    if (strpos($path, '/modules/') === false) {
        return true;
    }

    $roleId = (int)(getCurrentUserRoleId() ?? 0);
    if ($roleId === 4) {
        $allowedSuffixes = getInspectorAllowedModuleSuffixes();
    } elseif ($roleId === 3) {
        $allowedSuffixes = getHrAllowedModuleSuffixes();
    } else {
        return false;
    }

    foreach ($allowedSuffixes as $suffix) {
        if (strlen($path) >= strlen($suffix) && substr($path, -strlen($suffix)) === $suffix) {
            return true;
        }
    }

    return false;
}

// Helper: determine whether the current request belongs to the staff inspection module flow.
function isStaffModulePath(string $scriptPath): bool {
    $path = strtolower(str_replace('\\', '/', $scriptPath));
    foreach (getStaffAllowedModuleSuffixes() as $suffix) {
        if (strlen($path) >= strlen($suffix) && substr($path, -strlen($suffix)) === $suffix) {
            return true;
        }
    }
    return false;
}

// Helper function to require login (admin)
function requireLogin() {
    if (!isLoggedIn()) {
        $scriptPath = (string)($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '');
        $loginUrl = isStaffModulePath($scriptPath)
            ? appendPortalParam(BASE_URL . 'staff/home.html')
            : appendPortalParam(BASE_URL . 'admin/login.html', 'admin');
        header('Location: ' . $loginUrl);
        exit();
    }

    $roleId = getCurrentUserRoleId();
    if (isStaffRole($roleId)) {
        $scriptPath = (string)($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF'] ?? '');
        if (!canStaffAccessModulePath($scriptPath)) {
            if ((int)$roleId === 3) {
                header('Location: ' . moduleUrl('invoices', 'list'));
            } else {
                header('Location: ' . moduleUrl('inspections', 'list'));
            }
            exit();
        }
    }
}

// Helper function to require client login
function requireClientLogin() {
    if (!isClientLoggedIn()) {
        header('Location: ' . clientUrl('login'));
        exit();
    }
}

// Helper function to get current user ID
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

// Helper: get current user role_id (from users.role_id)
function getCurrentUserRoleId() {
    if (isset($_SESSION['role_id'])) {
        return (int)$_SESSION['role_id'];
    }
    // Backwards-compatibility: if role_id not in session, try to load it
    if (isset($_SESSION['user_id'])) {
        try {
            $db = (new Database())->getConnection();
            $stmt = $db->prepare("SELECT role_id FROM users WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $row = $stmt->fetch();
            if ($row && $row['role_id'] !== null) {
                $_SESSION['role_id'] = (int)$row['role_id'];
                return (int)$row['role_id'];
            }
        } catch (Throwable $e) {
            // If lookup fails, just fall through and return null
        }
    }
    return null;
}

// Helper: require specific roles (e.g. [1,3,4])
function requireRoles(array $allowed_role_ids) {
    requireLogin();
    $roleId = getCurrentUserRoleId();
    // If role is not set at all (legacy admin user), allow access
    if ($roleId === null) {
        return;
    }
    if (!in_array($roleId, $allowed_role_ids, true)) {
        // Forbidden - show 403 style message
        http_response_code(403);
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Access Denied</title>';
        echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"></head><body class="bg-light">';
        echo '<div class="container py-5"><div class="alert alert-danger"><h4 class="alert-heading">Access Denied</h4>';
        echo '<p>You do not have permission to view this page.</p></div></div></body></html>';
        exit();
    }
}

// Helper function to log audit trail
function logAudit($action, $description, $table_name = null, $record_id = null) {
    try {
        $db = (new Database())->getConnection();
        if (!$db instanceof PDO) {
            return;
        }

        static $auditSchemaChecked = false;
        if (!$auditSchemaChecked) {
            $auditSchemaChecked = true;
            try {
                $colStmt = $db->prepare("SHOW COLUMNS FROM audit_logs LIKE 'id'");
                $colStmt->execute();
                $idCol = $colStmt->fetch();
                $extra = strtolower((string)($idCol['Extra'] ?? ''));
                if ($idCol && strpos($extra, 'auto_increment') === false) {
                    // Self-heal older/misaligned schemas to prevent duplicate '0' PK errors.
                    $db->exec("ALTER TABLE audit_logs MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
                }
            } catch (Throwable $e) {
                // Do not block app flow if schema check/fix fails.
                error_log('logAudit schema check failed: ' . $e->getMessage());
            }
        }

        $user_id = getCurrentUserId();
        if (empty($user_id)) {
            $user_id = null;
        }

        $stmt = $db->prepare("
            INSERT INTO audit_logs (user_id, action, description, table_name, record_id, created_at) 
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$user_id, $action, $description, $table_name, $record_id]);
    } catch (Throwable $e) {
        // Audit logging must never crash business operations.
        error_log('logAudit failed: ' . $e->getMessage());
    }
}

/**
 * Recalculate invoice status based on completed payments.
 * Status rules:
 * - unpaid: total_paid <= 0
 * - partial: 0 < total_paid < total_amount
 * - paid: total_paid >= total_amount
 */
function recalculateInvoiceStatus(PDO $db, int $invoiceId): void {
    if ($invoiceId <= 0) {
        return;
    }

    $stmt = $db->prepare("SELECT total_amount FROM invoices WHERE id = ?");
    $stmt->execute([$invoiceId]);
    $inv = $stmt->fetch();
    if (!$inv) {
        return;
    }

    $totalAmount = (float)($inv['total_amount'] ?? 0);

    try {
        $stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) AS total_paid FROM payments WHERE invoice_id = ? AND status = 'completed' AND COALESCE(is_archived, 0) = 0");
        $stmt->execute([$invoiceId]);
        $paidRow = $stmt->fetch();
    } catch (Throwable $e) {
        // Backward compatibility for deployments where payments.is_archived is not present yet.
        $stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) AS total_paid FROM payments WHERE invoice_id = ? AND status = 'completed'");
        $stmt->execute([$invoiceId]);
        $paidRow = $stmt->fetch();
    }
    $totalPaid = (float)($paidRow['total_paid'] ?? 0);

    $newStatus = 'unpaid';
    if ($totalPaid > 0 && $totalPaid + 0.00001 < $totalAmount) {
        $newStatus = 'partial';
    } elseif ($totalPaid > 0 && $totalPaid + 0.00001 >= $totalAmount) {
        $newStatus = 'paid';
    }

    $stmt = $db->prepare("UPDATE invoices SET status = ?, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$newStatus, $invoiceId]);
}

/**
 * Resolve current actor (admin/staff/client/system) for activity records.
 * @return array{0:string,1:int|null}
 */
function getActorContext(): array {
    if (isClientLoggedIn()) {
        return ['client', (int)($_SESSION['client_id'] ?? 0) ?: null];
    }

    if (isLoggedIn()) {
        $roleId = (int)(getCurrentUserRoleId() ?? 0);
        $actorType = $roleId === 1 ? 'admin' : 'staff';
        return [$actorType, (int)($_SESSION['user_id'] ?? 0) ?: null];
    }

    return ['system', null];
}

function notificationColumnExists(PDO $db, string $column): bool {
    try {
        $stmt = $db->prepare("
            SELECT COUNT(*) AS cnt
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'notifications'
              AND COLUMN_NAME = ?
        ");
        $stmt->execute([$column]);
        return ((int)($stmt->fetchColumn() ?? 0)) > 0;
    } catch (Throwable $e) {
        try {
            $safeColumn = str_replace("`", "``", $column);
            $stmt = $db->query("SHOW COLUMNS FROM notifications LIKE '" . $safeColumn . "'");
            return (bool)$stmt->fetch();
        } catch (Throwable $inner) {
            return false;
        }
    }
}

function notificationIndexExists(PDO $db, string $indexName): bool {
    try {
        $stmt = $db->prepare("
            SELECT COUNT(*) AS cnt
            FROM INFORMATION_SCHEMA.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'notifications'
              AND INDEX_NAME = ?
        ");
        $stmt->execute([$indexName]);
        return ((int)($stmt->fetchColumn() ?? 0)) > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function ensureNotificationsSchema(PDO $db): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    if ($db->inTransaction()) {
        // Never run schema DDL inside an active transaction.
        return;
    }

    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS notifications (
                id INT(11) NOT NULL AUTO_INCREMENT,
                recipient_type VARCHAR(20) NOT NULL,
                recipient_id INT(11) DEFAULT NULL,
                title VARCHAR(150) NOT NULL,
                message TEXT NOT NULL,
                category VARCHAR(50) DEFAULT NULL,
                related_table VARCHAR(64) DEFAULT NULL,
                related_id INT(11) DEFAULT NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_notifications_recipient (recipient_type, recipient_id, is_read),
                KEY idx_notifications_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        if (!notificationColumnExists($db, 'recipient_type')) {
            $db->exec("ALTER TABLE notifications ADD COLUMN recipient_type VARCHAR(20) NOT NULL AFTER id");
        }
        if (!notificationColumnExists($db, 'recipient_id')) {
            $db->exec("ALTER TABLE notifications ADD COLUMN recipient_id INT(11) DEFAULT NULL AFTER recipient_type");
        }
        if (!notificationColumnExists($db, 'title')) {
            $db->exec("ALTER TABLE notifications ADD COLUMN title VARCHAR(150) NOT NULL AFTER recipient_id");
        }
        if (!notificationColumnExists($db, 'message')) {
            $db->exec("ALTER TABLE notifications ADD COLUMN message TEXT NOT NULL AFTER title");
        }
        if (!notificationColumnExists($db, 'category')) {
            $db->exec("ALTER TABLE notifications ADD COLUMN category VARCHAR(50) DEFAULT NULL AFTER message");
        }
        if (!notificationColumnExists($db, 'related_table')) {
            $db->exec("ALTER TABLE notifications ADD COLUMN related_table VARCHAR(64) DEFAULT NULL AFTER category");
        }
        if (!notificationColumnExists($db, 'related_id')) {
            $db->exec("ALTER TABLE notifications ADD COLUMN related_id INT(11) DEFAULT NULL AFTER related_table");
        }
        if (!notificationColumnExists($db, 'is_read')) {
            $db->exec("ALTER TABLE notifications ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0 AFTER related_id");
        }
        if (!notificationColumnExists($db, 'created_at')) {
            $db->exec("ALTER TABLE notifications ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER is_read");
        }

        if (!notificationIndexExists($db, 'idx_notifications_recipient')) {
            $db->exec("ALTER TABLE notifications ADD KEY idx_notifications_recipient (recipient_type, recipient_id, is_read)");
        }
        if (!notificationIndexExists($db, 'idx_notifications_created')) {
            $db->exec("ALTER TABLE notifications ADD KEY idx_notifications_created (created_at)");
        }

        $checked = true;
    } catch (Throwable $e) {
        error_log('ensureNotificationsSchema error: ' . $e->getMessage());
    }
}

function getClientDocumentLink(string $relatedTable): string {
    $table = strtolower(trim($relatedTable));
    if ($table === 'service_requests') {
        return appendPortalParam(BASE_URL . 'client/service_requests.html', 'client');
    }
    if ($table === 'projects') {
        return appendPortalParam(BASE_URL . 'client/projects.html', 'client');
    }
    if ($table === 'quotations') {
        return appendPortalParam(BASE_URL . 'client/quotations.html', 'client');
    }
    if ($table === 'invoices') {
        return appendPortalParam(BASE_URL . 'client/invoices.html', 'client');
    }
    if ($table === 'payments') {
        return appendPortalParam(BASE_URL . 'client/payments.html', 'client');
    }
    if ($table === 'client_hr_messages') {
        return appendPortalParam(BASE_URL . 'client/messages.html', 'client');
    }
    return appendPortalParam(BASE_URL . 'client/dashboard.html', 'client');
}

function canAttemptDocumentEmailDelivery(): bool {
    if (!function_exists('sendEmail')) {
        return false;
    }
    if (!defined('SMTP_USERNAME') || !defined('SMTP_PASSWORD')) {
        return false;
    }
    if (defined('EMAIL_DEV_MODE') && EMAIL_DEV_MODE) {
        return false;
    }
    if (SMTP_USERNAME === 'your-email@gmail.com' || SMTP_PASSWORD === 'your-app-password') {
        return false;
    }
    return true;
}

/**
 * Create in-app client notification and optionally send an email copy.
 * Email failures are non-blocking and only logged.
 */
function notifyClientDocumentDelivery(PDO $db, int $clientId, string $title, string $message, string $category, string $relatedTable, int $relatedId): void {
    if ($clientId <= 0) {
        return;
    }

    createNotification($db, 'client', $clientId, $title, $message, $category, $relatedTable, $relatedId);

    if (!canAttemptDocumentEmailDelivery()) {
        return;
    }

    try {
        $stmt = $db->prepare("SELECT name, email FROM clients WHERE id = ? LIMIT 1");
        $stmt->execute([$clientId]);
        $client = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$client) {
            return;
        }

        $email = trim((string)($client['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $clientName = trim((string)($client['name'] ?? 'Client'));
        $documentLink = getClientDocumentLink($relatedTable);
        $safeName = htmlspecialchars($clientName, ENT_QUOTES, 'UTF-8');
        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        $safeLink = htmlspecialchars($documentLink, ENT_QUOTES, 'UTF-8');
        $safeHost = htmlspecialchars(parse_url(BASE_URL, PHP_URL_HOST) ?: 'WRPlumb', ENT_QUOTES, 'UTF-8');

        $subject = $title . ' - WRPlumb';
        $body = '
            <div style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.5;">
                <p>Hello ' . $safeName . ',</p>
                <p><strong>' . $safeTitle . '</strong></p>
                <p>' . $safeMessage . '</p>
                <p><a href="' . $safeLink . '" style="display:inline-block;padding:10px 16px;background:#0d6efd;color:#fff;text-decoration:none;border-radius:4px;">Open Client Portal</a></p>
                <p style="font-size:12px;color:#6b7280;">If the button does not work, copy and paste this link into your browser:<br>' . $safeLink . '</p>
                <p style="font-size:12px;color:#6b7280;">This is an automated message from ' . $safeHost . '.</p>
            </div>
        ';

        $sent = sendEmail($email, $subject, $body, true);
        if (!$sent) {
            $error = function_exists('getLastEmailError') ? getLastEmailError() : 'Unknown email error';
            error_log('notifyClientDocumentDelivery email failed for client #' . $clientId . ': ' . $error);
        }
    } catch (Throwable $e) {
        error_log('notifyClientDocumentDelivery error: ' . $e->getMessage());
    }
}

/**
 * Persist a notification row if the table exists.
 */
function createNotification(PDO $db, string $recipientType, ?int $recipientId, string $title, string $message, ?string $category = null, ?string $relatedTable = null, ?int $relatedId = null): void {
    try {
        ensureNotificationsSchema($db);
        $stmt = $db->prepare("
            INSERT INTO notifications
            (recipient_type, recipient_id, title, message, category, related_table, related_id, is_read, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 0, NOW())
        ");
        $stmt->execute([$recipientType, $recipientId, $title, $message, $category, $relatedTable, $relatedId]);
    } catch (Throwable $e) {
        // Ignore notification persistence failures to avoid blocking business flow.
    }
}

/**
 * Broadcast notification to all active users of selected role ids.
 */
function notifyRoles(PDO $db, array $roleIds, string $title, string $message, ?string $category = null, ?string $relatedTable = null, ?int $relatedId = null): void {
    try {
        if (empty($roleIds)) return;
        $placeholders = implode(',', array_fill(0, count($roleIds), '?'));
        $stmt = $db->prepare("SELECT id, role_id FROM users WHERE status = 'active' AND role_id IN ($placeholders)");
        $stmt->execute(array_values($roleIds));
        $rows = $stmt->fetchAll();
        foreach ($rows as $row) {
            $roleId = (int)($row['role_id'] ?? 0);
            $recipientType = $roleId === 1 ? 'admin' : 'staff';
            createNotification($db, $recipientType, (int)$row['id'], $title, $message, $category, $relatedTable, $relatedId);
        }
    } catch (Throwable $e) {
        // Do not block flow.
    }
}

/**
 * Broadcast reminder/announcement to all dashboard users and clients.
 * Creates global unread notifications for admin, staff, and client recipients.
 */
function notifyAllUsersAndClients(PDO $db, string $title, string $message, ?string $category = 'reminder', ?string $relatedTable = null, ?int $relatedId = null): void {
    try {
        createNotification($db, 'admin', null, $title, $message, $category, $relatedTable, $relatedId);
        createNotification($db, 'staff', null, $title, $message, $category, $relatedTable, $relatedId);
        createNotification($db, 'client', null, $title, $message, $category, $relatedTable, $relatedId);
    } catch (Throwable $e) {
        // Do not block flow.
    }
}

/**
 * Write invoice audit history row.
 */
function logInvoiceAuditHistory(PDO $db, int $invoiceId, string $actionType, ?string $oldStatus, ?string $newStatus, ?float $oldTotalAmount, ?float $newTotalAmount, ?string $notes = null): void {
    try {
        if ($invoiceId <= 0) return;
        [$actorType, $actorId] = getActorContext();
        $stmt = $db->prepare("
            INSERT INTO invoice_audit_history
            (invoice_id, action_type, old_status, new_status, old_total_amount, new_total_amount, changed_by_type, changed_by_id, notes, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $invoiceId,
            $actionType,
            $oldStatus,
            $newStatus,
            $oldTotalAmount,
            $newTotalAmount,
            $actorType,
            $actorId,
            $notes
        ]);
    } catch (Throwable $e) {
        // Non-critical logging.
    }
}

/**
 * Ensure profile photos table exists.
 */
function ensureProfilePhotosSchema(PDO $db): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $db->exec("
        CREATE TABLE IF NOT EXISTS profile_photos (
            id INT(11) NOT NULL AUTO_INCREMENT,
            owner_type ENUM('user','client') NOT NULL,
            owner_id INT(11) NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            file_name VARCHAR(255) NOT NULL,
            file_path VARCHAR(500) NOT NULL,
            mime_type VARCHAR(100) DEFAULT NULL,
            file_size BIGINT(20) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_profile_owner (owner_type, owner_id),
            KEY idx_profile_owner_active (owner_type, owner_id, is_active),
            KEY idx_profile_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

/**
 * Get latest active profile photo URL.
 */
function getProfilePhotoUrl(PDO $db, string $ownerType, int $ownerId): ?string {
    if (!in_array($ownerType, ['user', 'client'], true) || $ownerId <= 0) {
        return null;
    }

    ensureProfilePhotosSchema($db);

    $stmt = $db->prepare("
        SELECT file_path
        FROM profile_photos
        WHERE owner_type = ? AND owner_id = ? AND is_active = 1
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$ownerType, $ownerId]);
    $row = $stmt->fetch();
    if (!$row || empty($row['file_path'])) {
        return null;
    }

    return BASE_URL . ltrim((string)$row['file_path'], '/');
}

/**
 * Validate and save a profile image for user/client.
 * @return array{success:bool,error?:string,url?:string}
 */
function saveProfilePhoto(PDO $db, string $ownerType, int $ownerId, array $file): array {
    if (!in_array($ownerType, ['user', 'client'], true) || $ownerId <= 0) {
        return ['success' => false, 'error' => 'Invalid owner context.'];
    }

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'No file uploaded or upload failed.'];
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['success' => false, 'error' => 'Invalid uploaded file.'];
    }

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        return ['success' => false, 'error' => 'Image must be between 1 byte and 5MB.'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string)finfo_file($finfo, $tmp) : '';
    if ($finfo) finfo_close($finfo);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif'
    ];
    if (!isset($allowed[$mime])) {
        return ['success' => false, 'error' => 'Only JPG, PNG, WEBP, or GIF images are allowed.'];
    }

    ensureProfilePhotosSchema($db);

    $ext = $allowed[$mime];
    $randomPart = '';
    try {
        $randomPart = bin2hex(random_bytes(5));
    } catch (Throwable $e) {
        $randomPart = substr(md5(uniqid((string)$ownerId, true)), 0, 10);
    }
    $safeName = $ownerType . '_' . $ownerId . '_' . date('YmdHis') . '_' . $randomPart . '.' . $ext;
    $relativeDir = 'uploads/profile_photos/' . $ownerType . '/' . date('Y/m') . '/';
    $absoluteDir = ROOT_PATH . $relativeDir;

    if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true) && !is_dir($absoluteDir)) {
        return ['success' => false, 'error' => 'Failed to create upload directory.'];
    }

    $absolutePath = $absoluteDir . $safeName;
    $relativePath = $relativeDir . $safeName;

    if (!move_uploaded_file($tmp, $absolutePath)) {
        return ['success' => false, 'error' => 'Failed to save uploaded image.'];
    }

    $originalName = trim((string)($file['name'] ?? 'profile-image.' . $ext));

    $ownsTx = !$db->inTransaction();
    if ($ownsTx) $db->beginTransaction();
    try {
        $stmt = $db->prepare("UPDATE profile_photos SET is_active = 0, updated_at = NOW() WHERE owner_type = ? AND owner_id = ? AND is_active = 1");
        $stmt->execute([$ownerType, $ownerId]);

        $stmt = $db->prepare("
            INSERT INTO profile_photos
            (owner_type, owner_id, original_name, file_name, file_path, mime_type, file_size, is_active, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW(), NOW())
        ");
        $stmt->execute([$ownerType, $ownerId, $originalName, $safeName, $relativePath, $mime, $size]);

        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        @unlink($absolutePath);
        return ['success' => false, 'error' => 'Failed to save profile image record.'];
    }

    return [
        'success' => true,
        'url' => BASE_URL . ltrim($relativePath, '/')
    ];
}

/**
 * Ensure archive table exists and add archivable columns on target tables.
 */
function ensureArchiveSchema(PDO $db): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    $db->exec("
        CREATE TABLE IF NOT EXISTS archived_records (
            id BIGINT(20) NOT NULL AUTO_INCREMENT,
            table_name VARCHAR(100) NOT NULL,
            primary_key_name VARCHAR(100) NOT NULL,
            record_id BIGINT(20) NOT NULL,
            snapshot_json LONGTEXT NOT NULL,
            archived_by INT(11) DEFAULT NULL,
            archive_reason VARCHAR(255) DEFAULT NULL,
            archived_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            restored_by INT(11) DEFAULT NULL,
            restored_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_archive_table_record (table_name, record_id),
            KEY idx_archive_restored (restored_at),
            KEY idx_archive_date (archived_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function ensureTableArchivable(PDO $db, string $table): void {
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return;
    }

    $columns = [
        'is_archived' => "TINYINT(1) NOT NULL DEFAULT 0",
        'archived_at' => "DATETIME DEFAULT NULL",
        'archived_by' => "INT(11) DEFAULT NULL",
    ];

    foreach ($columns as $name => $definition) {
        try {
            $check = $db->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
            $check->execute([$name]);
            $exists = (bool)$check->fetch();
            if (!$exists) {
                $db->exec("ALTER TABLE `$table` ADD COLUMN `$name` $definition");
            }
        } catch (Throwable $e) {
            // Avoid hard-failing list pages; archive action will return a readable error if needed.
        }
    }
}

/**
 * Archive a record instead of deleting it.
 */
function archiveRecord(PDO $db, string $table, int $id, string $primaryKey = 'id', ?string $reason = null): array {
    if ($id <= 0) return ['success' => false, 'error' => 'Invalid record id.'];
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $primaryKey)) {
        return ['success' => false, 'error' => 'Invalid table metadata.'];
    }

    ensureArchiveSchema($db);
    ensureTableArchivable($db, $table);

    $stmt = $db->prepare("SELECT * FROM `$table` WHERE `$primaryKey` = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['success' => false, 'error' => 'Record not found.'];
    }

    if ((int)($row['is_archived'] ?? 0) === 1) {
        return ['success' => false, 'error' => 'Record already archived.'];
    }

    $actorId = getCurrentUserId();
    $ownsTx = !$db->inTransaction();
    if ($ownsTx) $db->beginTransaction();
    try {
        $ins = $db->prepare("
            INSERT INTO archived_records
            (table_name, primary_key_name, record_id, snapshot_json, archived_by, archive_reason, archived_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        $ins->execute([
            $table,
            $primaryKey,
            $id,
            json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $actorId ?: null,
            $reason
        ]);

        $up = $db->prepare("UPDATE `$table` SET is_archived = 1, archived_at = NOW(), archived_by = ? WHERE `$primaryKey` = ?");
        $up->execute([$actorId ?: null, $id]);

        if ($ownsTx) $db->commit();
        logAudit('archive', "Archived $table $primaryKey: $id", $table, $id);
        return ['success' => true];
    } catch (Throwable $e) {
        if ($ownsTx && $db->inTransaction()) $db->rollBack();
        return ['success' => false, 'error' => 'Failed to archive record.'];
    }
}

/**
 * Restore previously archived record.
 */
function restoreArchivedRecord(PDO $db, string $table, int $id, string $primaryKey = 'id'): array {
    if ($id <= 0) return ['success' => false, 'error' => 'Invalid record id.'];
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $primaryKey)) {
        return ['success' => false, 'error' => 'Invalid table metadata.'];
    }

    ensureArchiveSchema($db);
    ensureTableArchivable($db, $table);

    $check = $db->prepare("SELECT `$primaryKey`, is_archived FROM `$table` WHERE `$primaryKey` = ? LIMIT 1");
    $check->execute([$id]);
    $row = $check->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['success' => false, 'error' => 'Record not found.'];
    }
    if ((int)($row['is_archived'] ?? 0) !== 1) {
        return ['success' => false, 'error' => 'Record is not archived.'];
    }

    $actorId = getCurrentUserId();
    $ownsTx = !$db->inTransaction();
    if ($ownsTx) $db->beginTransaction();
    try {
        $up = $db->prepare("UPDATE `$table` SET is_archived = 0, archived_at = NULL, archived_by = NULL WHERE `$primaryKey` = ?");
        $up->execute([$id]);

        $ar = $db->prepare("
            UPDATE archived_records
            SET restored_by = ?, restored_at = NOW()
            WHERE table_name = ? AND primary_key_name = ? AND record_id = ? AND restored_at IS NULL
            ORDER BY id DESC
            LIMIT 1
        ");
        $ar->execute([$actorId ?: null, $table, $primaryKey, $id]);

        if ($ownsTx) $db->commit();
        logAudit('restore', "Restored $table $primaryKey: $id", $table, $id);
        return ['success' => true];
    } catch (Throwable $e) {
        if ($ownsTx && $db->inTransaction()) $db->rollBack();
        return ['success' => false, 'error' => 'Failed to restore record.'];
    }
}

// Helper function to get notifications
function getNotifications() {
    if (!isLoggedIn()) {
        return ['count' => 0, 'items' => []];
    }
    
    $db = (new Database())->getConnection();
    ensureNotificationsSchema($db);
    $notifications = [];
    $totalCount = 0;
    
    // Persisted notifications (new table)
    try {
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $roleId = (int)(getCurrentUserRoleId() ?? 0);
        $recipientType = $roleId === 1 ? 'admin' : 'staff';
        $stmt = $db->prepare("
            SELECT id, title, message, category, related_table, related_id, created_at
            FROM notifications
            WHERE recipient_type = ?
              AND (recipient_id IS NULL OR recipient_id = ?)
              AND is_read = 0
            ORDER BY created_at DESC
            LIMIT 8
        ");
        $stmt->execute([$recipientType, $uid]);
        $persisted = $stmt->fetchAll();
        foreach ($persisted as $row) {
            $link = appendPortalParam(BASE_URL . 'admin/dashboard.html');
            if (($row['related_table'] ?? '') === 'service_requests') $link = appendPortalParam(BASE_URL . 'modules/service_requests/list.php');
            if (($row['related_table'] ?? '') === 'quotations') $link = appendPortalParam(BASE_URL . 'modules/quotations/list.php');
            if (($row['related_table'] ?? '') === 'invoices') $link = appendPortalParam(BASE_URL . 'modules/invoices/list.php');
            if (($row['related_table'] ?? '') === 'payments') $link = appendPortalParam(BASE_URL . 'modules/payments/list.php');
            if (($row['related_table'] ?? '') === 'projects') $link = appendPortalParam(BASE_URL . 'modules/projects/list.php');
            if (($row['related_table'] ?? '') === 'inspections') $link = appendPortalParam(BASE_URL . 'modules/inspections/list.php');
            if (($row['related_table'] ?? '') === 'payroll_attendance') $link = appendPortalParam(BASE_URL . 'modules/payroll_attendance/list.php');
            if (($row['related_table'] ?? '') === 'payroll_runs') $link = appendPortalParam(BASE_URL . 'modules/payroll_runs/list.php');
            if (($row['related_table'] ?? '') === 'payroll_workers') $link = appendPortalParam(BASE_URL . 'modules/payroll_workers/list.php');
            if (($row['related_table'] ?? '') === 'client_hr_messages') $link = appendPortalParam(BASE_URL . 'modules/messages/list.php');
            $notifications[] = [
                'type' => 'system',
                'icon' => 'fa-bell',
                'color' => 'primary',
                'count' => 1,
                'message' => $row['title'] . ': ' . $row['message'],
                'link' => $link
            ];
            $totalCount += 1;
        }
    } catch (Throwable $e) {
        // Ignore and continue with computed notifications.
    }

    // Pending Service Requests
    $stmt = $db->query("SELECT COUNT(*) as count FROM service_requests WHERE status = 'pending'");
    $serviceRequests = $stmt->fetch()['count'];
    if ($serviceRequests > 0) {
        $notifications[] = [
            'type' => 'service_request',
            'icon' => 'fa-tools',
            'color' => 'warning',
            'count' => $serviceRequests,
            'message' => $serviceRequests . ' pending service request' . ($serviceRequests > 1 ? 's' : ''),
            'link' => appendPortalParam(BASE_URL . 'modules/service_requests/list.php?status=pending')
        ];
        $totalCount += $serviceRequests;
    }
    
    // Pending Quotations
    $stmt = $db->query("SELECT COUNT(*) as count FROM quotations WHERE status = 'pending'");
    $quotations = $stmt->fetch()['count'];
    if ($quotations > 0) {
        $notifications[] = [
            'type' => 'quotation',
            'icon' => 'fa-file-invoice-dollar',
            'color' => 'info',
            'count' => $quotations,
            'message' => $quotations . ' pending quotation' . ($quotations > 1 ? 's' : ''),
            'link' => appendPortalParam(BASE_URL . 'modules/quotations/list.php?status=pending')
        ];
        $totalCount += $quotations;
    }
    
    // Unpaid Invoices
    $stmt = $db->query("SELECT COUNT(*) as count FROM invoices WHERE status IN ('unpaid', 'partial')");
    $invoices = $stmt->fetch()['count'];
    if ($invoices > 0) {
        $notifications[] = [
            'type' => 'invoice',
            'icon' => 'fa-file-invoice',
            'color' => 'danger',
            'count' => $invoices,
            'message' => $invoices . ' unpaid invoice' . ($invoices > 1 ? 's' : ''),
            'link' => appendPortalParam(BASE_URL . 'modules/invoices/list.php?status=unpaid')
        ];
        $totalCount += $invoices;
    }
    
    // Pending Inspections
    $stmt = $db->query("SELECT COUNT(*) as count FROM inspections WHERE status = 'pending'");
    $inspections = $stmt->fetch()['count'];
    if ($inspections > 0) {
        $notifications[] = [
            'type' => 'inspection',
            'icon' => 'fa-clipboard-check',
            'color' => 'primary',
            'count' => $inspections,
            'message' => $inspections . ' pending inspection' . ($inspections > 1 ? 's' : ''),
            'link' => appendPortalParam(BASE_URL . 'modules/inspections/list.php?status=pending')
        ];
        $totalCount += $inspections;
    }
    
    // Overdue Invoices (invoices past due date)
    $stmt = $db->query("SELECT COUNT(*) as count FROM invoices WHERE status IN ('unpaid', 'partial') AND due_date < CURDATE() AND due_date IS NOT NULL");
    $overdue = $stmt->fetch()['count'];
    if ($overdue > 0) {
        $notifications[] = [
            'type' => 'overdue',
            'icon' => 'fa-exclamation-triangle',
            'color' => 'danger',
            'count' => $overdue,
            'message' => $overdue . ' overdue invoice' . ($overdue > 1 ? 's' : ''),
            'link' => appendPortalParam(BASE_URL . 'modules/invoices/list.php?overdue=1')
        ];
        $totalCount += $overdue;
    }
    
    // Recent Service Requests (last 24 hours)
    $stmt = $db->query("SELECT COUNT(*) as count FROM service_requests WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)");
    $recentRequests = $stmt->fetch()['count'];
    if ($recentRequests > 0) {
        $notifications[] = [
            'type' => 'new_request',
            'icon' => 'fa-bell',
            'color' => 'success',
            'count' => $recentRequests,
            'message' => $recentRequests . ' new service request' . ($recentRequests > 1 ? 's' : '') . ' in last 24 hours',
            'link' => appendPortalParam(BASE_URL . 'modules/service_requests/list.php')
        ];
    }
    
    return [
        'count' => $totalCount,
        'items' => $notifications
    ];
}
?>
