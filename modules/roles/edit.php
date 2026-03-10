<?php
require_once '../../config/config.php';
requireRoles([1]); // Admin-only master file

require_once __DIR__ . '/_schema.php';

$db = (new Database())->getConnection();
ensureRolesSchema($db);

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    $_SESSION['error_message'] = 'Invalid role ID.';
    header('Location: list.php');
    exit();
}

$stmt = $db->prepare("SELECT role_id, role_name, is_active FROM roles WHERE role_id = ?");
$stmt->execute([$id]);
$role = $stmt->fetch();

if (!$role) {
    $_SESSION['error_message'] = 'Role not found.';
    header('Location: list.php');
    exit();
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role_name = trim($_POST['role_name'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id === 1) {
        // Admin role must remain active
        $is_active = 1;
    }

    if ($role_name === '') {
        $errors['role_name'] = 'Role name is required.';
    } elseif (mb_strlen($role_name) > 50) {
        $errors['role_name'] = 'Role name must not exceed 50 characters.';
    }

    if (empty($errors)) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM roles WHERE LOWER(role_name) = LOWER(?) AND role_id <> ?");
        $stmt->execute([$role_name, $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors['role_name'] = 'A role with this name already exists.';
        }
    }

    if (empty($errors)) {
        $stmt = $db->prepare("UPDATE roles SET role_name = ?, is_active = ? WHERE role_id = ?");
        $stmt->execute([$role_name, $is_active, $id]);

        logAudit('update', "Updated role ID: $id", 'roles', $id);
        $_SESSION['success_message'] = 'Role updated successfully.';
        header('Location: list.php');
        exit();
    }
} else {
    $_POST['role_name'] = $role['role_name'];
    $_POST['is_active'] = $role['is_active'];
}

$page_title = 'Edit Role';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Edit Role</h1>
    <a href="list.php" class="btn btn-secondary">
        <i class="fas fa-arrow-left"></i> Back to Roles
    </a>
</div>

<?php if ($id === 1): ?>
    <div class="alert alert-info">
        <strong>Note:</strong> The Admin role cannot be deactivated.
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-body">
        <form method="POST" novalidate>
            <div class="mb-3">
                <label for="role_name" class="form-label">Role Name <span class="text-danger">*</span></label>
                <input
                    type="text"
                    class="form-control <?php echo isset($errors['role_name']) ? 'is-invalid' : ''; ?>"
                    id="role_name"
                    name="role_name"
                    maxlength="50"
                    value="<?php echo htmlspecialchars($_POST['role_name'] ?? ''); ?>"
                    required
                >
                <?php if (isset($errors['role_name'])): ?>
                    <div class="invalid-feedback"><?php echo htmlspecialchars($errors['role_name']); ?></div>
                <?php else: ?>
                    <div class="form-text">Maximum 50 characters. Must be unique.</div>
                <?php endif; ?>
            </div>

            <div class="form-check mb-3">
                <input
                    class="form-check-input"
                    type="checkbox"
                    value="1"
                    id="is_active"
                    name="is_active"
                    <?php echo (!empty($_POST['is_active'])) ? 'checked' : ''; ?>
                    <?php echo ($id === 1) ? 'disabled' : ''; ?>
                >
                <label class="form-check-label" for="is_active">Active</label>
                <?php if ($id === 1): ?>
                    <input type="hidden" name="is_active" value="1">
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save"></i> Update Role
            </button>
        </form>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>


