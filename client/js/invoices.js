document.addEventListener('DOMContentLoaded', async function () {
    const auth = await Utils.checkClientAuth();
    if (!auth || !auth.authenticated) return;

    if (auth.client_name) {
        const nameEl = document.getElementById('client-name');
        if (nameEl) nameEl.textContent = auth.client_name;
    }

    const data = await API.get('invoices.php');
    if (!data.success) {
        if (data.redirect) {
            window.location.href = data.redirect;
            return;
        }
        showError(data.error || 'Unable to load invoices right now.');
        return;
    }

    const list = Array.isArray(data.invoices) ? data.invoices : [];
    renderSummary(list);
    renderRows(list);
});

function renderSummary(list) {
    const totalCount = list.length;
    const totalPaid = list.reduce((sum, item) => sum + Number(item.paid_amount || 0), 0);
    const totalDue = list.reduce((sum, item) => {
        const balance = Number(item.balance ?? (Number(item.total_amount || 0) - Number(item.paid_amount || 0)));
        return sum + (balance > 0 ? balance : 0);
    }, 0);

    setText('invoice-count', totalCount);
    setText('paid-total', Utils.formatCurrency(totalPaid));
    setText('due-total', Utils.formatCurrency(totalDue));
}

function renderRows(list) {
    const rows = document.getElementById('rows');
    if (!rows) return;

    if (!list.length) {
        rows.innerHTML = '<tr><td colspan="6" class="text-muted text-center">No invoices yet.</td></tr>';
        return;
    }

    rows.innerHTML = list.map(item => {
        const paid = Number(item.paid_amount || 0);
        const total = Number(item.total_amount || 0);
        const balance = Number(item.balance ?? (total - paid));
        return `<tr>
            <td><strong>Invoice #${item.id}</strong><div class="text-muted small">${Utils.formatDate(item.invoice_date || item.created_at)}</div></td>
            <td><span class="badge ${statusBadgeClass(item.status)}">${Utils.escapeHtml(item.status || 'unpaid')}</span></td>
            <td class="text-end">${Utils.formatCurrency(total)}</td>
            <td class="text-end">${Utils.formatCurrency(paid)}</td>
            <td class="text-end">${Utils.formatCurrency(balance > 0 ? balance : 0)}</td>
            <td>${Utils.formatDate(item.due_date)}</td>
        </tr>`;
    }).join('');
}

function statusBadgeClass(status) {
    const value = String(status || '').toLowerCase();
    if (value === 'paid') return 'bg-success';
    if (value === 'partial') return 'bg-warning text-dark';
    return 'bg-danger';
}

function showError(message) {
    const errorEl = document.getElementById('invoices-error');
    if (errorEl) {
        errorEl.textContent = message;
        errorEl.classList.remove('d-none');
    }
    const rows = document.getElementById('rows');
    if (rows) {
        rows.innerHTML = '<tr><td colspan="6" class="text-muted text-center">No data available.</td></tr>';
    }
}

function setText(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = value;
}
