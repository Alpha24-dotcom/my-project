<?php
require_once '../../config/config.php';
requireRoles([1]);
require_once '../../modules/users/_schema.php';

$page_title = 'Users';

$db = (new Database())->getConnection();
ensureUsersAvailabilitySchema($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'broadcast_reminder') {
    $title = trim((string)($_POST['title'] ?? ''));
    $message = trim((string)($_POST['message'] ?? ''));

    if ($title === '' || $message === '') {
        $_SESSION['error_message'] = 'Reminder title and message are required.';
    } else {
        notifyAllUsersAndClients($db, $title, $message, 'reminder');
        logAudit('create', 'Broadcast reminder sent to users and clients', 'notifications', null);
        $_SESSION['success_message'] = 'Reminder sent to all users and clients.';
    }

    header('Location: list.php');
    exit();
}

if (isset($_GET['archive']) && is_numeric($_GET['archive'])) {
    $id = $_GET['archive'];
    if ($id != getCurrentUserId()) {
        $stmt = $db->prepare("UPDATE users SET status = 'archived', updated_at = NOW() WHERE id = ?");
        $stmt->execute([$id]);
        logAudit('update', "Archived user ID: $id", 'users', $id);
        $_SESSION['success_message'] = 'User archived successfully';
    } else {
        $_SESSION['error_message'] = 'You cannot archive your own account';
    }
    header('Location: list.php');
    exit();
}

if (isset($_GET['restore']) && is_numeric($_GET['restore'])) {
    $id = $_GET['restore'];
    $stmt = $db->prepare("UPDATE users SET status = 'active', updated_at = NOW() WHERE id = ?");
    $stmt->execute([$id]);
    logAudit('update', "Restored user ID: $id", 'users', $id);
    $_SESSION['success_message'] = 'User restored successfully';
    header('Location: list.php');
    exit();
}

$search = trim((string)($_GET['search'] ?? ''));
$status = strtolower(trim((string)($_GET['status'] ?? 'all')));
$availability = strtolower(trim((string)($_GET['availability'] ?? 'all')));

$allowedStatuses = ['all', 'active', 'inactive', 'archived'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'all';
}

$allowedAvailability = ['all', 'available', 'busy', 'unavailable'];
if (!in_array($availability, $allowedAvailability, true)) {
    $availability = 'all';
}

$where = ['(u.role_id IS NULL OR u.role_id <> 1)'];
$params = [];

if ($status === 'active') {
    $where[] = "u.status = 'active'";
} elseif ($status === 'inactive') {
    $where[] = "u.status = 'inactive'";
} elseif ($status === 'archived') {
    $where[] = "u.status = 'archived'";
}

if (in_array($availability, ['available', 'busy', 'unavailable'], true)) {
    $where[] = "u.availability = ?";
    $params[] = $availability;
}

// Search is applied client-side for instant filtering without page reload.

$query = "
    SELECT
        u.id,
        u.username,
        u.full_name,
        u.email,
        u.role_id,
        CASE
            WHEN u.role_id = 3 THEN 'HR'
            WHEN u.role_id = 4 THEN 'Inspector'
            WHEN r.role_name IS NOT NULL AND TRIM(r.role_name) <> '' THEN r.role_name
            ELSE CONCAT('Role #', COALESCE(u.role_id, 0))
        END AS role_label,
        u.status,
        u.availability,
        u.created_at
    FROM users u
    LEFT JOIN roles r ON r.role_id = u.role_id
";
if (!empty($where)) {
    $query .= ' WHERE ' . implode(' AND ', $where);
}
$query .= ' ORDER BY u.status ASC, u.created_at DESC';

$stmt = $db->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll();

