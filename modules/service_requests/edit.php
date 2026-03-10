<?php
require_once '../../config/config.php';
requireRoles([1]);
require_once '../../modules/projects/_schema.php';
require_once '../../modules/inspections/_schema.php';
require_once '../../modules/service_requests/_schema.php';
require_once '../../modules/services/_schema.php';
require_once '../../modules/users/_schema.php';

$page_title = 'Edit Service Request';

$db = (new Database())->getConnection();
ensureServiceRequestsSchema($db);
ensureServiceRequestAttachmentsSchema($db);
ensureProjectsServiceRequestLink($db);
ensureProjectsAppointmentLink($db);
ensureInspectionsSchema($db);
ensureUsersAvailabilitySchema($db);
ensureServicesSchema($db);

$allowedServiceCategories = ['plumbing', 'construction'];
$servicesStmt = $db->query("SELECT name, category FROM services WHERE is_active = 1 ORDER BY category ASC, name ASC");
$servicesRows = $servicesStmt ? $servicesStmt->fetchAll(PDO::FETCH_ASSOC) : [];
$servicesByCategory = [
    'plumbing' => [],
    'construction' => [],
];
foreach ($servicesRows as $srv) {
    $category = strtolower(trim((string)($srv['category'] ?? '')));
    $name = trim((string)($srv['name'] ?? ''));
    if ($name === '' || !isset($servicesByCategory[$category])) {
        continue;
    }
    if (!in_array($name, $servicesByCategory[$category], true)) {
        $servicesByCategory[$category][] = $name;
    }
}
$hasActiveServiceCatalog = !empty($servicesByCategory['plumbing']) || !empty($servicesByCategory['construction']);

$resolveServiceCategory = static function (array $catalog, string $serviceType): string {
    $needle = trim($serviceType);
    if ($needle === '') {
        return '';
    }
    foreach ($catalog as $category => $items) {
        if (in_array($needle, $items, true)) {
            return (string)$category;
        }
    }
    return '';
};

$rawReturnUrl = trim((string)($_GET['return'] ?? $_POST['return_url'] ?? ''));
$returnUrl = 'list.php';
if ($rawReturnUrl !== '') {
    $lower = strtolower($rawReturnUrl);
    $hasScheme = strpos($rawReturnUrl, '://') !== false;
    $startsProtocolRelative = strpos($rawReturnUrl, '//') === 0;
    $isJs = strpos($lower, 'javascript:') === 0;
    if (!$hasScheme && !$startsProtocolRelative && !$isJs) {
        $returnUrl = $rawReturnUrl;
    }
}

$id = $_GET['id'] ?? 0;

$stmt = $db->prepare("SELECT * FROM service_requests WHERE id = ?");
$stmt->execute([$id]);
$request = $stmt->fetch();

if (!$request) {
    $_SESSION['error_message'] = 'Service request not found';
    header('Location: ' . $returnUrl);
    exit();
}

$oldStatus = (string)($request['status'] ?? 'pending');

