<?php
require_once '../../config/config.php';
requireRoles([1, 3]);

$db = (new Database())->getConnection();
$printedAt = date('F d, Y h:i A');

$stmt = $db->query("
    SELECT pay.*, c.name as client_name, i.id as invoice_id, pr.name AS project_name
    FROM payments pay
    LEFT JOIN clients c ON pay.client_id = c.id
    LEFT JOIN invoices i ON pay.invoice_id = i.id
    LEFT JOIN projects pr ON pay.project_id = pr.id
    ORDER BY pay.payment_date DESC, pay.created_at DESC, pay.id DESC
");
$payments = $stmt->fetchAll();

$grandTotal = 0.0;
foreach ($payments as $p) {
    $grandTotal += (float)($p['amount'] ?? 0);
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>WRPlumb - Payment Records</title>
    <style>
        body { font-family: Arial, sans-serif; color: #222; margin: 24px; }
        h1 { margin: 0 0 4px; font-size: 24px; }
        .meta { margin-bottom: 18px; color: #555; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th, td { border: 1px solid #bbb; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f2f2f2; }
        .right { text-align: right; }
        .signatures { margin-top: 36px; display: flex; gap: 48px; }
        .sig { flex: 1; }
        .sig-line { margin-top: 38px; border-top: 1px solid #333; padding-top: 6px; font-size: 12px; }
        @media print {
            .no-print { display: none; }
            body { margin: 12px; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 12px;">
        <button onclick="window.print()">Print</button>
    </div>

    <h1>WRPlumb Payment Records</h1>
    <div class="meta">
        Printed at: <?php echo htmlspecialchars($printedAt); ?><br>
        Total records: <?php echo count($payments); ?> | Grand total: PHP <?php echo number_format($grandTotal, 2); ?>
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Client</th>
                <th>Job Order</th>
                <th>Invoice</th>
                <th>Type</th>
                <th>Reference</th>
                <th>Amount</th>
                <th>Date & Time</th>
                <th>Method</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($payments)): ?>
                <tr>
                    <td colspan="10" style="text-align:center;color:#666;">No payment records found.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($payments as $pay): ?>
                    <tr>
                        <td><?php echo (int)$pay['id']; ?></td>
                        <td><?php echo htmlspecialchars($pay['client_name'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($pay['project_name'] ?? 'N/A'); ?></td>
                        <td><?php echo !empty($pay['invoice_id']) ? ('#' . (int)$pay['invoice_id']) : 'N/A'; ?></td>
                        <td><?php echo htmlspecialchars($pay['payment_type'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($pay['reference_number'] ?? 'N/A'); ?></td>
                        <td class="right">PHP <?php echo number_format((float)($pay['amount'] ?? 0), 2); ?></td>
                        <td>
                            <?php
                            $d = !empty($pay['payment_date']) ? date('M d, Y', strtotime($pay['payment_date'])) : 'N/A';
                            $t = !empty($pay['created_at']) ? date('h:i A', strtotime($pay['created_at'])) : '';
                            echo htmlspecialchars(trim($d . ' ' . $t));
                            ?>
                        </td>
                        <td><?php echo htmlspecialchars($pay['payment_method'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($pay['status'] ?? 'N/A'); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="signatures">
        <div class="sig">
            <div class="sig-line">Prepared by (Admin Signature)</div>
        </div>
        <div class="sig">
            <div class="sig-line">Checked by</div>
        </div>
        <div class="sig">
            <div class="sig-line">Received by (Client Signature)</div>
        </div>
    </div>
</body>
</html>
