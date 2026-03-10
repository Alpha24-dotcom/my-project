<?php
require_once '../../config/config.php';
requireLogin();
require_once '../../modules/invoices/_schema.php';
require_once '../../modules/appointment_invoices/_schema.php';

$db = (new Database())->getConnection();
ensureInvoicesProjectPhase($db);
ensureAppointmentInvoicesSchema($db);

if (isset($_GET['create_invoice']) && is_numeric($_GET['create_invoice'])) {
    $appointmentId = (int)$_GET['create_invoice'];

    $stmt = $db->prepare("SELECT appointment_id, client_id, problem_description, appointment_date FROM appointments WHERE appointment_id = ? LIMIT 1");
    $stmt->execute([$appointmentId]);
    $appointment = $stmt->fetch();

    if (!$appointment) {
        $_SESSION['error_message'] = 'Appointment not found.';
        header('Location: list.php');
        exit();
    }

    // Avoid duplicate auto-linking for same appointment.
    $stmt = $db->prepare("SELECT invoice_id FROM appointment_invoices WHERE appointment_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$appointmentId]);
    $existingLink = $stmt->fetch();
    if ($existingLink && !empty($existingLink['invoice_id'])) {
        $_SESSION['success_message'] = 'This appointment is already linked to an invoice.';
        header('Location: ' . BASE_URL . 'modules/invoices/edit.php?id=' . (int)$existingLink['invoice_id']);
        exit();
    }

    $projectStmt = $db->prepare("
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
        WHERE p.appointment_id = ?
        ORDER BY p.id DESC
        LIMIT 1
    ");
    $projectStmt->execute([$appointmentId]);
    $project = $projectStmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!$project) {
        $_SESSION['error_message'] = 'Cannot create invoice yet. Link this appointment to a job order first.';
        header('Location: list.php');
        exit();
    }
    if ((int)($project['client_id'] ?? 0) !== (int)($appointment['client_id'] ?? 0)) {
        $_SESSION['error_message'] = 'Cannot create invoice: appointment client does not match linked job order client.';
        header('Location: list.php');
        exit();
    }
    if (strtolower((string)($project['status'] ?? '')) !== 'completed') {
        $_SESSION['error_message'] = 'Cannot create invoice yet. Works must be completed first.';
        header('Location: list.php');
        exit();
    }
    $approvedQuotationId = (int)($project['approved_quotation_id'] ?? 0);
    if ($approvedQuotationId <= 0) {
        $_SESSION['error_message'] = 'Cannot create invoice yet. Approve the quotation first.';
        header('Location: list.php');
        exit();
    }

    $db->beginTransaction();
    try {
        $invoiceDate = date('Y-m-d');
        $dueDate = date('Y-m-d', strtotime('+7 days'));
        $desc = 'Auto-generated from Appointment #' . $appointmentId . ' / Job Order #' . (int)$project['id'] . ': ' . trim((string)$appointment['problem_description']);

        $stmt = $db->prepare("
            INSERT INTO invoices (client_id, project_id, quotation_id, invoice_date, due_date, total_amount, status, description, created_at)
            VALUES (?, ?, ?, ?, ?, 0.00, 'unpaid', ?, NOW())
        ");
        $stmt->execute([
            (int)$appointment['client_id'],
            (int)$project['id'],
            $approvedQuotationId,
            $invoiceDate,
            $dueDate,
            $desc
        ]);
        $invoiceId = (int)$db->lastInsertId();

        $stmt = $db->prepare("INSERT INTO appointment_invoices (appointment_id, invoice_id, created_at) VALUES (?, ?, NOW())");
        $stmt->execute([$appointmentId, $invoiceId]);
        $appointmentInvoiceLinkId = (int)$db->lastInsertId();

        $db->commit();

        logAudit('create', "Created invoice #$invoiceId from appointment #$appointmentId", 'invoices', $invoiceId);
        logAudit('create', "Linked appointment #$appointmentId to invoice #$invoiceId", 'appointment_invoices', $appointmentInvoiceLinkId);

        $_SESSION['success_message'] = "Invoice #$invoiceId created and linked to appointment #$appointmentId.";
        header('Location: ' . BASE_URL . 'modules/invoices/edit.php?id=' . $invoiceId);
        exit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('appointments/list create_invoice failed: ' . $e->getMessage());
        $_SESSION['error_message'] = 'Failed to create linked invoice.';
        header('Location: list.php');
        exit();
    }
}

$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? 'all';

$where = [];
$params = [];

if ($status !== 'all') {
    $where[] = 'a.status = ?';
    $params[] = $status;
}

if (!empty($search)) {
    $where[] = '(c.name LIKE ? OR a.location LIKE ? OR a.contact_person LIKE ?)';
    $searchParam = '%' . $search . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

$query = "
    SELECT a.appointment_id, a.status, a.appointment_date, a.location, a.contact_person,
           c.name AS client_name, u.full_name AS manager_name,
           (
               SELECT p.id
               FROM projects p
               WHERE p.appointment_id = a.appointment_id
               ORDER BY p.id DESC
               LIMIT 1
           ) AS project_id,
           (
               SELECT p.status
               FROM projects p
               WHERE p.appointment_id = a.appointment_id
               ORDER BY p.id DESC
               LIMIT 1
           ) AS project_status,
           (
               SELECT q.id
               FROM quotations q
               WHERE q.project_id = (
                   SELECT p2.id
                   FROM projects p2
                   WHERE p2.appointment_id = a.appointment_id
                   ORDER BY p2.id DESC
                   LIMIT 1
               )
                 AND q.status = 'approved'
               ORDER BY q.id DESC
               LIMIT 1
           ) AS approved_quotation_id
    FROM appointments a
    LEFT JOIN clients c ON a.client_id = c.id
    LEFT JOIN users u ON a.manager_id = u.id
";

if (!empty($where)) {
    $query .= ' WHERE ' . implode(' AND ', $where);
}

$query .= ' ORDER BY a.appointment_date DESC';

$stmt = $db->prepare($query);
$stmt->execute($params);
$appointments = $stmt->fetchAll();

$page_title = 'Appointments';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Appointments</h1>
    <a href="add.php" class="btn btn-primary">
        <i class="fas fa-plus"></i> Add Appointment
    </a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" class="row g-2">
            <div class="col-md-4">
                <input type="text" name="search" class="form-control" placeholder="Search client, location, contact..." value="<?php echo htmlspecialchars($search); ?>">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select">
                    <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All</option>
                    <option value="Pending" <?php echo $status === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="Scheduled" <?php echo $status === 'Scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                    <option value="Completed" <?php echo $status === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                    <option value="Cancelled" <?php echo $status === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-secondary">
                    <i class="fas fa-search"></i> Filter
                </button>
                <?php if (!empty($search) || $status !== 'all'): ?>
                    <a href="list.php" class="btn btn-outline-secondary ms-1">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Client</th>
                        <th>Admin</th>
                        <th>Location</th>
                        <th>Contact</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($appointments)): ?>
                        <tr><td colspan="8" class="text-center text-muted">No appointments found</td></tr>
                    <?php else: ?>
                        <?php foreach ($appointments as $appt): ?>
                            <?php
                                $canCreateInvoice = ((int)($appt['project_id'] ?? 0) > 0)
                                    && (strtolower((string)($appt['project_status'] ?? '')) === 'completed')
                                    && ((int)($appt['approved_quotation_id'] ?? 0) > 0);
                            ?>
                            <tr>
                                <td><?php echo (int) $appt['appointment_id']; ?></td>
                                <td><?php echo htmlspecialchars($appt['client_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($appt['manager_name'] ?? 'Unassigned'); ?></td>
                                <td><?php echo htmlspecialchars($appt['location']); ?></td>
                                <td><?php echo htmlspecialchars($appt['contact_person'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($appt['status']); ?></td>
                                <td><?php echo $appt['appointment_date'] ? date('M d, Y H:i', strtotime($appt['appointment_date'])) : '-'; ?></td>
                                <td>
                                    <a href="edit.php?id=<?php echo (int) $appt['appointment_id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($canCreateInvoice): ?>
                                        <a href="?create_invoice=<?php echo (int) $appt['appointment_id']; ?>" class="btn btn-sm btn-primary" title="Create Linked Invoice">
                                            <i class="fas fa-file-invoice-dollar"></i>
                                        </a>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-secondary" title="Complete works and approve quotation first" disabled>
                                            <i class="fas fa-file-invoice-dollar"></i>
                                        </button>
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
