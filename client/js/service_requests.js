/**
 * Client Service Requests Page
 * Create and list service / appointment requests
 */

document.addEventListener('DOMContentLoaded', function () {
    // Ensure client is authenticated
    Utils.checkClientAuth();

    // Category -> services mapping for client requests (fallback if API fails)
    const FALLBACK_SERVICES = {
        plumbing: [
            'Residential Plumbing & Repair',
            'Waste Line Installation',
            'Water Line Installation',
            'Downspout & Sewer Line Installation',
            'Transfer & Jockey Pump Installation',
            'Plumbing Fixtures & Accessories Installation',
            'Fire Sprinkler System Installation'
        ],
        construction: [
            'New Home & Commercial Building & Renovation',
            'Masonry Works',
            'Carpentry',
            'Finishing Works',
            'Tile Installation',
            'Steel Works',
            'New & Renovation Paint Works'
        ]
    };
    const CATEGORY_KEYS = ['plumbing', 'construction'];
    let servicesCatalog = normalizeCatalog(FALLBACK_SERVICES);

    // Wire up dependent selects (category -> type)
    const categorySelect = document.getElementById('service_category');
    const serviceTypeSelect = document.getElementById('service_type');
    if (serviceTypeSelect) {
        serviceTypeSelect.disabled = true;
    }

    function resetServiceTypeSelect(placeholderText) {
        if (!serviceTypeSelect) return;
        serviceTypeSelect.innerHTML = '';
        const opt = document.createElement('option');
        opt.value = '';
        opt.textContent = placeholderText || 'Select a service';
        opt.disabled = true;
        opt.selected = true;
        serviceTypeSelect.appendChild(opt);
        serviceTypeSelect.disabled = true;
    }

    function normalizeCatalog(source) {
        const normalized = {
            plumbing: [],
            construction: []
        };
        if (!source || typeof source !== 'object') {
            return normalized;
        }
        CATEGORY_KEYS.forEach(category => {
            const list = Array.isArray(source[category]) ? source[category] : [];
            list.forEach(item => {
                const name = String(item || '').trim();
                if (name !== '' && !normalized[category].includes(name)) {
                    normalized[category].push(name);
                }
            });
        });
        return normalized;
    }

    async function loadServicesCatalog() {
        try {
            const response = await fetch('../api/public/services_catalog.php', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' }
            });
            const data = await response.json();
            if (data && data.success && data.services) {
                const loaded = normalizeCatalog(data.services);
                servicesCatalog = loaded;
            }
        } catch (e) {
            // Keep fallback values when API is unavailable.
        }
    }

    function populateServiceTypes(category) {
        if (!serviceTypeSelect) return;
        const list = servicesCatalog[category] || [];
        serviceTypeSelect.innerHTML = '';

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Select a service';
        placeholder.disabled = true;
        placeholder.selected = true;
        serviceTypeSelect.appendChild(placeholder);

        list.forEach(name => {
            const opt = document.createElement('option');
            opt.value = name;
            opt.textContent = Utils.formatServiceType(name) || name;
            serviceTypeSelect.appendChild(opt);
        });

        serviceTypeSelect.disabled = list.length === 0;
    }

    if (categorySelect && serviceTypeSelect) {
        resetServiceTypeSelect('Select a category first');
        categorySelect.addEventListener('change', function () {
            populateServiceTypes(categorySelect.value);
        });
        loadServicesCatalog().then(function () {
            if (categorySelect.value) {
                populateServiceTypes(categorySelect.value);
            }
        });
    }

    // Load existing requests
    loadServiceRequests();

    // Handle form submission
    const form = document.getElementById('service-request-form');
    if (form) {
        form.addEventListener('submit', async function (e) {
            e.preventDefault();

            const category = document.getElementById('service_category')?.value || '';
            const serviceType = document.getElementById('service_type').value;
            const priority = document.getElementById('priority').value;
            const address = document.getElementById('address').value.trim();
            const description = document.getElementById('description').value.trim();
            const attachments = document.getElementById('attachments');
            const submitBtn = document.getElementById('submit-request-btn');

            hideMessage('request-error');
            hideMessage('request-success');

            if (!category || !serviceType || !address || !description) {
                showMessage('request-error', 'Please fill in all required fields.');
                return;
            }

            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Submitting...';

            const formData = new FormData();
            formData.append('service_category', category);
            formData.append('service_type', serviceType);
            formData.append('priority', priority);
            formData.append('address', address);
            formData.append('description', description);

            if (attachments && attachments.files && attachments.files.length > 0) {
                Array.from(attachments.files).forEach(file => {
                    formData.append('attachments[]', file);
                });
            }

            const response = await fetch(API.baseUrl + 'service_requests.php', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            }).then(r => r.json()).catch(() => ({ success: false, error: 'Failed to submit service request.' }));

            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Submit Request';

            if (response.success) {
                const uploaded = Number(response.uploaded_attachments || 0);
                const msg = uploaded > 0
                    ? `Your service request has been submitted successfully with ${uploaded} attachment(s).`
                    : 'Your service request has been submitted successfully.';
                showMessage('request-success', msg);
                form.reset();
                // Reset default priority
                document.getElementById('priority').value = 'medium';
                // Reset dependent select state
                resetServiceTypeSelect('Select a category first');
                loadServiceRequests();
            } else if (response.redirect) {
                window.location.href = response.redirect;
            } else {
                showMessage('request-error', response.error || 'Failed to submit service request.');
            }
        });
    }
});

