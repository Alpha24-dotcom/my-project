<?php
require_once '../../config/config.php';
requireLogin();

$db = (new Database())->getConnection();
ensureArchiveSchema($db);
ensureTableArchivable($db, 'clients');

// Handle archive
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $res = archiveRecord($db, 'clients', $id, 'id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Customer archived successfully'
        : ($res['error'] ?? 'Failed to archive customer.');
    header('Location: list.php');
    exit();
}

if (isset($_GET['restore']) && is_numeric($_GET['restore'])) {
    $id = (int)$_GET['restore'];
    $res = restoreArchivedRecord($db, 'clients', $id, 'id');
    $_SESSION[$res['success'] ? 'success_message' : 'error_message'] = $res['success']
        ? 'Customer restored successfully'
        : ($res['error'] ?? 'Failed to restore customer.');
    header('Location: list.php?view=archived');
    exit();
}

$page_title = 'Customers';
include '../../includes/header.php';

// Get all clients
$search = trim((string)($_GET['search'] ?? ''));
$view = (($_GET['view'] ?? 'active') === 'archived') ? 'archived' : 'active';
$portal = trim((string)($_GET['portal'] ?? ''));
$activeUrl = 'list.php?view=active' . ($portal !== '' ? '&portal=' . urlencode($portal) : '');
$archivedUrl = 'list.php?view=archived' . ($portal !== '' ? '&portal=' . urlencode($portal) : '');
$isArchived = $view === 'archived' ? 1 : 0;
$query = "SELECT * FROM clients WHERE COALESCE(is_archived, 0) = ?";
$params = [$isArchived];

// Search is applied client-side for instant filtering without page reload.

$query .= " ORDER BY created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute($params);
$clients = $stmt->fetchAll();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1>Customers</h1>
    <div class="btn-group">
        <a href="<?php echo htmlspecialchars($activeUrl); ?>" class="btn btn-sm <?php echo $view === 'active' ? 'btn-primary' : 'btn-outline-primary'; ?>">Active</a>
        <a href="<?php echo htmlspecialchars($archivedUrl); ?>" class="btn btn-sm <?php echo $view === 'archived' ? 'btn-primary' : 'btn-outline-primary'; ?>">Archived</a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form id="clients-filter-form" method="GET" class="mb-3">
            <input type="hidden" name="view" value="<?php echo htmlspecialchars($view); ?>">
            <?php if ($portal !== ''): ?>
                <input type="hidden" name="portal" value="<?php echo htmlspecialchars($portal); ?>">
            <?php endif; ?>
            <div class="row">
                <div class="col-md-6">
                    <div class="position-relative">
                        <input id="clients-search-input" type="text" name="search" class="form-control pe-5" placeholder="Search by name, email, or phone..." value="<?php echo htmlspecialchars($search); ?>">
                        <button id="clients-search-clear" type="button" class="btn p-0 border-0 bg-transparent text-secondary position-absolute top-50 end-0 translate-middle-y me-3 d-none" aria-label="Clear search">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Address</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($clients)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted">No customers found</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($clients as $client): ?>
                            <tr>
                                <td><?php echo $client['id']; ?></td>
                                <td><?php echo htmlspecialchars($client['name']); ?></td>
                                <td><?php echo htmlspecialchars($client['email'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($client['phone'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($client['address'] ?? 'N/A'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($client['created_at'])); ?></td>
                                <td>
                                    <a href="view.php?id=<?php echo $client['id']; ?>" class="btn btn-sm btn-info">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="edit.php?id=<?php echo $client['id']; ?>" class="btn btn-sm btn-warning">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($view === 'archived'): ?>
                                        <a href="?restore=<?php echo $client['id']; ?>" class="btn btn-sm btn-success" title="Restore"><i class="fas fa-undo"></i></a>
                                    <?php else: ?>
                                        <a href="?delete=<?php echo $client['id']; ?>" class="btn btn-sm btn-danger delete-confirm" title="Archive"><i class="fas fa-archive"></i></a>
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
    const form = document.getElementById('clients-filter-form');
    const searchInput = document.getElementById('clients-search-input');
    const clearSearchBtn = document.getElementById('clients-search-clear');
    const tableBody = document.querySelector('.table tbody');
    const dataRows = tableBody
        ? Array.from(tableBody.querySelectorAll('tr')).filter(function (row) {
            return !row.querySelector('td[colspan]');
        })
        : [];
    let noMatchRow = null;

    if (!searchInput || !tableBody || dataRows.length === 0) {
        return;
    }

    const syncClearButton = function () {
        if (!clearSearchBtn) {
            return;
        }
        clearSearchBtn.classList.toggle('d-none', searchInput.value.trim() === '');
    };

    const applyClientSearch = function () {
        const term = searchInput.value.trim().toLowerCase();
        let visibleCount = 0;

        dataRows.forEach(function (row) {
            const name = (row.children[1] && row.children[1].textContent ? row.children[1].textContent : '').toLowerCase();
            const email = (row.children[2] && row.children[2].textContent ? row.children[2].textContent : '').toLowerCase();
            const emailLocal = email.split('@')[0] || '';
            const phone = (row.children[3] && row.children[3].textContent ? row.children[3].textContent : '').toLowerCase();
            const nameWords = name.split(/\s+/).filter(Boolean);
            const startsWithMatch =
                name.startsWith(term) ||
                emailLocal.startsWith(term) ||
                phone.startsWith(term) ||
                nameWords.some(function (word) { return word.startsWith(term); });
            const broadContainsMatch =
                term.length >= 3 &&
                (name.includes(term) || emailLocal.includes(term) || phone.includes(term));
            const matches = term === '' || startsWithMatch || broadContainsMatch;

            row.style.display = matches ? '' : 'none';
            if (matches) {
                visibleCount += 1;
            }
        });

        if (!noMatchRow) {
            noMatchRow = document.createElement('tr');
            noMatchRow.innerHTML = '<td colspan="7" class="text-center text-muted">No customers match your search</td>';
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

    if (form) {
        searchInput.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
            }
        });
    }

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
});
</script>
