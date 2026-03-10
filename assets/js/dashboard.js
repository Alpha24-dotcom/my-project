/**
 * Admin Dashboard JavaScript - Pure JavaScript
 * Handles dashboard data loading and chart rendering
 */

document.addEventListener('DOMContentLoaded', function() {
    // Check authentication
    Utils.checkAdminAuth().catch(() => {
        window.location.href = 'login.html?portal=admin';
    });

    // Load dashboard data
    API.get('stats.php')
        .then(data => {
            if (data.success) {
                // Update metric cards
                updateMetric('active-projects', data.stats.active_projects || 0);
                updateMetric('total-employees', data.stats.total_employees || 0);
                updateMetric('total-customers', data.stats.total_customers || 0);
                updateMetric('monthly-revenue', '₱' + (data.stats.monthly_revenue || 0).toLocaleString());
                updateMetric('unpaid-invoices', data.stats.unpaid_invoices || 0);
                updateMetric('low-stock', data.stats.low_stock_items || 0);
                updateMetric('completed-projects', data.stats.completed_projects || 0);
                updateMetric('pending-projects', data.stats.pending_projects || 0);

                // Create project status chart
                if (data.project_status) {
                    createProjectStatusChart(data.project_status);
                }

                // Render recent activity
                if (data.recent_requests) {
                    renderRecentRequests(data.recent_requests);
                }
                if (data.recent_projects) {
                    renderRecentProjects(data.recent_projects);
                }
            } else if (data.redirect) {
                window.location.href = data.redirect;
            }
        })
        .catch(error => {
            console.error('Error loading dashboard:', error);
        });
});

/**
 * Update metric value
 */
function updateMetric(id, value) {
    const element = document.getElementById(id);
    if (element) {
        element.textContent = value;
    }
}

/**
 * Project Status Chart
 */
function createProjectStatusChart(statusData) {
    const canvas = document.getElementById('projectStatusChart');
    if (!canvas) return;
    
    const ctx = canvas.getContext('2d');
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: ['Active', 'Completed', 'Pending', 'On Hold', 'Cancelled'],
            datasets: [{
                data: [
                    statusData.active || 0,
                    statusData.completed || 0,
                    statusData.pending || 0,
                    statusData.on_hold || 0,
                    statusData.cancelled || 0
                ],
                backgroundColor: [
                    '#1976d2',
                    '#388e3c',
                    '#f9a825',
                    '#f57c00',
                    '#d32f2f'
                ],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        padding: 20,
                        font: {
                            size: 12
                        }
                    }
                }
            }
        }
    });
}

/**
 * Render recent service requests list
 */
function renderRecentRequests(requests) {
    const container = document.getElementById('recent-requests-list');
    if (!container) return;

    if (!requests.length) {
        container.innerHTML = '<p class="mb-0 text-muted">No recent service requests.</p>';
        return;
    }

    let html = '<ul class="list-unstyled mb-0">';
    requests.forEach(req => {
        const client = req.client_name || 'Client';
        const type = formatServiceType(req.service_type || 'Service');
        const status = req.status || 'pending';
        const created = req.created_at ? new Date(req.created_at).toLocaleString() : '';
        html += `
            <li class="mb-2">
                <strong>${escapeHtml(client)}</strong> - ${escapeHtml(type)}
                <span class="badge bg-secondary ms-1 text-capitalize">${escapeHtml(status)}</span><br>
                <small class="text-muted">${escapeHtml(created)}</small>
            </li>
        `;
    });
    html += '</ul>';
    container.innerHTML = html;
}

/**
 * Render recent projects list
 */
function renderRecentProjects(projects) {
    const container = document.getElementById('recent-projects-list');
    if (!container) return;

    if (!projects.length) {
        container.innerHTML = '<p class="mb-0 text-muted">No recent projects.</p>';
        return;
    }

    let html = '<ul class="list-unstyled mb-0">';
    projects.forEach(p => {
        const client = p.client_name || 'Client';
        const name = p.name || 'Project';
        const status = p.status || 'active';
        const created = p.created_at ? new Date(p.created_at).toLocaleString() : '';
        html += `
            <li class="mb-2">
                <strong>${escapeHtml(name)}</strong> for ${escapeHtml(client)}
                <span class="badge bg-secondary ms-1 text-capitalize">${escapeHtml(status)}</span><br>
                <small class="text-muted">${escapeHtml(created)}</small>
            </li>
        `;
    });
    html += '</ul>';
    container.innerHTML = html;
}

/**
 * Simple HTML escape using a temporary element
 */
function escapeHtml(text) {
    if (text === null || text === undefined) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function formatServiceType(value) {
    const raw = String(value ?? '').trim();
    if (!raw) return '';
    return raw
        .replace(/[_-]+/g, ' ')
        .replace(/\s+/g, ' ')
        .toLowerCase()
        .replace(/\b[a-z]/g, function (ch) { return ch.toUpperCase(); });
}





