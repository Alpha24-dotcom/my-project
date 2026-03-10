<?php
require_once '../../config/config.php';
requireRoles([1]);
require_once '../../modules/services/_schema.php';

$db = (new Database())->getConnection();
ensureServicesSchema($db);

function formatServiceDurationFromMinutes(int $minutes): string {
    $minutes = max(1, $minutes);
    $year = 365 * 24 * 60;
    $month = 30 * 24 * 60;
    $week = 7 * 24 * 60;

    if ($minutes % $year === 0) {
        $value = (int)($minutes / $year);
        return $value . ' ' . ($value === 1 ? 'Year' : 'Years');
    }
    if ($minutes % $month === 0) {
        $value = (int)($minutes / $month);
        return $value . ' ' . ($value === 1 ? 'Month' : 'Months');
    }
    if ($minutes % $week === 0) {
        $value = (int)($minutes / $week);
        return $value . ' ' . ($value === 1 ? 'Week' : 'Weeks');
    }

    $value = (int)ceil($minutes / $week);
    return $value . ' ' . ($value === 1 ? 'Week' : 'Weeks');
}

// Soft delete handler - set is_active = 0 instead of deleting
if (isset($_GET['deactivate']) && is_numeric($_GET['deactivate'])) {
    $id = (int) $_GET['deactivate'];

    $stmt = $db->prepare("UPDATE services SET is_active = 0, updated_at = NOW() WHERE service_id = ?");
    $stmt->execute([$id]);

    logAudit('update', "Deactivated service ID: $id", 'services', $id);
    $_SESSION['success_message'] = 'Service deactivated successfully';

    header('Location: list.php');
    exit();
}

// Optional filter/search
$search = trim((string)($_GET['search'] ?? ''));
$status = strtolower(trim((string)($_GET['status'] ?? 'all')));
$allowedStatuses = ['all', 'active', 'inactive'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'all';
}

$where = [];
$params = [];

if ($status === 'active') {
    $where[] = 'is_active = 1';
} elseif ($status === 'inactive') {
    $where[] = 'is_active = 0';
}

// Search is applied client-side for instant filtering without page reload.

$query = "SELECT service_id, name, category, base_price, default_duration_minutes, is_active, created_at, updated_at FROM services";

if (!empty($where)) {
    $query .= ' WHERE ' . implode(' AND ', $where);
}

$query .= ' ORDER BY is_active DESC, name ASC';

$stmt = $db->prepare($query);
$stmt->execute($params);
$services = $stmt->fetchAll();

$page_title = 'Services';
include '../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Services</h1>
    <a href="add.php" class="btn btn-primary">
        <i class="fas fa-plus"></i> Add Service
    </a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form id="service-filter-form" method="GET" class="row g-2">
            <div class="col-md-8">
                <div class="position-relative">
                    <input id="service-search-input" type="text" name="search" class="form-control pe-5" placeholder="Search by service name..." value="<?php echo htmlspecialchars($search); ?>">
                    <button id="service-search-clear" type="button" class="btn p-0 border-0 bg-transparent text-secondary position-absolute top-50 end-0 translate-middle-y me-3 d-none" aria-label="Clear search">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
            <div class="col-md-4">
                <select id="status-filter" name="status" class="form-select">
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
                        <th>Name</th>
                        <th>Category</th>
                        <th class="text-end">Base Price</th>
                        <th class="text-end">Default Duration</th>
                        <th>Status</th>
                        <th>Created</th>
                        <th>Updated</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($services)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted">No services found</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($services as $service): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($service['name']); ?></td>
                                <td><?php echo htmlspecialchars(ucfirst((string)$service['category'])); ?></td>
                                <td class="text-end"><?php echo number_format((float) $service['base_price'], 2); ?></td>
                                <td class="text-end"><?php echo htmlspecialchars(formatServiceDurationFromMinutes((int)$service['default_duration_minutes'])); ?></td>
                                <td>
                                    <?php if ($service['is_active']): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $service['created_at'] ? date('M d, Y', strtotime($service['created_at'])) : '-'; ?></td>
                                <td><?php echo $service['updated_at'] ? date('M d, Y', strtotime($service['updated_at'])) : '-'; ?></td>
                                <td>
                                    <a href="edit.php?id=<?php echo (int) $service['service_id']; ?>" class="btn btn-sm btn-warning" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($service['is_active']): ?>
                                        <a href="?deactivate=<?php echo (int) $service['service_id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Deactivate">
                                            <i class="fas fa-ban"></i>
                                        </a>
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
    const form = document.getElementById('service-filter-form');
    const searchInput = document.getElementById('service-search-input');
    const clearSearchBtn = document.getElementById('service-search-clear');
    const statusFilter = document.getElementById('status-filter');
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
                const name = (row.children[0] && row.children[0].textContent ? row.children[0].textContent : '').toLowerCase();
                const matches = term === '' || name.includes(term);

                row.style.display = matches ? '' : 'none';
                if (matches) {
                    visibleCount += 1;
                }
            });

            if (!noMatchRow) {
                noMatchRow = document.createElement('tr');
                noMatchRow.innerHTML = '<td colspan="8" class="text-center text-muted">No services match your search</td>';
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
});
</script>


