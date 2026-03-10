/**
 * API Utility Functions
 * Common functions for making API calls
 */

const WR_PORTALS = ['admin', 'hr', 'inspector', 'client'];

function getPortalFromCurrentPage() {
    const paramsPortal = new URLSearchParams(window.location.search).get('portal');
    if (WR_PORTALS.includes(paramsPortal)) {
        return paramsPortal;
    }

    const pathname = String(window.location.pathname || '').toLowerCase();
    if (pathname.includes('/client/')) {
        return 'client';
    }
    if (pathname.includes('hr_dashboard')) {
        return 'hr';
    }
    if (pathname.includes('inspector_dashboard')) {
        return 'inspector';
    }

    try {
        const storedPortal = String(sessionStorage.getItem('wrplumb_portal') || '').toLowerCase();
        if (WR_PORTALS.includes(storedPortal)) {
            return storedPortal;
        }
    } catch (e) {}

    return 'admin';
}

function appendPortalToUrl(url, portal = null) {
    const resolvedPortal = String(portal || getPortalFromCurrentPage() || '').toLowerCase();
    if (!WR_PORTALS.includes(resolvedPortal)) {
        return url;
    }

    try {
        const parsed = new URL(url, window.location.href);
        if (!parsed.searchParams.has('portal')) {
            parsed.searchParams.set('portal', resolvedPortal);
        }
        return parsed.toString();
    } catch (e) {
        if (String(url).includes('portal=')) {
            return url;
        }
        const separator = String(url).includes('?') ? '&' : '?';
        return `${url}${separator}portal=${encodeURIComponent(resolvedPortal)}`;
    }
}

function appendPortalToAdminApiUrl(url, portal = null) {
    const lowerUrl = String(url || '').toLowerCase();
    if (lowerUrl.includes('/api/admin/') || lowerUrl.includes('api/admin/')) {
        return appendPortalToUrl(url, portal);
    }
    return url;
}

function resolveAppPath(pathFromRoot) {
    const cleanPath = String(pathFromRoot || '').replace(/^\/+/, '');
    const pathname = String(window.location.pathname || '').toLowerCase();
    if (pathname.includes('/modules/')) {
        return '../../../' + cleanPath;
    }
    if (pathname.includes('/client/')) {
        return '../' + cleanPath;
    }
    if (pathname.includes('/admin/') || pathname.includes('/staff/') || pathname.includes('/auth/')) {
        return '../' + cleanPath;
    }
    return cleanPath;
}

const API = {
    baseUrl: '', // Will be set automatically
    
    /**
     * Make API request
     */
    async request(endpoint, options = {}) {
        const rawUrl = this.baseUrl + endpoint;
        const url = appendPortalToAdminApiUrl(rawUrl);
        const defaultOptions = {
            headers: {
                'Content-Type': 'application/json'
            },
            credentials: 'same-origin' // Include cookies for session
        };
        
        const config = { ...defaultOptions, ...options };

        if (String(url).toLowerCase().includes('api/admin/')) {
            config.headers = {
                ...(config.headers || {}),
                'X-WRPLUMB-PORTAL': getPortalFromCurrentPage()
            };
        }
        
        // If body is an object, stringify it
        if (config.body && typeof config.body === 'object' && !(config.body instanceof FormData)) {
            config.body = JSON.stringify(config.body);
        }
        
        try {
            const response = await fetch(url, config);
            const raw = await response.text();
            let data = null;

            try {
                data = raw ? JSON.parse(raw) : {};
            } catch (parseError) {
                console.error('API Error: Invalid JSON response from', url, parseError, raw.slice(0, 400));
                return {
                    success: false,
                    error: 'Server returned an invalid response. Please try again.',
                    raw_response: raw
                };
            }

            if (!response.ok && data && !data.success) {
                return data;
            }

            return data;
        } catch (error) {
            console.error('API Error:', error);
            return {
                success: false,
                error: 'Network error. Please check your connection.'
            };
        }
    },
    
    /**
     * GET request
     */
    async get(endpoint, params = {}) {
        const queryString = new URLSearchParams(params).toString();
        const url = queryString ? `${endpoint}?${queryString}` : endpoint;
        return this.request(url, { method: 'GET' });
    },
    
    /**
     * POST request
     */
    async post(endpoint, data = {}) {
        return this.request(endpoint, {
            method: 'POST',
            body: data
        });
    },
    
    /**
     * PUT request
     */
    async put(endpoint, data = {}) {
        return this.request(endpoint, {
            method: 'PUT',
            body: data
        });
    },
    
    /**
     * DELETE request
     */
    async delete(endpoint) {
        return this.request(endpoint, { method: 'DELETE' });
    }
};

