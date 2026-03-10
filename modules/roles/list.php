<?php
require_once '../../config/config.php';
requireRoles([1]); // Admin-only master file

require_once __DIR__ . '/_schema.php';

$db = (new Database())->getConnection();
ensureRolesSchema($db);

// Activate/deactivate handlers (soft delete)
if (isset($_GET['deactivate']) && is_numeric($_GET['deactivate'])) {
    $id = (int) $_GET['deactivate'];
    if ($id === 1) {
        $_SESSION['error_message'] = 'Admin role cannot be deactivated.';
    } else {
        $stmt = $db->prepare("UPDATE roles SET is_active = 0 WHERE role_id = ?");
        $stmt->execute([$id]);
        logAudit('update', "Deactivated role ID: $id", 'roles', $id);
        $_SESSION['success_message'] = 'Role deactivated successfully.';
    }
    header('Location: list.php');
    exit();
}

if (isset($_GET['activate']) && is_numeric($_GET['activate'])) {
    $id = (int) $_GET['activate'];
    $stmt = $db->prepare("UPDATE roles SET is_active = 1 WHERE role_id = ?");
    $stmt->execute([$id]);
    logAudit('update', "Activated role ID: $id", 'roles', $id);
    $_SESSION['success_message'] = 'Role activated successfully.';
    header('Location: list.php');
    exit();
}

$search = trim((string)($_GET['search'] ?? ''));
$status = strtolower(trim((string)($_GET['status'] ?? 'all')));
$allowedStatuses = ['all', 'active', 'inactive'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'all';
}

$where = [];
$params = [];

// Hide Admin role from records list (show only staff/employee roles)
$where[] = 'role_id <> 1';
$where[] = "LOWER(role_name) <> 'manager'";
$where[] = "LOWER(role_name) <> 'admin'";

if ($status === 'active') {
    $where[] = 'is_active = 1';
} elseif ($status === 'inactive') {
    $where[] = 'is_active = 0';
}

// Search is applied client-side for instant filtering without page reload.

$query = "SELECT role_id, role_name, is_active, created_at, updated_at FROM roles";
if (!empty($where)) {
    $query .= ' WHERE ' . implode(' AND ', $where);
}
$query .= ' ORDER BY is_active DESC, role_id ASC';

$stmt = $db->prepare($query);
$stmt->execute($params);
$roles = $stmt->fetchAll();

$page_title = 'Roles';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Roles</h1>
    <a href="add.php" class="btn btn-primary">
        <i class="fas fa-user-plus"></i> Add Staff/Inspector
    </a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form id="roles-filter-form" method="GET" class="row g-2">
            <div class="col-md-6">
                <div class="position-relative">
                    <input id="roles-search-input" type="text" name="search" class="form-control pe-5" placeholder="Search role name..." value="<?php echo htmlspecialchars($search); ?>">
                    <button id="roles-search-clear" type="button" class="btn p-0 border-0 bg-transparent text-secondary position-absolute top-50 end-0 translate-middle-y me-3 d-none" aria-label="Clear search">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
            <div class="col-md-6">
                <select id="roles-status-filter" name="status" class="form-select">
                    <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All</option>
                    <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo $status === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                </select>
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
                        <th>Role Name</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th>Updated</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($roles)): ?>
                        <tr><td colspan="6" class="text-center text-muted">No roles found</td></tr>
                    <?php else: ?>
                        <?php foreach ($roles as $idx => $role): ?>
                            <tr>
                                <td><?php echo (int)($idx + 1); ?></td>
                                <td><?php echo htmlspecialchars($role['role_name']); ?></td>
                                <td>
                                    <?php if ((int)$role['is_active'] === 1): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo !empty($role['created_at']) ? date('M d, Y', strtotime($role['created_at'])) : '-'; ?></td>
                                <td><?php echo !empty($role['updated_at']) ? date('M d, Y', strtotime($role['updated_at'])) : '-'; ?></td>
                                <td>
                                    <a href="edit.php?id=<?php echo (int) $role['role_id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ((int)$role['role_id'] !== 1): ?>
                                        <?php if ((int)$role['is_active'] === 1): ?>
                                            <a href="?deactivate=<?php echo (int) $role['role_id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Deactivate">
                                                <i class="fas fa-ban"></i>
                                            </a>
                                        <?php else: ?>
                                            <a href="?activate=<?php echo (int) $role['role_id']; ?>" class="btn btn-sm btn-success" title="Activate">
                                                <i class="fas fa-check"></i>
                                            </a>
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

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('roles-filter-form');
    const searchInput = document.getElementById('roles-search-input');
    const clearSearchBtn = document.getElementById('roles-search-clear');
    const statusFilter = document.getElementById('roles-status-filter');
    const tableBody = document.querySelector('.table tbody');
    const dataRows = tableBody
        ? Array.from(tableBody.querySelectorAll('tr')).filter(function (row) {
            return !row.querySelector('td[colspan]');
        })
        : [];
    let noMatchRow = null;

    if (!form || !searchInput || !tableBody || dataRows.length === 0) {
        return;
    }

    const syncClearButton = function () {
        if (!clearSearchBtn) {
            return;
        }
        clearSearchBtn.classList.toggle('d-none', searchInput.value.trim() === '');
    };

    const applyRoleSearch = function () {
        const term = searchInput.value.trim().toLowerCase();
        let visibleCount = 0;

        dataRows.forEach(function (row) {
            const roleName = (row.children[1] && row.children[1].textContent ? row.children[1].textContent : '').toLowerCase();
            const roleWords = roleName.split(/\s+/).filter(Boolean);
            const startsWithMatch =
                roleName.startsWith(term) ||
                roleWords.some(function (word) { return word.startsWith(term); });
            const broadContainsMatch = term.length >= 3 && roleName.includes(term);
            const matches = term === '' || startsWithMatch || broadContainsMatch;

            row.style.display = matches ? '' : 'none';
            if (matches) {
                visibleCount += 1;
            }
        });

        if (!noMatchRow) {
            noMatchRow = document.createElement('tr');
            noMatchRow.innerHTML = '<td colspan="6" class="text-center text-muted">No roles match your search</td>';
        }

        if (visibleCount === 0 && term !== '') {
            if (!noMatchRow.isConnected) {
                tableBody.appendChild(noMatchRow);
            }
        } else if (noMatchRow.isConnected) {
            noMatchRow.remove();
        }
    };

    searchInput.addEventListener('input', function () {
        applyRoleSearch();
        syncClearButton();
    });

    searchInput.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    });

    if (clearSearchBtn) {
        clearSearchBtn.addEventListener('click', function () {
            searchInput.value = '';
            applyRoleSearch();
            syncClearButton();
            searchInput.focus();
        });
    }

    if (statusFilter) {
        statusFilter.addEventListener('change', function () {
            form.submit();
        });
    }

    applyRoleSearch();
    syncClearButton();
});
</script>


