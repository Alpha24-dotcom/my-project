<?php
require_once '../../config/config.php';
requireRoles([3]);
require_once '../../modules/invoices/_schema.php';

$db = (new Database())->getConnection();
ensureInvoicesProjectPhase($db);

$errors = [];
$selectedClientId = (string)($_POST['client_id'] ?? '');
$selectedProjectId = (string)($_POST['project_id'] ?? '');
$selectedStatus = (string)($_POST['status'] ?? 'unpaid');
$invoiceDateValue = (string)($_POST['invoice_date'] ?? date('Y-m-d'));
$dueDateValue = (string)($_POST['due_date'] ?? '');
$descriptionValue = (string)($_POST['description'] ?? '');

// Handle POST - MUST be before header include
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $client_id = $_POST['client_id'] ?? null;
    $project_id = $_POST['project_id'] ?? null;
    $invoice_date = $_POST['invoice_date'] ?? date('Y-m-d');
    $due_date = $_POST['due_date'] ?? null;
    $status = $_POST['status'] ?? 'unpaid';
    $description = trim($_POST['description'] ?? '');
    
    if (empty($client_id)) {
        $errors[] = 'Client is required';
    }
    if (empty($project_id) || !is_numeric($project_id)) {
        $errors[] = 'Completed job order is required before invoice generation.';
    }

    $projectInfo = null;
    if (empty($errors)) {
        $projectCheck = $db->prepare("
            SELECT
                p.id,
                p.client_id,
                p.status,
                (
                    SELECT q.id
                    FROM quotations q
                    WHERE q.project_id = p.id
                      AND q.status = 'approved'
                    ORDER BY q.id DESC
                    LIMIT 1
                ) AS approved_quotation_id
            FROM projects p
            WHERE p.id = ?
            LIMIT 1
        ");
        $projectCheck->execute([(int)$project_id]);
        $projectInfo = $projectCheck->fetch(PDO::FETCH_ASSOC) ?: null;

        if (!$projectInfo) {
            $errors[] = 'Selected job order was not found.';
        } else {
            if (strtolower((string)($projectInfo['status'] ?? '')) !== 'completed') {
                $errors[] = 'Works must be completed before generating an invoice.';
            }
            if ((int)($projectInfo['approved_quotation_id'] ?? 0) <= 0) {
                $errors[] = 'Approve quotation first before generating an invoice.';
            }
            if ((int)$client_id !== (int)($projectInfo['client_id'] ?? 0)) {
                $errors[] = 'Selected client does not match the selected job order.';
            }
        }
    }
    
    if (empty($errors)) {
        $finalClientId = (int)($projectInfo['client_id'] ?? $client_id);
        $approvedQuotationId = (int)($projectInfo['approved_quotation_id'] ?? 0);
        $stmt = $db->prepare("
            INSERT INTO invoices
                (client_id, project_id, quotation_id, invoice_date, due_date, total_amount, status, description, created_at)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        if ($stmt->execute([$finalClientId, (int)$project_id, $approvedQuotationId, $invoice_date, $due_date ?: null, 0, $status, $description])) {
            $id = (int)$db->lastInsertId();
            $total = recalculateInvoiceTotalFromItems($db, $id);
            notifyClientDocumentDelivery(
                $db,
                (int)$finalClientId,
                'New Invoice Issued',
                'Invoice #' . $id . ' has been issued and forwarded to your Invoices module.',
                'invoice',
                'invoices',
                $id
            );
            logAudit('create', "Created invoice #$id", 'invoices', $id);
            logInvoiceAuditHistory($db, $id, 'created', null, $status, null, (float)$total, 'Invoice created');
            notifyRoles($db, [1, 3], 'Invoice Created', "Invoice #$id has been created.", 'invoice', 'invoices', $id);
            $_SESSION['success_message'] = 'Invoice created. Add invoice items to compute the total amount.';
            header('Location: ../invoice_items/list.php?invoice_id=' . $id);
            exit();
        }
    }
}

$stmt = $db->query("SELECT id, name FROM clients ORDER BY name");
$clients = $stmt->fetchAll();

$projectsStmt = $db->query("
    SELECT
        p.id,
        p.name,
        p.client_id,
        c.name AS client_name,
        (
            SELECT q.id
            FROM quotations q
            WHERE q.project_id = p.id
              AND q.status = 'approved'
            ORDER BY q.id DESC
            LIMIT 1
        ) AS approved_quotation_id
    FROM projects p
    LEFT JOIN clients c ON c.id = p.client_id
    WHERE p.status = 'completed'
    ORDER BY p.created_at DESC, p.id DESC
");
$eligibleProjects = [];
if ($projectsStmt) {
    $eligibleProjects = array_values(array_filter(
        $projectsStmt->fetchAll(PDO::FETCH_ASSOC),
        static fn($row) => (int)($row['approved_quotation_id'] ?? 0) > 0
    ));
}

$page_title = 'Create Invoice';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Create Invoice</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Completed Job Order <span class="text-danger">*</span></label>
                        <select name="project_id" id="project_id" class="form-select" required>
                            <option value="">Select Completed Job Order</option>
                            <?php foreach ($eligibleProjects as $project): ?>
                                <option
                                    value="<?php echo (int)$project['id']; ?>"
                                    data-client-id="<?php echo (int)$project['client_id']; ?>"
                                    <?php echo ((string)$project['id'] === $selectedProjectId) ? 'selected' : ''; ?>
                                >
                                    <?php echo htmlspecialchars($project['name'] . ' | ' . ($project['client_name'] ?? 'Client')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Only completed job orders with approved quotations can be invoiced.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Client <span class="text-danger">*</span></label>
                        <select name="client_id" id="client_id" class="form-select" required>
                            <option value="">Select Client</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo ((string)$c['id'] === $selectedClientId) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Invoice Date</label>
                            <input type="date" name="invoice_date" class="form-control" value="<?php echo htmlspecialchars($invoiceDateValue); ?>" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Due Date</label>
                            <input type="date" name="due_date" class="form-control" value="<?php echo htmlspecialchars($dueDateValue); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="unpaid" <?php echo $selectedStatus === 'unpaid' ? 'selected' : ''; ?>>Unpaid</option>
                                <option value="paid" <?php echo $selectedStatus === 'paid' ? 'selected' : ''; ?>>Paid</option>
                                <option value="partial" <?php echo $selectedStatus === 'partial' ? 'selected' : ''; ?>>Partial</option>
                            </select>
                        </div>
                    </div>
                    <div class="alert alert-info">Total amount is auto-calculated from Invoice Items after this billing step is created.</div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="4"><?php echo htmlspecialchars($descriptionValue); ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Create Invoice</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const projectSelect = document.getElementById('project_id');
    const clientSelect = document.getElementById('client_id');
    if (!projectSelect || !clientSelect) {
        return;
    }

    function syncClientFromProject() {
        const selected = projectSelect.options[projectSelect.selectedIndex];
        const clientId = selected ? selected.getAttribute('data-client-id') : '';
        if (clientId) {
            clientSelect.value = clientId;
        }
    }

    projectSelect.addEventListener('change', syncClientFromProject);
    syncClientFromProject();
})();
</script>

<?php include '../../includes/footer.php'; ?>
