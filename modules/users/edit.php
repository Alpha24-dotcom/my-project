<?php
require_once '../../config/config.php';
requireRoles([1]);
require_once '../../modules/users/_schema.php';

$page_title = 'Edit User';

$db = (new Database())->getConnection();
ensureUsersAvailabilitySchema($db);
$id = $_GET['id'] ?? 0;

$stmt = $db->prepare("SELECT id, username, full_name, email, status, availability, role_id, contact_number, address FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();

if (!$user) {
    $_SESSION['error_message'] = 'User not found';
    header('Location: list.php');
    exit();
}

$errors = [];
function normalizeValue(?string $value): string {
    return trim((string) $value);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = normalizeValue($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $full_name = normalizeValue($_POST['full_name'] ?? '');
    $email = normalizeValue($_POST['email'] ?? '');
    $contact_number = normalizeValue($_POST['contact_number'] ?? '');
    $address = normalizeValue($_POST['address'] ?? '');
    $role_id = isset($_POST['role_id']) ? (int)$_POST['role_id'] : 0;
    $status = $_POST['status'] ?? 'active';
    $availability = $_POST['availability'] ?? 'available';

    $allowedRolesStmt = $db->query("SELECT role_id, role_name FROM roles WHERE is_active = 1 AND LOWER(role_name) IN ('hr','inspector') ORDER BY role_name ASC");
    $allowedRoles = $allowedRolesStmt->fetchAll();
    $allowedRoleIds = array_map(static fn($r) => (int)$r['role_id'], $allowedRoles);

    if ($username === '') {
        $errors[] = 'Username is required.';
    } elseif (mb_strlen($username) > 50) {
        $errors[] = 'Username must not exceed 50 characters.';
    }

    if ($password !== '' && mb_strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }

    if ($full_name === '') {
        $errors[] = 'Full name is required.';
    } elseif ($full_name !== '' && mb_strlen($full_name) > 100) {
        $errors[] = 'Full name must not exceed 100 characters.';
    }

    if ($email !== '') {
        if (mb_strlen($email) > 100) {
            $errors[] = 'Email must not exceed 100 characters.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Invalid email format.';
        }
    }

    if (!in_array($status, ['active', 'inactive', 'archived'], true)) {
        $status = 'active';
    }

    if (!in_array($availability, ['available', 'busy', 'unavailable'], true)) {
        $availability = 'available';
    }

    if ($role_id <= 0 || !in_array($role_id, $allowedRoleIds, true)) {
        $errors[] = 'Please select a valid role (HR or Inspector).';
    }

    if ($contact_number === '') {
        $errors[] = 'Contact number is required.';
    } elseif (mb_strlen($contact_number) > 30) {
        $errors[] = 'Contact number must not exceed 30 characters.';
    }

    if ($address === '') {
        $errors[] = 'Address is required.';
    } elseif (mb_strlen($address) > 255) {
        $errors[] = 'Address must not exceed 255 characters.';
    }

    $stmt = $db->prepare("SELECT id FROM users WHERE LOWER(username) = LOWER(?) AND id != ?");
    $stmt->execute([$username, $id]);
    if ($stmt->fetch()) {
        $errors[] = 'Username already exists.';
    }

    if ($email !== '') {
        $stmt = $db->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id != ?");
        $stmt->execute([$email, $id]);
        if ($stmt->fetch()) {
            $errors[] = 'Email already exists.';
        }
    }
    
    if (empty($errors)) {
        if (!empty($password)) {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET username = ?, password = ?, full_name = ?, email = ?, status = ?, availability = ?, role_id = ?, contact_number = ?, address = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$username, $hashed_password, $full_name, $email ?: null, $status, $availability, $role_id, $contact_number, $address, $id]);
        } else {
            $stmt = $db->prepare("UPDATE users SET username = ?, full_name = ?, email = ?, status = ?, availability = ?, role_id = ?, contact_number = ?, address = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$username, $full_name, $email ?: null, $status, $availability, $role_id, $contact_number, $address, $id]);
        }
        
        logAudit('update', "Updated user: $username", 'users', $id);
        $_SESSION['success_message'] = 'User updated successfully';
        header('Location: list.php');
        exit();
    }
} else {
    $_POST = $user;
    $allowedRolesStmt = $db->query("SELECT role_id, role_name FROM roles WHERE is_active = 1 AND LOWER(role_name) IN ('hr','inspector') ORDER BY role_name ASC");
    $allowedRoles = $allowedRolesStmt->fetchAll();
}

include '../../includes/header.php';
?>

<div class="row">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Edit User</h5></div>
            <div class="card-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?php echo htmlspecialchars($e); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Role <span class="text-danger">*</span></label>
                        <select name="role_id" class="form-select" required>
                            <option value="">Select Role</option>
                            <?php foreach ($allowedRoles as $r): ?>
                                <option value="<?php echo (int)$r['role_id']; ?>" <?php echo ((int)($_POST['role_id'] ?? 0) === (int)$r['role_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($r['role_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Only HR and Inspector roles are allowed.</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Username <span class="text-danger">*</span></label>
                        <input type="text" name="username" class="form-control" maxlength="50" required value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                        <small class="text-muted">Maximum 50 characters. Must be unique.</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" minlength="6" placeholder="Leave blank to keep current password">
                        <small class="text-muted">Minimum 6 characters. Leave blank to keep current password.</small>
                    </div>
                    <?php if ($id != getCurrentUserId()): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> 
                        <strong>Admin Note:</strong> You can reset this user's password by entering a new password above. 
                        The user will need to use the new password on their next login.
                    </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="full_name" class="form-control" maxlength="100" required value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" maxlength="100" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Contact Number <span class="text-danger">*</span></label>
                        <input type="text" name="contact_number" class="form-control" maxlength="30" required value="<?php echo htmlspecialchars($_POST['contact_number'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Address <span class="text-danger">*</span></label>
                        <textarea name="address" class="form-control" rows="3" maxlength="255" required><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="active" <?php echo (($_POST['status'] ?? '') === 'active') ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo (($_POST['status'] ?? '') === 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                            <option value="archived" <?php echo (($_POST['status'] ?? '') === 'archived') ? 'selected' : ''; ?>>Archived</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Availability</label>
                        <select name="availability" class="form-select">
                            <option value="available" <?php echo (($_POST['availability'] ?? 'available') === 'available') ? 'selected' : ''; ?>>Available</option>
                            <option value="busy" <?php echo (($_POST['availability'] ?? '') === 'busy') ? 'selected' : ''; ?>>Busy</option>
                            <option value="unavailable" <?php echo (($_POST['availability'] ?? '') === 'unavailable') ? 'selected' : ''; ?>>Unavailable</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update</button>
                    <a href="list.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>
