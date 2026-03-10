/**
 * Client Dashboard JavaScript - Pure JavaScript
 * Handles client dashboard data loading
 */

document.addEventListener('DOMContentLoaded', function() {
    // Check authentication
    Utils.checkClientAuth();

    // Load dashboard data
    API.get('dashboard.php')
        .then(data => {
            if (data.success) {
                // Update stats
                updateStat('stat-service-requests', data.stats.service_requests || 0);
                updateStat('stat-projects', data.stats.projects || 0);
                updateStat('stat-invoices', data.stats.invoices || 0);
                updateStat('stat-total-paid', Utils.formatCurrency(data.stats.total_paid || 0));
                
                // Update name
                if (data.client_name) {
                    const welcomeName = document.getElementById('welcome-name');
                    const clientName = document.getElementById('client-name');
                    if (welcomeName) welcomeName.textContent = data.client_name;
                    if (clientName) clientName.textContent = data.client_name;
                }
                
                // Update recent service requests
                const requestsContainer = document.getElementById('recent-requests');
                if (data.recent_requests && data.recent_requests.length > 0) {
                    let html = '<div class="list-group list-group-flush">';
                    data.recent_requests.forEach(req => {
                        html += `
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <div>
                                        <strong>${Utils.escapeHtml(Utils.formatServiceType(req.service_type || '') || 'N/A')}</strong>
                                        <br><small class="text-muted">${Utils.formatDate(req.created_at)}</small>
                                    </div>
                                    <span class="badge bg-${req.status === 'completed' ? 'success' : req.status === 'pending' ? 'warning' : 'info'}">${Utils.escapeHtml(req.status || 'Pending')}</span>
                                </div>
                            </div>
                        `;
                    });
                    html += '</div><a href="service_requests.html" class="btn btn-sm btn-primary mt-2">View All</a>';
                    if (requestsContainer) requestsContainer.innerHTML = html;
                } else {
                    if (requestsContainer) requestsContainer.innerHTML = '<p class="text-muted">No service requests yet.</p><a href="service_requests.html" class="btn btn-sm btn-primary">Request Service</a>';
                }
                
                // Update recent job orders
                const projectsContainer = document.getElementById('recent-projects');
                if (data.recent_projects && data.recent_projects.length > 0) {
                    let html = '<div class="list-group list-group-flush">';
                    data.recent_projects.forEach(proj => {
                        html += `
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <div>
                                        <strong>${Utils.escapeHtml(proj.name || 'N/A')}</strong>
                                        <br><small class="text-muted">${Utils.formatDate(proj.created_at)}</small>
                                    </div>
                                    <span class="badge bg-${proj.status === 'completed' ? 'success' : proj.status === 'active' ? 'primary' : 'secondary'}">${Utils.escapeHtml(proj.status || 'Active')}</span>
                                </div>
                            </div>
                        `;
                    });
                    html += '</div><a href="projects.html" class="btn btn-sm btn-primary mt-2">View All</a>';
                    if (projectsContainer) projectsContainer.innerHTML = html;
                } else {
                    if (projectsContainer) projectsContainer.innerHTML = '<p class="text-muted">No job orders yet.</p>';
                }
                
                // Update recent invoices
                const invoicesContainer = document.getElementById('recent-invoices');
                if (data.recent_invoices && data.recent_invoices.length > 0) {
                    let html = '<div class="list-group list-group-flush">';
                    data.recent_invoices.forEach(inv => {
                        const invoiceLabel = inv.invoice_number || ('Invoice #' + (inv.id || 'N/A'));
                        html += `
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <strong>${Utils.escapeHtml(invoiceLabel)}</strong>
                                        <br><small class="text-muted">${Utils.formatDate(inv.created_at)}</small>
                                    </div>
                                    <div class="text-end">
                                        <div>${Utils.formatCurrency(inv.total_amount || 0)}</div>
                                        <span class="badge bg-${inv.status === 'paid' ? 'success' : inv.status === 'partial' ? 'warning' : 'danger'}">${Utils.escapeHtml(inv.status || 'Unpaid')}</span>
                                    </div>
                                </div>
                            </div>
                        `;
                    });
                    html += '</div><a href="invoices.html" class="btn btn-sm btn-primary mt-2">View All</a>';
                    if (invoicesContainer) invoicesContainer.innerHTML = html;
                } else {
                    if (invoicesContainer) invoicesContainer.innerHTML = '<p class="text-muted">No invoices yet.</p>';
                }

                // Update reminders/notifications
                const remindersContainer = document.getElementById('recent-reminders');
                if (data.notifications && data.notifications.length > 0) {
                    let html = '<div class="list-group list-group-flush">';
                    data.notifications.forEach(item => {
                        html += `
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <strong>${Utils.escapeHtml(item.title || 'Reminder')}</strong>
                                        <div>${Utils.escapeHtml(item.message || '')}</div>
                                    </div>
                                    <small class="text-muted text-nowrap">${Utils.formatDate(item.created_at)}</small>
                                </div>
                            </div>
                        `;
                    });
                    html += '</div>';
                    if (remindersContainer) remindersContainer.innerHTML = html;
                } else {
                    if (remindersContainer) remindersContainer.innerHTML = '<p class="text-muted mb-0">No reminders right now.</p>';
                }
            } else if (data.redirect) {
                window.location.href = data.redirect;
            }
        })
        .catch(error => {
            console.error('Error loading dashboard:', error);
            const requestsContainer = document.getElementById('recent-requests');
            const projectsContainer = document.getElementById('recent-projects');
            const invoicesContainer = document.getElementById('recent-invoices');
            const remindersContainer = document.getElementById('recent-reminders');
            if (requestsContainer) requestsContainer.innerHTML = '<p class="text-danger mb-0">Unable to load dashboard data right now.</p>';
            if (projectsContainer) projectsContainer.innerHTML = '<p class="text-danger mb-0">Unable to load dashboard data right now.</p>';
            if (invoicesContainer) invoicesContainer.innerHTML = '<p class="text-danger mb-0">Unable to load dashboard data right now.</p>';
            if (remindersContainer) remindersContainer.innerHTML = '<p class="text-danger mb-0">Unable to load reminders right now.</p>';
        });
});

/**
 * Update stat value
 */
function updateStat(id, value) {
    const element = document.getElementById(id);
    if (element) {
        element.textContent = value;
    }
}