async function loadServiceRequests() {
    const tbody = document.getElementById('requests-table-body');
    if (!tbody) return;

    tbody.innerHTML = `
        <tr>
            <td colspan="5" class="text-center text-muted">
                Loading your service requests...
            </td>
        </tr>
    `;

    const data = await API.get('service_requests.php');

    if (!data.success) {
        if (data.redirect) {
            window.location.href = data.redirect;
            return;
        }
        tbody.innerHTML = `
            <tr>
                <td colspan="5" class="text-center text-danger">
                    Failed to load service requests.
                </td>
            </tr>
        `;
        return;
    }

    const requests = data.requests || [];
    if (!requests.length) {
        tbody.innerHTML = `
            <tr>
                <td colspan="5" class="text-center text-muted">
                    You have not created any service requests yet.
                </td>
            </tr>
        `;
        return;
    }

    let html = '';
    requests.forEach(req => {
        const created = Utils.formatDateTime(req.created_at);
        const serviceType = Utils.formatServiceType(req.service_type || '') || 'N/A';
        const priority = (req.priority || 'medium').toLowerCase();
        const status = (req.status || 'pending').toLowerCase();
        const statusLabel = status.replace(/_/g, ' ');
        const assignedPersonnel = String(req.assigned_personnel || '').trim();

        const priorityClass =
            priority === 'urgent' ? 'danger' :
            priority === 'high' ? 'warning' :
            priority === 'low' ? 'secondary' : 'info';

        const statusClass =
            status === 'completed' ? 'success' :
            status === 'in_progress' ? 'primary' :
            status === 'cancelled' ? 'secondary' : 'warning';

        const personnelHtml = assignedPersonnel
            ? `<span class="badge bg-light text-dark border">${Utils.escapeHtml(assignedPersonnel)}</span>`
            : '<span class="text-muted">Not assigned yet</span>';

        html += `
            <tr>
                <td>${Utils.escapeHtml(created)}</td>
                <td>${Utils.escapeHtml(serviceType)}</td>
                <td><span class="badge bg-${priorityClass} text-capitalize">${Utils.escapeHtml(priority)}</span></td>
                <td>${personnelHtml}</td>
                <td><span class="badge bg-${statusClass} text-capitalize">${Utils.escapeHtml(statusLabel)}</span></td>
            </tr>
        `;
    });

    tbody.innerHTML = html;
}

function showMessage(id, message) {
    const el = document.getElementById(id);
    if (!el) return;
    el.textContent = message;
    el.classList.remove('d-none');
}

function hideMessage(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.add('d-none');
}

