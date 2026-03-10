document.addEventListener('DOMContentLoaded', async function () {
    const auth = await Utils.checkClientAuth();
    if (!auth || !auth.authenticated) return;

    if (auth.client_name) {
        const nameEl = document.getElementById('client-name');
        if (nameEl) nameEl.textContent = auth.client_name;
    }

    const data = await API.get('quotations.php');
    if (!data.success) {
        if (data.redirect) {
            window.location.href = data.redirect;
            return;
        }
        showError(data.error || 'Unable to load quotations right now.');
        return;
    }

    const list = Array.isArray(data.quotations) ? data.quotations : [];
    renderSummary(list);
    renderRows(list);
});

function renderSummary(list) {
    const totalCount = list.length;
    const approvedCount = list.filter(item => String(item.status || '').toLowerCase() === 'approved').length;
    const totalAmount = list.reduce((sum, item) => sum + Number(item.total_amount || 0), 0);

    setText('quote-count', totalCount);
    setText('approved-count', approvedCount);
    setText('quoted-total', Utils.formatCurrency(totalAmount));
}

function renderRows(list) {
    const rows = document.getElementById('rows');
    if (!rows) return;

    if (!list.length) {
        rows.innerHTML = '<tr><td colspan="5" class="text-muted text-center">No forwarded quotations yet.</td></tr>';
        return;
    }

    rows.innerHTML = list.map(item => {
        const projectName = item.project_name || item.legacy_project_name || 'N/A';
        return `<tr>
            <td><strong>#${item.id}</strong></td>
            <td>${Utils.escapeHtml(projectName)}</td>
            <td><span class="badge ${statusBadgeClass(item.status)}">${Utils.escapeHtml(item.status || 'pending')}</span></td>
            <td class="text-end">${Utils.formatCurrency(item.total_amount || 0)}</td>
            <td>${Utils.formatDateTime(item.created_at)}</td>
        </tr>`;
    }).join('');
}

function statusBadgeClass(status) {
    const value = String(status || '').toLowerCase();
    if (value === 'approved') return 'bg-success';
    if (value === 'rejected') return 'bg-danger';
    return 'bg-warning text-dark';
}

function showError(message) {
    const errorEl = document.getElementById('quotations-error');
    if (errorEl) {
        errorEl.textContent = message;
        errorEl.classList.remove('d-none');
    }
    const rows = document.getElementById('rows');
    if (rows) {
        rows.innerHTML = '<tr><td colspan="5" class="text-muted text-center">No data available.</td></tr>';
    }
}

function setText(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = value;
}