include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Users</h1>
    <a href="add.php" class="btn btn-primary"><i class="fas fa-user-plus"></i> Add Staff/Inspector</a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h5 class="mb-3"><i class="fas fa-bell"></i> Broadcast Reminder</h5>
        <form method="POST" class="row g-2">
            <input type="hidden" name="action" value="broadcast_reminder">
            <div class="col-md-4">
                <input type="text" name="title" class="form-control" maxlength="150" placeholder="Reminder title" required>
            </div>
            <div class="col-md-6">
                <input type="text" name="message" class="form-control" maxlength="500" placeholder="Reminder message for all users and clients" required>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-warning w-100"><i class="fas fa-paper-plane"></i> Send</button>
            </div>
        </form>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form id="users-filter-form" method="GET" class="row g-2">
            <div class="col-md-4">
                <div class="position-relative">
                    <input id="users-search-input" type="text" name="search" class="form-control pe-5" placeholder="Search by username, name, or email..." value="<?php echo htmlspecialchars($search); ?>">
                    <button id="users-search-clear" type="button" class="btn p-0 border-0 bg-transparent text-secondary position-absolute top-50 end-0 translate-middle-y me-3 d-none" aria-label="Clear search">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
            <div class="col-md-4">
                <select id="users-status-filter" name="status" class="form-select">
                    <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All</option>
                    <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo $status === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    <option value="archived" <?php echo $status === 'archived' ? 'selected' : ''; ?>>Archived</option>
                </select>
            </div>
            <div class="col-md-4">
                <select id="users-availability-filter" name="availability" class="form-select">
                    <option value="all" <?php echo $availability === 'all' ? 'selected' : ''; ?>>Any Availability</option>
                    <option value="available" <?php echo $availability === 'available' ? 'selected' : ''; ?>>Available</option>
                    <option value="busy" <?php echo $availability === 'busy' ? 'selected' : ''; ?>>Busy</option>
                    <option value="unavailable" <?php echo $availability === 'unavailable' ? 'selected' : ''; ?>>Unavailable</option>
                </select>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Username</th>
                        <th>Full Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Availability</th>
                        <th>Created</th>
                        <th class="text-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr><td colspan="9" class="text-center text-muted">No users found</td></tr>
                    <?php else: ?>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td><?php echo $u['id']; ?></td>
                                <td><?php echo htmlspecialchars($u['username']); ?></td>
                                <td><?php echo htmlspecialchars($u['full_name'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($u['email'] ?? 'N/A'); ?></td>
                                <td>
                                    <?php
                                    $roleId = (int)($u['role_id'] ?? 0);
                                    $roleLabel = trim((string)($u['role_label'] ?? ''));
                                    if ($roleLabel === '') {
                                        $roleLabel = $roleId === 3 ? 'HR' : ($roleId === 4 ? 'Inspector' : ('Role #' . $roleId));
                                    }
                                    $roleBadgeClass = 'bg-secondary';
                                    if ($roleId === 3) {
                                        $roleBadgeClass = 'bg-primary';
                                    } elseif ($roleId === 4) {
                                        $roleBadgeClass = 'bg-info text-dark';
                                    }
                                    ?>
                                    <span class="badge <?php echo $roleBadgeClass; ?>"><?php echo htmlspecialchars($roleLabel); ?></span>
                                </td>
                                <td>
                                    <?php if (($u['status'] ?? 'active') === 'archived'): ?>
                                        <span class="badge bg-secondary">Archived</span>
                                    <?php elseif (($u['status'] ?? 'active') === 'inactive'): ?>
                                        <span class="badge bg-warning text-dark">Inactive</span>
                                    <?php else: ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (($u['availability'] ?? 'available') === 'busy'): ?>
                                        <span class="badge bg-warning text-dark">Busy</span>
                                    <?php elseif (($u['availability'] ?? 'available') === 'unavailable'): ?>
                                        <span class="badge bg-danger">Unavailable</span>
                                    <?php else: ?>
                                        <span class="badge bg-success">Available</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('M d, Y', strtotime($u['created_at'])); ?></td>
                                <td class="text-nowrap">
                                    <div class="d-inline-flex align-items-center gap-1 flex-nowrap">
                                        <a href="view.php?id=<?php echo $u['id']; ?>" class="btn btn-sm btn-info" title="View"><i class="fas fa-eye"></i></a>
                                        <a href="edit.php?id=<?php echo $u['id']; ?>" class="btn btn-sm btn-warning" title="Edit"><i class="fas fa-edit"></i></a>
                                        <?php if ($u['id'] != getCurrentUserId()): ?>
                                            <?php if (($u['status'] ?? 'active') === 'archived'): ?>
                                                <a href="?restore=<?php echo $u['id']; ?>" class="btn btn-sm btn-success" title="Restore"><i class="fas fa-undo"></i></a>
                                            <?php else: ?>
                                                <a href="?archive=<?php echo $u['id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Archive"><i class="fas fa-archive"></i></a>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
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
    const form = document.getElementById('users-filter-form');
    const searchInput = document.getElementById('users-search-input');
    const clearSearchBtn = document.getElementById('users-search-clear');
    const statusFilter = document.getElementById('users-status-filter');
    const availabilityFilter = document.getElementById('users-availability-filter');
    const tableBody = document.querySelector('.table tbody');
    const dataRows = tableBody
        ? Array.from(tableBody.querySelectorAll('tr')).filter(function (row) {
            return !row.querySelector('td[colspan]');
        })
        : [];
    let noMatchRow = null;

    if (form && searchInput) {
        const syncClearButton = function () {
            if (!clearSearchBtn) {
                return;
            }
            clearSearchBtn.classList.toggle('d-none', searchInput.value.trim() === '');
        };

        const applyClientSearch = function () {
            if (!tableBody || dataRows.length === 0) {
                return;
            }

            const term = searchInput.value.trim().toLowerCase();
            let visibleCount = 0;

            dataRows.forEach(function (row) {
                const username = (row.children[1] && row.children[1].textContent ? row.children[1].textContent : '').toLowerCase();
                const fullName = (row.children[2] && row.children[2].textContent ? row.children[2].textContent : '').toLowerCase();
                const email = (row.children[3] && row.children[3].textContent ? row.children[3].textContent : '').toLowerCase();
                const role = (row.children[4] && row.children[4].textContent ? row.children[4].textContent : '').toLowerCase();
                const emailLocal = email.split('@')[0] || '';
                const fullNameWords = fullName.split(/\s+/).filter(Boolean);

                // Make 1-2 letter searches stricter to avoid matching almost every row.
                const startsWithMatch =
                    username.startsWith(term) ||
                    emailLocal.startsWith(term) ||
                    fullNameWords.some(function (word) { return word.startsWith(term); }) ||
                    role.startsWith(term);
                const broadContainsMatch =
                    term.length >= 3 &&
                    (username.includes(term) || fullName.includes(term) || emailLocal.includes(term) || role.includes(term));
                const matches = term === '' || startsWithMatch || broadContainsMatch;

                row.style.display = matches ? '' : 'none';
                if (matches) {
                    visibleCount += 1;
                }
            });

            if (!noMatchRow) {
                noMatchRow = document.createElement('tr');
                noMatchRow.innerHTML = '<td colspan="9" class="text-center text-muted">No users match your search</td>';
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
            applyClientSearch();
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
                applyClientSearch();
                syncClearButton();
                searchInput.focus();
            });
        }

        applyClientSearch();
        syncClearButton();
    }

    if (form && statusFilter) {
        statusFilter.addEventListener('change', function () {
            form.submit();
        });
    }

    if (form && availabilityFilter) {
        availabilityFilter.addEventListener('change', function () {
            form.submit();
        });
    }
});
</script>
