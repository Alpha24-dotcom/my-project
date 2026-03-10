<?php
require_once '../../config/config.php';
requireLogin();

$db = (new Database())->getConnection();

$id = $_GET['id'] ?? 0;
$errors = [];

// Get client
$stmt = $db->prepare("SELECT * FROM clients WHERE id = ?");
$stmt->execute([$id]);
$client = $stmt->fetch();

if (!$client) {
    $_SESSION['error_message'] = 'Client not found';
    header('Location: ' . moduleUrl('clients', 'list'));
    exit();
}

// Handle POST - MUST be before header include
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check if this is a manual verification request
    if (isset($_POST['verify_phone'])) {
        $stmt = $db->prepare("UPDATE clients SET phone_verified = 1 WHERE id = ?");
        if ($stmt->execute([$id])) {
            logAudit('update', "Manually verified phone for client: " . $client['name'], 'clients', $id);
            $_SESSION['success_message'] = 'Client phone verified successfully';
            header('Location: ' . moduleUrl('clients', 'edit', $id));
            exit();
        }
    }
    
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    
    if (empty($name)) {
        $errors[] = 'Name is required';
    }
    
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email format';
    }
    
    if (empty($errors)) {
        $stmt = $db->prepare("
            UPDATE clients 
            SET name = ?, email = ?, phone = ?, address = ?, notes = ?, updated_at = NOW()
            WHERE id = ?
        ");
        
        if ($stmt->execute([$name, $email ?: null, $phone ?: null, $address ?: null, $notes ?: null, $id])) {
            logAudit('update', "Updated client: $name", 'clients', $id);
            $_SESSION['success_message'] = 'Client updated successfully';
            header('Location: ' . moduleUrl('clients', 'list'));
            exit();
        } else {
            $errors[] = 'Failed to update client';
        }
    }
}

// Refresh client data after potential updates
$stmt = $db->prepare("SELECT * FROM clients WHERE id = ?");
$stmt->execute([$id]);
$client = $stmt->fetch();

// Pre-fill form with existing data
$_POST = $client;

$page_title = 'Edit Client';
include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Edit Client</h5>
            </div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo htmlspecialchars($error); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($client['phone']) && !empty($client['phone'])): ?>
                    <div class="alert alert-info mb-3">
                        <strong>Phone Verification Status:</strong>
                        <?php if ($client['phone_verified'] ?? 0): ?>
                            <span class="badge bg-success"><i class="fas fa-check-circle"></i> Verified</span>
                        <?php else: ?>
                            <span class="badge bg-warning"><i class="fas fa-exclamation-circle"></i> Not Verified</span>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="verify_phone" value="1">
                                <button type="submit" class="btn btn-sm btn-success ms-2" onclick="return confirm('Manually verify this client\'s phone number?')">
                                    <i class="fas fa-check"></i> Verify Phone Manually
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="mb-3">
                        <label for="name" class="form-label">Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="name" name="name" required value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>">
                    </div>
                    
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                    </div>
                    
                    <div class="mb-3">
                        <label for="phone" class="form-label">Phone</label>
                        <input type="tel" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                    </div>
                    
                    <div class="mb-3">
                        <label for="address" class="form-label">Address</label>
                        <textarea class="form-control" id="address" name="address" rows="3"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="mb-3">
                        <label for="notes" class="form-label">Notes</label>
                        <textarea class="form-control" id="notes" name="notes" rows="3"><?php echo htmlspecialchars($_POST['notes'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Client
                        </button>
                        <a href="<?php echo moduleUrl('clients', 'list'); ?>" class="btn btn-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

