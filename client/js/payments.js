document.addEventListener('DOMContentLoaded', async function () {
    const auth = await Utils.checkClientAuth();
    if (!auth || !auth.authenticated) return;

    if (auth.client_name) {
        const nameEl = document.getElementById('client-name');
        if (nameEl) nameEl.textContent = auth.client_name;
    }

    const data = await API.get('payments.php');
    if (!data.success) {
        if (data.redirect) {
            window.location.href = data.redirect;
            return;
        }
        showError(data.error || 'Unable to load payments right now.');
        return;
    }

    const list = Array.isArray(data.payments) ? data.payments : [];
    renderSummary(list);
    renderRows(list);
});

function renderSummary(list) {
    const totalCount = list.length;
    const completedTotal = list
        .filter(item => String(item.status || '').toLowerCase() === 'completed')
        .reduce((sum, item) => sum + Number(item.amount || 0), 0);
    const pendingTotal = list
        .filter(item => String(item.status || '').toLowerCase() === 'pending')
        .reduce((sum, item) => sum + Number(item.amount || 0), 0);

    setText('payment-count', totalCount);
    setText('completed-total', Utils.formatCurrency(completedTotal));
    setText('pending-total', Utils.formatCurrency(pendingTotal));
}

function renderRows(list) {
    const rows = document.getElementById('rows');
    if (!rows) return;

    if (!list.length) {
        rows.innerHTML = '<tr><td colspan="6" class="text-muted text-center">No payments yet.</td></tr>';
        return;
    }

    rows.innerHTML = list.map(item => {
        const invoiceLabel = item.invoice_id ? ('Invoice #' + item.invoice_id) : 'N/A';
        const method = String(item.payment_method || 'cash').replace('_', ' ');
        return `<tr>
            <td><strong>Payment #${item.id}</strong></td>
            <td>${Utils.escapeHtml(invoiceLabel)}</td>
            <td>${Utils.escapeHtml(capitalizeWords(method))}</td>
            <td class="text-end">${Utils.formatCurrency(item.amount || 0)}</td>
            <td>${Utils.formatDate(item.payment_date || item.created_at)}</td>
            <td><span class="badge ${statusBadgeClass(item.status)}">${Utils.escapeHtml(item.status || 'completed')}</span></td>
        </tr>`;
    }).join('');
}

function capitalizeWords(value) {
    return String(value || '').replace(/\b\w/g, s => s.toUpperCase());
}

function statusBadgeClass(status) {
    const value = String(status || '').toLowerCase();
    if (value === 'completed') return 'bg-success';
    if (value === 'failed') return 'bg-danger';
    return 'bg-warning text-dark';
}

function showError(message) {
    const errorEl = document.getElementById('payments-error');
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
