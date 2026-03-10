/**
 * Admin Homepage JavaScript - Pure JavaScript
 * Handles admin homepage data loading
 */

document.addEventListener('DOMContentLoaded', function() {
    // Set current year
    const currentYearElement = document.getElementById('current-year');
    if (currentYearElement) {
        currentYearElement.textContent = new Date().getFullYear();
    }

    // Load statistics
    fetch('../api/admin/home_stats.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const statClients = document.getElementById('stat-clients');
                const statActiveProjects = document.getElementById('stat-active-projects');
                const statPendingRequests = document.getElementById('stat-pending-requests');
                const statUnpaidInvoices = document.getElementById('stat-unpaid-invoices');
                
                if (statClients) statClients.textContent = data.stats.clients.toLocaleString();
                if (statActiveProjects) statActiveProjects.textContent = data.stats.active_projects.toLocaleString();
                if (statPendingRequests) statPendingRequests.textContent = data.stats.pending_requests.toLocaleString();
                if (statUnpaidInvoices) statUnpaidInvoices.textContent = data.stats.unpaid_invoices.toLocaleString();
            }
        })
        .catch(error => console.error('Error loading stats:', error));
});











