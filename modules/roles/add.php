<?php
require_once '../../config/config.php';
requireRoles([1]); // Admin-only master file

require_once __DIR__ . '/_schema.php';

$db = (new Database())->getConnection();
ensureRolesSchema($db);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role_name = trim($_POST['role_name'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($role_name === '') {
        $errors['role_name'] = 'Role name is required.';
    } elseif (mb_strlen($role_name) > 50) {
        $errors['role_name'] = 'Role name must not exceed 50 characters.';
    }

    // No duplicate role names (unique constraint also exists at DB level)
    if (empty($errors)) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM roles WHERE LOWER(role_name) = LOWER(?)");
        $stmt->execute([$role_name]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors['role_name'] = 'A role with this name already exists.';
        }
    }

    if (empty($errors)) {
        $stmt = $db->prepare("INSERT INTO roles (role_name, is_active) VALUES (?, ?)");
        $stmt->execute([$role_name, $is_active]);

        $newId = (int) $db->lastInsertId();
        logAudit('create', "Created role ID: $newId", 'roles', $newId);
        $_SESSION['success_message'] = 'Role created successfully.';

        header('Location: list.php');
        exit();
    }
}

$page_title = 'Add Staff/Inspector';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Add Staff/Inspector</h1>
    <a href="list.php" class="btn btn-secondary">
        <i class="fas fa-arrow-left"></i> Back to Roles
    </a>
</div>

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
                    <?php echo (!isset($_POST['is_active']) || $_POST['is_active']) ? 'checked' : ''; ?>
                >
                <label class="form-check-label" for="is_active">Active</label>
            </div>

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save"></i> Save Role
            </button>
        </form>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>


