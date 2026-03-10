document.addEventListener('DOMContentLoaded', async function () {
    const auth = await Utils.checkClientAuth();
    if (!auth || !auth.authenticated) return;

    if (auth.client_name) {
        const nameEl = document.getElementById('client-name');
        if (nameEl) nameEl.textContent = auth.client_name;
    }

    const data = await API.get('projects.php');
    if (!data.success) {
        if (data.redirect) {
            window.location.href = data.redirect;
            return;
        }
        showError(data.error || 'Unable to load job orders right now.');
        return;
    }

    const list = Array.isArray(data.projects) ? data.projects : [];
    renderSummary(list);
    renderRows(list);
});

function renderSummary(list) {
    const totalCount = list.length;
    const activeCount = list.filter(item => String(item.status || '').toLowerCase() === 'active').length;
    const completedCount = list.filter(item => String(item.status || '').toLowerCase() === 'completed').length;

    setText('project-count', totalCount);
    setText('active-count', activeCount);
    setText('completed-count', completedCount);
}

function renderRows(list) {
    const rows = document.getElementById('rows');
    if (!rows) return;

    if (!list.length) {
        rows.innerHTML = '<tr><td colspan="7" class="text-muted text-center">No job orders yet.</td></tr>';
        return;
    }

    rows.innerHTML = list.map(item => {
        const projectName = item.name || item.project_name || 'N/A';
        const laborHours = Number(item.labor_hours || 0);
        const laborCost = Number(item.labor_cost || 0);
        return `<tr>
            <td><strong>${Utils.escapeHtml(projectName)}</strong><div class="text-muted small">#${item.id}</div></td>
            <td><span class="badge ${statusBadgeClass(item.status)}">${Utils.escapeHtml(item.status || 'active')}</span></td>
            <td>${Utils.formatDate(item.start_date || item.estimated_start_date || item.actual_start_date)}</td>
            <td>${Utils.formatDate(item.end_date || item.estimated_end_date || item.actual_completion_date)}</td>
            <td class="text-end">${laborHours.toFixed(2)}</td>
            <td class="text-end">${Utils.formatCurrency(laborCost)}</td>
            <td>${Utils.formatDate(item.updated_at || item.created_at)}</td>
        </tr>`;
    }).join('');
}

function statusBadgeClass(status) {
    const value = String(status || '').toLowerCase();
    if (value === 'completed') return 'bg-success';
    if (value === 'on_hold') return 'bg-warning text-dark';
    if (value === 'cancelled') return 'bg-danger';
    return 'bg-primary';
}

function showError(message) {
    const errorEl = document.getElementById('projects-error');
    if (errorEl) {
        errorEl.textContent = message;
        errorEl.classList.remove('d-none');
    }
    const rows = document.getElementById('rows');
    if (rows) {
        rows.innerHTML = '<tr><td colspan="7" class="text-muted text-center">No data available.</td></tr>';
    }
}

function setText(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = value;
}