$errors = [];
$selectedInspectorId = null;
$previousInspectorId = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $client_id = $_POST['client_id'] ?? null;
    $service_category = strtolower(trim((string)($_POST['service_category'] ?? '')));
    $service_type = trim($_POST['service_type'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $status = $_POST['status'] ?? 'pending';
    $priority = $_POST['priority'] ?? 'medium';
    $selectedInspectorId = isset($_POST['inspector_id']) && $_POST['inspector_id'] !== ''
        ? (int)$_POST['inspector_id']
        : null;

    // Capture currently assigned inspector (if any) so we can notify clients only on new assignment/changes.
    try {
        $prevInspectorLookup = $db->prepare("
            SELECT COALESCE(i.inspector_id, a.manager_id, p.manager_id) AS inspector_id
            FROM projects p
            LEFT JOIN inspections i ON i.project_id = p.id
            LEFT JOIN appointments a ON a.appointment_id = p.appointment_id
            WHERE p.service_request_id = ?
            ORDER BY i.id DESC, p.id DESC
            LIMIT 1
        ");
        $prevInspectorLookup->execute([(int)$id]);
        $prevInspectorRow = $prevInspectorLookup->fetch(PDO::FETCH_ASSOC);
        if ($prevInspectorRow && isset($prevInspectorRow['inspector_id']) && $prevInspectorRow['inspector_id'] !== null) {
            $previousInspectorId = (int)$prevInspectorRow['inspector_id'];
        }
    } catch (Throwable $e) {
        $previousInspectorId = null;
    }
    
    if (empty($client_id) || empty($service_type)) {
        $errors[] = 'Client and service type are required';
    }
    if (!in_array($service_category, $allowedServiceCategories, true)) {
        $errors[] = 'Please select a valid service category.';
    }
    if (
        $service_category !== ''
        && isset($servicesByCategory[$service_category])
        && !in_array($service_type, $servicesByCategory[$service_category], true)
        && $service_type !== (string)($request['service_type'] ?? '')
    ) {
        $errors[] = 'Please select a valid service type from the selected category.';
    }

    if ($selectedInspectorId !== null) {
        $inspectorCheck = $db->prepare("SELECT id FROM users WHERE id = ? AND role_id = 4 AND status = 'active' AND availability = 'available' LIMIT 1");
        $inspectorCheck->execute([$selectedInspectorId]);
        if (!$inspectorCheck->fetch()) {
            $errors[] = 'Selected inspector is invalid, inactive, or unavailable.';
        }
    }
    if ($status === 'in_progress' && $selectedInspectorId === null) {
        $errors[] = 'Assign an inspector before confirming this request as In Progress.';
    }
    
    if (empty($errors)) {
        // If the request is in progress, ensure it is linked to project/appointment
        // and mirrored into the inspections queue.
        $createdProjectId = null;
        $createdAppointmentId = null;
        $createdInspectionId = null;
        $updatedInspectionId = null;

        $db->beginTransaction();
        try {
            // Ensure linking column exists before we try to use it
            ensureProjectsServiceRequestLink($db);
            ensureProjectsAppointmentLink($db);
            ensureInspectionsSchema($db);

            $stmt = $db->prepare("UPDATE service_requests SET client_id = ?, service_type = ?, description = ?, address = ?, status = ?, priority = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$client_id, $service_type, $description, $address, $status, $priority, $id]);

            $isInProgress = ($status === 'in_progress');
            if ($isInProgress) {
                // Avoid duplicates
                $stmt = $db->prepare("SELECT id FROM projects WHERE service_request_id = ? LIMIT 1");
                $stmt->execute([(int)$id]);
                $existing = $stmt->fetch();
                if ($existing && isset($existing['id'])) {
                    $createdProjectId = (int)$existing['id'];
                    if ($selectedInspectorId !== null) {
                        $stmt = $db->prepare("UPDATE projects SET manager_id = ? WHERE id = ?");
                        $stmt->execute([$selectedInspectorId, $createdProjectId]);
                    }
                } else {
                    $projName = "Job Order - " . $service_type;
                    $projDescParts = [];
                    $projDescParts[] = "Created from Service Request #$id";
                    $addr = trim((string)$address);
                    if ($addr !== '') {
                        $projDescParts[] = "Address: " . $addr;
                    }
                    if ($description !== '') {
                        $projDescParts[] = "";
                        $projDescParts[] = $description;
                    }
                    $projDesc = implode("\n", $projDescParts);

                    $managerId = $selectedInspectorId ?: getCurrentUserId();
                    $stmt = $db->prepare("
                        INSERT INTO projects (client_id, service_request_id, name, description, status, start_date, created_at, manager_id)
                        VALUES (?, ?, ?, ?, 'on_hold', ?, NOW(), ?)
                    ");
                    $stmt->execute([
                        $client_id,
                        (int)$id,
                        $projName,
                        $projDesc,
                        date('Y-m-d'),
                        $managerId ?: null,
                    ]);
                    $createdProjectId = (int)$db->lastInsertId();
                }

                // Ensure project has an appointment linked.
                $stmt = $db->prepare("SELECT appointment_id FROM projects WHERE id = ? LIMIT 1");
                $stmt->execute([(int)$createdProjectId]);
                $projRow = $stmt->fetch();
                $existingAppointmentId = (int)($projRow['appointment_id'] ?? 0);
                $managerId = $selectedInspectorId ?: getCurrentUserId();
                $appointmentIdForInspection = null;
                $inspectionDate = null;

                if ($existingAppointmentId <= 0) {
                    $location = trim((string)$address);
                    if ($location === '') {
                        $location = 'To be confirmed';
                    }

                    $contactPerson = null;
                    try {
                        $stmtClient = $db->prepare("SELECT name FROM clients WHERE id = ? LIMIT 1");
                        $stmtClient->execute([(int)$client_id]);
                        $clientRow = $stmtClient->fetch();
                        if ($clientRow && !empty($clientRow['name'])) {
                            $contactPerson = (string)$clientRow['name'];
                        }
                    } catch (Throwable $e) {
                        // Ignore optional contact prefill errors
                    }

                    $apptDate = date('Y-m-d 09:00:00', strtotime('+1 day'));
                    $apptProblem = trim($description);
                    if ($apptProblem === '') {
                        $apptProblem = "Initial inspection for Service Request #$id ($service_type)";
                    }

                    $stmt = $db->prepare("
                        INSERT INTO appointments (client_id, manager_id, problem_description, location, contact_person, status, appointment_date, created_at)
                        VALUES (?, ?, ?, ?, ?, 'Scheduled', ?, NOW())
                    ");
                    $stmt->execute([
                        (int)$client_id,
                        $managerId ?: null,
                        $apptProblem,
                        $location,
                        $contactPerson,
                        $apptDate,
                    ]);
                    $createdAppointmentId = (int)$db->lastInsertId();
                    $appointmentIdForInspection = $createdAppointmentId;
                    $inspectionDate = date('Y-m-d', strtotime($apptDate));

                    $stmt = $db->prepare("UPDATE projects SET appointment_id = ? WHERE id = ?");
                    $stmt->execute([(int)$createdAppointmentId, (int)$createdProjectId]);
                } elseif ($selectedInspectorId !== null) {
                    $stmt = $db->prepare("UPDATE appointments SET manager_id = ? WHERE appointment_id = ?");
                    $stmt->execute([$selectedInspectorId, $existingAppointmentId]);
                    $appointmentIdForInspection = $existingAppointmentId;
                } else {
                    $appointmentIdForInspection = $existingAppointmentId;
                }

                if ($appointmentIdForInspection !== null) {
                    $apptInfo = $db->prepare("SELECT appointment_date FROM appointments WHERE appointment_id = ? LIMIT 1");
                    $apptInfo->execute([(int)$appointmentIdForInspection]);
                    $apptRow = $apptInfo->fetch(PDO::FETCH_ASSOC);
                    if (!empty($apptRow['appointment_date'])) {
                        $inspectionDate = date('Y-m-d', strtotime((string)$apptRow['appointment_date']));
                    }
                }

                // Push request into inspections queue, assign personnel for confirmation.
                $inspectionStatus = $selectedInspectorId !== null ? 'scheduled' : 'pending';
                $inspectionType = 'Service Request Confirmation';
                $inspectionNotes = "Auto-created from Service Request #$id";

                $stmt = $db->prepare("SELECT id FROM inspections WHERE project_id = ? ORDER BY id DESC LIMIT 1");
                $stmt->execute([(int)$createdProjectId]);
                $existingInspection = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($existingInspection && isset($existingInspection['id'])) {
                    $updatedInspectionId = (int)$existingInspection['id'];
                    if ($selectedInspectorId !== null) {
                        $stmt = $db->prepare("UPDATE inspections SET inspector_id = ?, appointment_id = COALESCE(appointment_id, ?), updated_at = NOW() WHERE id = ?");
                        $stmt->execute([$selectedInspectorId, $appointmentIdForInspection, $updatedInspectionId]);
                    }
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO inspections (client_id, project_id, appointment_id, inspection_type, inspection_date, status, inspector_id, notes, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([
                        (int)$client_id,
                        (int)$createdProjectId,
                        $appointmentIdForInspection,
                        $inspectionType,
                        $inspectionDate,
                        $inspectionStatus,
                        $selectedInspectorId,
                        $inspectionNotes,
                    ]);
                    $createdInspectionId = (int)$db->lastInsertId();
                }
            }

            $db->commit();

            $notifyInspectorAssigned = ($status === 'in_progress')
                && ($selectedInspectorId !== null)
                && ($previousInspectorId !== $selectedInspectorId);
            if ($notifyInspectorAssigned) {
                try {
                    $inspectorNameStmt = $db->prepare("
                        SELECT COALESCE(NULLIF(TRIM(full_name), ''), NULLIF(TRIM(username), ''), 'Inspector') AS inspector_name
                        FROM users
                        WHERE id = ?
                        LIMIT 1
                    ");
                    $inspectorNameStmt->execute([$selectedInspectorId]);
                    $inspectorName = (string)($inspectorNameStmt->fetchColumn() ?: 'Inspector');
                    $scheduleText = '';
                    if (!empty($inspectionDate)) {
                        $scheduleText = ' Inspection date: ' . date('M d, Y', strtotime((string)$inspectionDate)) . '.';
                    }
                    createNotification(
                        $db,
                        'client',
                        (int)$client_id,
                        'Inspection Personnel Assigned',
                        'Inspector ' . $inspectorName . ' has been assigned to your service request #' . (int)$id . '.' . $scheduleText,
                        'inspection',
                        'service_requests',
                        (int)$id
                    );
                } catch (Throwable $e) {
                    // Non-blocking: assignment should still succeed even if notification fails.
                }
            }

            if ($oldStatus !== $status && $status === 'completed') {
                createNotification(
                    $db,
                    'client',
                    (int)$client_id,
                    'Service Request Completed',
                    'Your service request #' . (int)$id . ' has been completed and updated in your Service Requests module.',
                    'service_request',
                    'service_requests',
                    (int)$id
                );
            }

            logAudit('update', "Updated service request: $service_type", 'service_requests', $id);
            if ($createdProjectId) {
                logAudit('create', "Created/updated project from service request #$id", 'projects', $createdProjectId);
                if ($createdAppointmentId) {
                    logAudit('create', "Created appointment from service request #$id", 'appointments', $createdAppointmentId);
                }
                if ($createdInspectionId) {
                    logAudit('create', "Created inspection from service request #$id", 'inspections', $createdInspectionId);
                } elseif ($updatedInspectionId) {
                    logAudit('update', "Updated inspection assignment from service request #$id", 'inspections', $updatedInspectionId);
                }

                if ($createdAppointmentId && $createdInspectionId) {
                    $_SESSION['success_message'] = "Service request moved to In Progress. Appointment (#$createdAppointmentId) and inspection (#$createdInspectionId) were created. Job order is on hold until quotation approval.";
                } elseif ($createdInspectionId) {
                    $_SESSION['success_message'] = "Service request moved to In Progress. Inspection created (#$createdInspectionId). Job order is on hold until quotation approval.";
                } elseif ($updatedInspectionId) {
                    $_SESSION['success_message'] = "Service request updated. Inspection personnel assignment updated (#$updatedInspectionId).";
                } else {
                    $_SESSION['success_message'] = "Service request moved to In Progress. Linked project is ready for inspection queue.";
                }
            } else {
                $_SESSION['success_message'] = 'Service request updated successfully';
            }
            header('Location: ' . $returnUrl);
            exit();
        } catch (Throwable $e) {
            $db->rollBack();
            error_log('service_requests edit update failed for id ' . (int)$id . ': ' . $e->getMessage());
            $errors[] = 'Failed to update service request. Please try again.';
        }
    }
} else {
    $_POST = $request;
    $_POST['service_category'] = $resolveServiceCategory($servicesByCategory, (string)($_POST['service_type'] ?? ''));
}

$stmt = $db->query("SELECT id, name FROM clients ORDER BY name");
$clients = $stmt->fetchAll();

$stmt = $db->query("SELECT id, full_name, username FROM users WHERE role_id = 4 AND status = 'active' AND availability = 'available' ORDER BY full_name, username");
$inspectors = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $inspectorLookup = $db->prepare("
        SELECT
            COALESCE(i.inspector_id, a.manager_id, p.manager_id) AS inspector_id
        FROM projects p
        LEFT JOIN inspections i ON i.project_id = p.id
        LEFT JOIN appointments a ON a.appointment_id = p.appointment_id
        WHERE p.service_request_id = ?
        ORDER BY i.id DESC, p.id DESC
        LIMIT 1
    ");
    $inspectorLookup->execute([(int)$id]);
    $inspectorRow = $inspectorLookup->fetch(PDO::FETCH_ASSOC);
    $selectedInspectorId = isset($inspectorRow['inspector_id']) && $inspectorRow['inspector_id'] !== null
        ? (int)$inspectorRow['inspector_id']
        : null;
} else {
    $selectedInspectorId = isset($_POST['inspector_id']) && $_POST['inspector_id'] !== ''
        ? (int)$_POST['inspector_id']
        : null;
}

$stmt = $db->prepare("SELECT * FROM service_request_attachments WHERE service_request_id = ? ORDER BY uploaded_at DESC");
$stmt->execute([(int)$id]);
$attachments = $stmt->fetchAll();

$address = trim((string)($_POST['address'] ?? $request['address'] ?? ''));
$mapUrl = $address !== '' ? ('https://www.google.com/maps/search/?api=1&query=' . rawurlencode($address)) : '';

include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Edit Service Request</h5>
                <a href="<?php echo htmlspecialchars($returnUrl); ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> Back to list
                </a>
            </div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                <?php if (!$hasActiveServiceCatalog): ?>
                    <div class="alert alert-warning">
                        No active services found. Please add or activate services first in the Services module.
                    </div>
                <?php endif; ?>
                
                <form method="POST">
                    <input type="hidden" name="return_url" value="<?php echo htmlspecialchars($returnUrl); ?>">
                    <div class="mb-3">
                        <label class="form-label">Client <span class="text-danger">*</span></label>
                        <select name="client_id" class="form-select" required>
                            <option value="">Select Client</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo ($_POST['client_id'] == $c['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Service Category <span class="text-danger">*</span></label>
                            <select name="service_category" id="service_category" class="form-select" required>
                                <option value="">Select Category</option>
                                <option value="plumbing" <?php echo (($_POST['service_category'] ?? '') === 'plumbing') ? 'selected' : ''; ?>>Plumbing</option>
                                <option value="construction" <?php echo (($_POST['service_category'] ?? '') === 'construction') ? 'selected' : ''; ?>>Construction</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Service Type <span class="text-danger">*</span></label>
                            <select name="service_type" id="service_type" class="form-select" required>
                                <option value="">Select Service Type</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="4"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Service Address</label>
                        <input type="text" name="address" class="form-control" value="<?php echo htmlspecialchars($_POST['address'] ?? ''); ?>" placeholder="Enter service location/address">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Assign Inspector</label>
                        <select name="inspector_id" class="form-select">
                            <option value="">Select inspector (optional)</option>
                            <?php foreach ($inspectors as $ins): ?>
                                <?php
                                    $insId = (int)$ins['id'];
                                    $insName = trim((string)($ins['full_name'] ?? ''));
                                    if ($insName === '') {
                                        $insName = trim((string)($ins['username'] ?? 'Inspector'));
                                    }
                                ?>
                                <option value="<?php echo $insId; ?>" <?php echo ($selectedInspectorId === $insId) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($insName); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">When status is set to In Progress, this request is added to Inspections and the selected personnel is assigned for confirmation.</div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="pending" <?php echo ($_POST['status'] == 'pending') ? 'selected' : ''; ?>>Pending</option>
                                <option value="in_progress" <?php echo ($_POST['status'] == 'in_progress') ? 'selected' : ''; ?>>In Progress</option>
                                <option value="completed" <?php echo ($_POST['status'] == 'completed') ? 'selected' : ''; ?>>Completed</option>
                                <option value="cancelled" <?php echo ($_POST['status'] == 'cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Priority</label>
                            <select name="priority" class="form-select">
                                <option value="low" <?php echo ($_POST['priority'] == 'low') ? 'selected' : ''; ?>>Low</option>
                                <option value="medium" <?php echo ($_POST['priority'] == 'medium') ? 'selected' : ''; ?>>Medium</option>
                                <option value="high" <?php echo ($_POST['priority'] == 'high') ? 'selected' : ''; ?>>High</option>
                                <option value="urgent" <?php echo ($_POST['priority'] == 'urgent') ? 'selected' : ''; ?>>Urgent</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update</button>
                    <a href="<?php echo htmlspecialchars($returnUrl); ?>" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-header"><h5 class="mb-0"><i class="fas fa-map-marked-alt"></i> Service Location</h5></div>
            <div class="card-body">
                <div class="mb-2 text-muted small">Service Address</div>
                <div class="mb-3">
                    <strong><?php echo $address !== '' ? htmlspecialchars($address) : 'No address provided.'; ?></strong>
                </div>
                <?php if ($mapUrl): ?>
                    <a href="<?php echo htmlspecialchars($mapUrl); ?>" class="btn btn-primary w-100" rel="noopener noreferrer">
                        <i class="fas fa-directions"></i> Open in Google Maps
                    </a>
                <?php else: ?>
                    <button type="button" class="btn btn-secondary w-100" disabled>
                        <i class="fas fa-directions"></i> Open in Google Maps
                    </button>
                <?php endif; ?>
                <?php if ($mapUrl): ?>
                    <div class="ratio ratio-16x9 mt-3">
                        <iframe
                            title="Service Address Map"
                            src="<?php echo htmlspecialchars('https://www.google.com/maps?q=' . rawurlencode($address) . '&output=embed'); ?>"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                            style="border: 0;"
                            allowfullscreen
                        ></iframe>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="card mt-3" id="client-attachments">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-paperclip"></i> Client Attachments (<?php echo count($attachments); ?>)</h5>
                <a href="<?php echo htmlspecialchars($returnUrl); ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> Back
                </a>
            </div>
            <div class="card-body">
                <?php if (empty($attachments)): ?>
                    <p class="text-muted mb-0">No files uploaded.</p>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($attachments as $file): ?>
                            <?php
                                $path = trim((string)($file['file_path'] ?? ''));
                                $mime = strtolower((string)($file['mime_type'] ?? ''));
                                $url = BASE_URL . ltrim($path, '/');
                                $isImage = strpos($mime, 'image/') === 0;
                                $isVideo = strpos($mime, 'video/') === 0;
                            ?>
                            <div class="list-group-item px-0">
                                <div class="small text-muted mb-2"><?php echo htmlspecialchars($file['original_name'] ?? 'attachment'); ?></div>
                                <?php if ($isImage): ?>
                                    <a href="<?php echo htmlspecialchars($url); ?>" target="_blank" rel="noopener noreferrer">
                                        <img src="<?php echo htmlspecialchars($url); ?>" alt="attachment" class="img-fluid rounded border">
                                    </a>
                                <?php elseif ($isVideo): ?>
                                    <video controls class="w-100 rounded border">
                                        <source src="<?php echo htmlspecialchars($url); ?>" type="<?php echo htmlspecialchars($file['mime_type'] ?? 'video/mp4'); ?>">
                                    </video>
                                <?php else: ?>
                                    <a href="<?php echo htmlspecialchars($url); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">
                                        Download file
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const servicesByCategory = <?php echo json_encode($servicesByCategory, JSON_UNESCAPED_UNICODE); ?>;
    const categorySelect = document.getElementById('service_category');
    const serviceTypeSelect = document.getElementById('service_type');
    const selectedServiceType = <?php echo json_encode((string)($_POST['service_type'] ?? ''), JSON_UNESCAPED_UNICODE); ?>;

    if (!categorySelect || !serviceTypeSelect) {
        return;
    }

    function populateServiceTypes(category, selectedValue) {
        const list = Array.isArray(servicesByCategory[category]) ? servicesByCategory[category] : [];
        serviceTypeSelect.innerHTML = '';

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = list.length > 0 ? 'Select Service Type' : 'No active services for this category';
        placeholder.selected = !selectedValue;
        placeholder.disabled = true;
        serviceTypeSelect.appendChild(placeholder);

        let hasSelected = false;
        list.forEach(function (name) {
            const opt = document.createElement('option');
            opt.value = name;
            opt.textContent = String(name || '')
                .replace(/[_-]+/g, ' ')
                .replace(/\s+/g, ' ')
                .toLowerCase()
                .replace(/\b[a-z]/g, function (ch) { return ch.toUpperCase(); });
            if (selectedValue && selectedValue === name) {
                opt.selected = true;
                hasSelected = true;
            }
            serviceTypeSelect.appendChild(opt);
        });

        // Keep legacy value visible for old records not yet in active catalog.
        if (selectedValue && !hasSelected) {
            const legacy = document.createElement('option');
            legacy.value = selectedValue;
            legacy.textContent = String(selectedValue || '')
                .replace(/[_-]+/g, ' ')
                .replace(/\s+/g, ' ')
                .toLowerCase()
                .replace(/\b[a-z]/g, function (ch) { return ch.toUpperCase(); }) + ' (Legacy)';
            legacy.selected = true;
            serviceTypeSelect.appendChild(legacy);
            hasSelected = true;
        }

        serviceTypeSelect.disabled = (list.length === 0 && !hasSelected);
    }

    populateServiceTypes(categorySelect.value, selectedServiceType);
    categorySelect.addEventListener('change', function () {
        populateServiceTypes(categorySelect.value, '');
    });
})();
</script>

<?php include '../../includes/footer.php'; ?>