// Set base URL automatically
const currentPathname = String(window.location.pathname || '').toLowerCase();
if (currentPathname.includes('/client/')) {
    API.baseUrl = '../api/client/';
} else if (currentPathname.includes('/modules/')) {
    API.baseUrl = '../../../api/admin/';
} else if (currentPathname.includes('/admin/') || currentPathname.includes('/staff/') || currentPathname.includes('/auth/')) {
    API.baseUrl = '../api/admin/';
} else if (currentPathname.includes('dashboard.html') || currentPathname.includes('dashboard')) {
    API.baseUrl = 'api/admin/';
} else {
    API.baseUrl = 'api/';
}

/**
 * Utility Functions
 */
const Utils = {
    /**
     * Resolve client API path based on current page location.
     */
    getClientApiPath(file) {
        const fname = String(file || '').replace(/^\/+/, '');
        if (window.location.pathname.includes('/client/')) {
            return '../api/client/' + fname;
        }
        return 'api/client/' + fname;
    },

    /**
     * Escape HTML to prevent XSS
     */
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    },

    /**
     * Normalize service type labels for consistent display.
     */
    formatServiceType(value) {
        const raw = String(value ?? '').trim();
        if (!raw) return '';
        const normalized = raw
            .replace(/[_-]+/g, ' ')
            .replace(/\s+/g, ' ')
            .toLowerCase();
        return normalized.replace(/\b[a-z]/g, function (ch) { return ch.toUpperCase(); });
    },
    
    /**
     * Format currency
     */
    formatCurrency(amount) {
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: 'USD'
        }).format(amount || 0);
    },
    
    /**
     * Format date
     */
    formatDate(dateString) {
        if (!dateString) return '';
        const date = new Date(dateString);
        return date.toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        });
    },
    
    /**
     * Format datetime
     */
    formatDateTime(dateString) {
        if (!dateString) return '';
        const date = new Date(dateString);
        return date.toLocaleString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    },
    
    /**
     * Show error message
     */
    showError(elementId, message) {
        const element = document.getElementById(elementId);
        if (element) {
            element.textContent = message;
            element.classList.remove('d-none');
        }
    },
    
    /**
     * Hide error message
     */
    hideError(elementId) {
        const element = document.getElementById(elementId);
        if (element) {
            element.classList.add('d-none');
        }
    },
    
    /**
     * Show success message
     */
    showSuccess(elementId, message) {
        const element = document.getElementById(elementId);
        if (element) {
            element.textContent = message;
            element.classList.remove('d-none');
            // Auto-hide after 5 seconds
            setTimeout(() => {
                element.classList.add('d-none');
            }, 5000);
        }
    },
    
    /**
     * Handle API response
     */
    handleResponse(data, onSuccess, onError) {
        if (data.success) {
            if (onSuccess) onSuccess(data);
        } else {
            if (onError) {
                onError(data.error || 'An error occurred');
            } else {
                alert(data.error || 'An error occurred');
            }
        }
    },
    
    /**
     * Check if user is logged in (client)
     */
    async checkClientAuth() {
        try {
            const response = await fetch(this.getClientApiPath('check_auth.php'), {
                credentials: 'same-origin',
                cache: 'no-store'
            });
            const data = await response.json();
            if (!data.authenticated) {
                window.location.href = 'index.html';
            }
            return data;
        } catch (error) {
            // Do not force logout on transient/network errors.
            return { authenticated: true };
        }
    },
    
    /**
     * Check if admin is logged in
     */
    async checkAdminAuth() {
        try {
            let authUrl = 'api/admin/check_auth.php';
            if (window.location.pathname.includes('/modules/')) {
                authUrl = '../../../api/admin/check_auth.php';
            } else if (window.location.pathname.includes('/client/')) {
                authUrl = '../api/admin/check_auth.php';
            } else if (window.location.pathname.includes('/admin/') || window.location.pathname.includes('/staff/') || window.location.pathname.includes('/auth/')) {
                authUrl = '../api/admin/check_auth.php';
            }
            authUrl = appendPortalToAdminApiUrl(authUrl, 'admin');
            
            const response = await fetch(authUrl, {
                credentials: 'same-origin',
                headers: {
                    'X-WRPLUMB-PORTAL': 'admin'
                }
            });
            const data = await response.json();
            if (!data.authenticated) {
                const redirectUrl = resolveAppPath('admin/login.html');
                window.location.href = appendPortalToUrl(redirectUrl, 'admin');
                return data;
            }

            // Enforce Admin role on admin-only pages (dashboard.html)
            const roleId = Number(data.role_id || 0);
            if (window.location.pathname.includes('dashboard.html') && roleId !== 1) {
                if (roleId === 3) {
                    window.location.href = appendPortalToUrl(resolveAppPath('staff/hr_dashboard.html'), 'hr');
                } else if (roleId === 4) {
                    window.location.href = appendPortalToUrl(resolveAppPath('staff/inspector_dashboard.html'), 'inspector');
                } else {
                    window.location.href = appendPortalToUrl(resolveAppPath('admin/login.html'), 'admin');
                }
            }
            return data;
        } catch (error) {
            const redirectUrl = resolveAppPath('admin/login.html');
            window.location.href = appendPortalToUrl(redirectUrl, 'admin');
        }
    },

    /**
     * Check if staff (HR/Inspector) is logged in
     */
    async checkStaffAuth() {
        try {
            let authUrl = 'api/admin/check_auth.php';
            if (window.location.pathname.includes('/modules/')) {
                authUrl = '../../../api/admin/check_auth.php';
            } else if (window.location.pathname.includes('/admin/') || window.location.pathname.includes('/staff/') || window.location.pathname.includes('/auth/')) {
                authUrl = '../api/admin/check_auth.php';
            }
            const portal = getPortalFromCurrentPage();
            authUrl = appendPortalToAdminApiUrl(authUrl, portal);

            const response = await fetch(authUrl, {
                credentials: 'same-origin',
                headers: {
                    'X-WRPLUMB-PORTAL': portal
                }
            });
            const data = await response.json();

            if (!data.authenticated) {
                const redirectUrl = resolveAppPath('staff/login.html');
                window.location.href = appendPortalToUrl(redirectUrl, portal);
                return data;
            }

            const roleId = Number(data.role_id || 0);
            if (![3, 4].includes(roleId)) {
                // If it's an admin session, send them to admin dashboard; otherwise force staff login.
                window.location.href = roleId === 1
                    ? appendPortalToUrl(resolveAppPath('admin/dashboard.html'), 'admin')
                    : appendPortalToUrl(resolveAppPath('staff/login.html'), portal);
                return data;
            }

            const path = String(window.location.pathname || '').toLowerCase();
            if (path.includes('/staff/dashboard')) {
                window.location.href = roleId === 3
                    ? appendPortalToUrl(resolveAppPath('staff/hr_dashboard.html'), 'hr')
                    : appendPortalToUrl(resolveAppPath('staff/inspector_dashboard.html'), 'inspector');
                return data;
            }
            if (roleId === 3 && path.includes('inspector_dashboard')) {
                window.location.href = appendPortalToUrl(resolveAppPath('staff/hr_dashboard.html'), 'hr');
                return data;
            }
            if (roleId === 4 && path.includes('hr_dashboard')) {
                window.location.href = appendPortalToUrl(resolveAppPath('staff/inspector_dashboard.html'), 'inspector');
                return data;
            }

            return data;
        } catch (error) {
            window.location.href = appendPortalToUrl(resolveAppPath('staff/login.html'), getPortalFromCurrentPage());
        }
    }
};

// Make API and Utils available globally
window.API = API;
window.Utils = Utils;
