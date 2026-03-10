<?php
require_once '../../config/config.php';
requireRoles([1, 3]);

$page_title = 'Payments';

$db = (new Database())->getConnection();
ensureArchiveSchema($db);
ensureTableArchivable($db, 'payments');
$currentRoleId = (int)(getCurrentUserRoleId() ?? 0);
$isAdminUser = in_array($currentRoleId, [0, 1], true);
$isHrUser = $currentRoleId === 3;

if (isset($_GET['approve']) && is_numeric($_GET['approve']) && $isAdminUser) {
    $id = (int)$_GET['approve'];
    $db->beginTransaction();
    try {
        $paymentStmt = $db->prepare("SELECT id, client_id, invoice_id, amount, status FROM payments WHERE id = ? LIMIT 1");
        $paymentStmt->execute([$id]);
        $payment = $paymentStmt->fetch(PDO::FETCH_ASSOC);

        if (!$payment) {
            throw new RuntimeException('Payment not found.');
        }
        if (strtolower((string)($payment['status'] ?? '')) !== 'pending') {
            throw new RuntimeException('Only pending payments can be approved.');
        }

        $invoiceId = (int)($payment['invoice_id'] ?? 0);
        if ($invoiceId <= 0) {
            throw new RuntimeException('Pending payment must be linked to an invoice.');
        }

        $invoiceBalStmt = $db->prepare("
            SELECT
                i.status,
                i.total_amount,
                COALESCE(SUM(CASE WHEN p.status = 'completed' AND COALESCE(p.is_archived, 0) = 0 AND p.id <> ? THEN p.amount ELSE 0 END), 0) AS paid_amount
            FROM invoices i
            LEFT JOIN payments p ON p.invoice_id = i.id
            WHERE i.id = ?
            GROUP BY i.id
            LIMIT 1
        ");
        $invoiceBalStmt->execute([$id, $invoiceId]);
        $invoiceBal = $invoiceBalStmt->fetch(PDO::FETCH_ASSOC);
        if (!$invoiceBal) {
            throw new RuntimeException('Linked invoice was not found.');
        }

        $remaining = round(max(0.0, (float)$invoiceBal['total_amount'] - (float)$invoiceBal['paid_amount']), 2);
        $paymentAmount = round((float)($payment['amount'] ?? 0), 2);
        if ($remaining <= 0 || $paymentAmount > $remaining) {
            throw new RuntimeException('Cannot approve. Payment exceeds invoice remaining balance of $' . number_format($remaining, 2) . '.');
        }

        $before = $db->prepare("SELECT status, total_amount FROM invoices WHERE id = ?");
        $before->execute([$invoiceId]);
        $beforeInv = $before->fetch();

        $approveStmt = $db->prepare("UPDATE payments SET status = 'completed', updated_at = NOW() WHERE id = ? AND status = 'pending'");
        $approveStmt->execute([$id]);
        if ($approveStmt->rowCount() <= 0) {
            throw new RuntimeException('Payment approval failed.');
        }

        recalculateInvoiceStatus($db, $invoiceId);
        $after = $db->prepare("SELECT status, total_amount FROM invoices WHERE id = ?");
        $after->execute([$invoiceId]);
        $afterInv = $after->fetch();

        logInvoiceAuditHistory(
            $db,
            $invoiceId,
            'payment_approved',
            (string)($beforeInv['status'] ?? null),
            (string)($afterInv['status'] ?? null),
            isset($beforeInv['total_amount']) ? (float)$beforeInv['total_amount'] : null,
            isset($afterInv['total_amount']) ? (float)$afterInv['total_amount'] : null,
            'Admin approved payment #' . (int)$id
        );

        $db->commit();

        createNotification(
            $db,
            'client',
            (int)($payment['client_id'] ?? 0),
            'Payment Approved',
            'Payment #' . (int)$id . ' was approved by admin and posted to your invoice.',
            'payment',
            'payments',
            (int)$id
        );
        notifyRoles($db, [3], 'Payment Approved', 'Admin approved payment #' . (int)$id . '.', 'payment', 'payments', (int)$id);
        logAudit('update', 'Admin approved payment #' . (int)$id, 'payments', (int)$id);
        $_SESSION['success_message'] = 'Payment approved successfully.';
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $_SESSION['error_message'] = $e->getMessage();
    }
    header('Location: list.php');
    exit();
}

if (isset($_GET['reject']) && is_numeric($_GET['reject']) && $isAdminUser) {
    $id = (int)$_GET['reject'];
    try {
        $fetch = $db->prepare("SELECT id, client_id, status FROM payments WHERE id = ? LIMIT 1");
        $fetch->execute([$id]);
        $payment = $fetch->fetch(PDO::FETCH_ASSOC);
        if (!$payment) {
            throw new RuntimeException('Payment not found.');
        }
        if (strtolower((string)($payment['status'] ?? '')) !== 'pending') {
            throw new RuntimeException('Only pending payments can be rejected.');
        }

        $upd = $db->prepare("UPDATE payments SET status = 'failed', updated_at = NOW() WHERE id = ? AND status = 'pending'");
        $upd->execute([$id]);
        if ($upd->rowCount() <= 0) {
            throw new RuntimeException('Payment rejection failed.');
        }

        createNotification(
            $db,
            'client',
            (int)($payment['client_id'] ?? 0),
            'Payment Rejected',
            'Payment #' . (int)$id . ' was rejected by admin. HR will review and correct the record.',
            'payment',
            'payments',
            (int)$id
        );
        notifyRoles($db, [3], 'Payment Rejected', 'Admin rejected payment #' . (int)$id . '.', 'payment', 'payments', (int)$id);
        logAudit('update', 'Admin rejected payment #' . (int)$id, 'payments', (int)$id);
        $_SESSION['success_message'] = 'Payment rejected.';
    } catch (Throwable $e) {
        $_SESSION['error_message'] = $e->getMessage();
    }
    header('Location: list.php');
    exit();
}

if ($isHrUser && isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $db->beginTransaction();
    try {
        // capture invoice_id before archive so we can recalc status
        $stmt = $db->prepare("SELECT invoice_id FROM payments WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        $invoiceId = (int)($row['invoice_id'] ?? 0);
        $beforeInv = null;
        if ($invoiceId > 0) {
            $bf = $db->prepare("SELECT status, total_amount FROM invoices WHERE id = ?");
            $bf->execute([$invoiceId]);
            $beforeInv = $bf->fetch();
        }

        $res = archiveRecord($db, 'payments', $id, 'id');
        if (!$res['success']) {
            throw new RuntimeException($res['error'] ?? 'Failed to archive payment');
        }

        if ($invoiceId > 0) {
            recalculateInvoiceStatus($db, $invoiceId);
            $af = $db->prepare("SELECT status, total_amount FROM invoices WHERE id = ?");
            $af->execute([$invoiceId]);
            $afterInv = $af->fetch();
            logInvoiceAuditHistory(
                $db,
                $invoiceId,
                'payment_archived',
                (string)($beforeInv['status'] ?? null),
                (string)($afterInv['status'] ?? null),
                isset($beforeInv['total_amount']) ? (float)$beforeInv['total_amount'] : null,
                isset($afterInv['total_amount']) ? (float)$afterInv['total_amount'] : null,
                'Payment #' . (int)$id . ' archived'
            );
        }

        $db->commit();
        $_SESSION['success_message'] = 'Payment archived successfully';
    } catch (Throwable $e) {
        $db->rollBack();
        $_SESSION['error_message'] = 'Failed to archive payment.';
    }
    header('Location: list.php');
    exit();
}

if ($isHrUser && isset($_GET['restore']) && is_numeric($_GET['restore'])) {
    $id = (int)$_GET['restore'];
    $stmt = $db->prepare("SELECT invoice_id FROM payments WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    $invoiceId = (int)($row['invoice_id'] ?? 0);

    $res = restoreArchivedRecord($db, 'payments', $id, 'id');
    if ($res['success'] && $invoiceId > 0) {
        recalculateInvoiceStatus($db, $invoiceId);
    }

    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Payment restored successfully'
        : ($res['error'] ?? 'Failed to restore payment');
    header('Location: list.php?view=archived');
    exit();
}

$view = (($_GET['view'] ?? 'active') === 'archived') ? 'archived' : 'active';
$isArchived = $view === 'archived' ? 1 : 0;

$stmt = $db->query("
    SELECT pay.*, c.name as client_name, i.id as invoice_id, pr.name AS project_name
    FROM payments pay
    LEFT JOIN clients c ON pay.client_id = c.id
    LEFT JOIN invoices i ON pay.invoice_id = i.id
    LEFT JOIN projects pr ON pay.project_id = pr.id
    WHERE COALESCE(pay.is_archived, 0) = " . (int)$isArchived . "
    ORDER BY pay.payment_date DESC, pay.created_at DESC, pay.id DESC
");
$payments = $stmt->fetchAll();

include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Payments</h1>
    <div class="d-flex gap-2">
        <div class="btn-group">
            <a href="list.php?view=active" class="btn btn-sm <?php echo $view === 'active' ? 'btn-primary' : 'btn-outline-primary'; ?>">Active</a>
            <a href="list.php?view=archived" class="btn btn-sm <?php echo $view === 'archived' ? 'btn-primary' : 'btn-outline-primary'; ?>">Archived</a>
        </div>
        <a href="print.php" class="btn btn-outline-dark"><i class="fas fa-print"></i> Print Records</a>
        <?php if ($isHrUser): ?>
            <a href="add.php" class="btn btn-primary"><i class="fas fa-receipt"></i> Record Payment</a>
        <?php endif; ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <img
            src="<?php echo BASE_URL; ?>image/gcash.jpg?v=20260224"
            alt="GCash QR Code"
            class="rounded border"
            style="width: 150px; max-width: 100%;"
        >
        <div>
            <h6 class="mb-1"><i class="fas fa-qrcode"></i> GCash QR</h6>
            <p class="mb-1">Use this QR for client payments, then submit payment record for admin confirmation.</p>
            <small class="text-muted">Sensitive account details are hidden for security.</small>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Client</th>
                        <th>Job Order</th>
                        <th>Invoice #</th>
                        <th>Type</th>
                        <th>Reference #</th>
                        <th>Amount</th>
                        <th>Date & Time</th>
                        <th>Payment Method</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                        <tr><td colspan="11" class="text-center text-muted">No payments found</td></tr>
                    <?php else: ?>
                        <?php foreach ($payments as $pay): ?>
                            <tr>
                                <td><?php echo $pay['id']; ?></td>
                                <td><?php echo htmlspecialchars($pay['client_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($pay['project_name'] ?? 'N/A'); ?></td>
                                <td><?php echo $pay['invoice_id'] ? '#' . $pay['invoice_id'] : 'N/A'; ?></td>
                                <td><?php echo htmlspecialchars($pay['payment_type'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($pay['reference_number'] ?? 'N/A'); ?></td>
                                <td>$<?php echo number_format($pay['amount'] ?? 0, 2); ?></td>
                                <td>
                                    <?php
                                    $datePart = $pay['payment_date'] ? date('M d, Y', strtotime($pay['payment_date'])) : 'N/A';
                                    $timePart = !empty($pay['created_at']) ? date('h:i A', strtotime($pay['created_at'])) : '';
                                    echo htmlspecialchars(trim($datePart . ' ' . $timePart));
                                    ?>
                                </td>
                                <td><?php echo htmlspecialchars($pay['payment_method'] ?? 'N/A'); ?></td>
                                <td><span class="badge status-<?php echo strtolower($pay['status'] ?? 'pending'); ?>"><?php echo htmlspecialchars($pay['status'] ?? 'Pending'); ?></span></td>
                                <td>
                                    <?php $statusLower = strtolower((string)($pay['status'] ?? 'pending')); ?>
                                    <?php if ($isAdminUser): ?>
                                        <?php if ($view !== 'archived' && $statusLower === 'pending'): ?>
                                            <a href="?approve=<?php echo $pay['id']; ?>" class="btn btn-sm btn-success" title="Approve"><i class="fas fa-check"></i></a>
                                            <a href="?reject=<?php echo $pay['id']; ?>" class="btn btn-sm btn-danger" title="Reject"><i class="fas fa-times"></i></a>
                                        <?php else: ?>
                                            <span class="text-muted small">Read only</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?php if ($statusLower === 'pending'): ?>
                                            <a href="edit.php?id=<?php echo $pay['id']; ?>" class="btn btn-sm btn-warning" title="Edit"><i class="fas fa-edit"></i></a>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm btn-secondary" title="Locked after admin decision" disabled><i class="fas fa-lock"></i></button>
                                        <?php endif; ?>
                                        <?php if ($view === 'archived'): ?>
                                            <a href="?restore=<?php echo $pay['id']; ?>" class="btn btn-sm btn-success" title="Restore"><i class="fas fa-undo"></i></a>
                                        <?php else: ?>
                                            <a href="?delete=<?php echo $pay['id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Archive"><i class="fas fa-archive"></i></a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
