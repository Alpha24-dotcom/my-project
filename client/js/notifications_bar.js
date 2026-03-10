document.addEventListener('DOMContentLoaded', function () {
    if (!window.API || !window.Utils) {
        return;
    }

    const rightNav = document.querySelector('.client-navbar #clientNavbar > ul.navbar-nav:last-child');
    if (!rightNav) {
        return;
    }

    let refreshTimer = null;

    function ensureNotificationNavItem() {
        let item = document.getElementById('client-notif-nav-item');
        if (item) {
            return item;
        }

        item = document.createElement('li');
        item.className = 'nav-item dropdown client-notif-nav';
        item.id = 'client-notif-nav-item';
        item.innerHTML = `
            <a
                class="nav-link dropdown-toggle client-notif-toggle"
                href="#"
                role="button"
                id="clientNotifMenuBtn"
                data-bs-toggle="dropdown"
                aria-expanded="false"
                title="Notifications"
            >
                <i class="fas fa-bell"></i>
                <span class="client-notif-badge d-none" id="clientNotifBadge">0</span>
            </a>
            <ul class="dropdown-menu dropdown-menu-end client-notif-dropdown" aria-labelledby="clientNotifMenuBtn" id="clientNotifDropdown"></ul>
        `;

        const profileItem = rightNav.querySelector('li.nav-item.dropdown');
        if (profileItem) {
            rightNav.insertBefore(item, profileItem);
        } else {
            rightNav.appendChild(item);
        }

        return item;
    }

    function toText(value) {
        return String(value || '').trim();
    }

    function preview(text, limit) {
        const clean = toText(text).replace(/\s+/g, ' ');
        if (clean.length <= limit) return clean;
        return clean.slice(0, Math.max(1, limit - 3)) + '...';
    }

    function renderDropdown(items, count) {
        const dropdown = document.getElementById('clientNotifDropdown');
        const badge = document.getElementById('clientNotifBadge');
        if (!dropdown || !badge) {
            return;
        }

        if (count > 0) {
            badge.classList.remove('d-none');
            badge.textContent = count > 99 ? '99+' : String(count);
        } else {
            badge.classList.add('d-none');
            badge.textContent = '0';
        }

        const headerHtml = `
            <li>
                <h6 class="dropdown-header d-flex justify-content-between align-items-center">
                    Notifications
                    <span class="badge bg-danger">${count}</span>
                </h6>
            </li>
        `;

        if (!items.length) {
            dropdown.innerHTML = `
                ${headerHtml}
                <li><span class="dropdown-item-text text-muted">No new notifications.</span></li>
                <li><hr class="dropdown-divider"></li>
                <li><button type="button" class="dropdown-item text-center fw-semibold" id="clientNotifRefreshBtn">Refresh</button></li>
            `;
            bindRefreshOnly();
            return;
        }

        const itemsHtml = items.slice(0, 6).map(function (item) {
            const title = Utils.escapeHtml(preview(item.title || 'Notification', 45));
            const message = Utils.escapeHtml(preview(item.message || '', 96));
            const link = Utils.escapeHtml(item.link || 'dashboard.html');
            return `
                <li>
                    <a class="dropdown-item client-notif-item" href="${link}">
                        <div class="fw-semibold">${title}</div>
                        <div class="small text-muted">${message}</div>
                    </a>
                </li>
            `;
        }).join('');

        dropdown.innerHTML = `
            ${headerHtml}
            ${itemsHtml}
            <li><hr class="dropdown-divider"></li>
            <li><button type="button" class="dropdown-item text-center fw-semibold" id="clientNotifMarkReadBtn">Mark all as read</button></li>
            <li><button type="button" class="dropdown-item text-center" id="clientNotifRefreshBtn">Refresh</button></li>
        `;

        const markReadBtn = document.getElementById('clientNotifMarkReadBtn');
        if (markReadBtn) {
            markReadBtn.addEventListener('click', async function () {
                await markAllRead();
                await loadNotifications();
            });
        }
        bindRefreshOnly();
    }

    function renderUnavailable() {
        const dropdown = document.getElementById('clientNotifDropdown');
        const badge = document.getElementById('clientNotifBadge');
        if (!dropdown || !badge) {
            return;
        }

        badge.classList.add('d-none');
        badge.textContent = '0';
        dropdown.innerHTML = `
            <li><h6 class="dropdown-header">Notifications</h6></li>
            <li><span class="dropdown-item-text text-warning">Unable to load notifications right now.</span></li>
            <li><hr class="dropdown-divider"></li>
            <li><button type="button" class="dropdown-item text-center" id="clientNotifRefreshBtn">Retry</button></li>
        `;
        bindRefreshOnly();
    }

    function bindRefreshOnly() {
        const refreshBtn = document.getElementById('clientNotifRefreshBtn');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', function () {
                loadNotifications();
            });
        }
    }

    async function markAllRead() {
        try {
            await API.post('notifications.php', { action: 'mark_all_read' });
        } catch (e) {
            // non-blocking
        }
    }

    async function loadNotifications() {
        ensureNotificationNavItem();

        const data = await API.get('notifications.php');
        if (!data) {
            renderUnavailable();
            return;
        }
        if (data.redirect) {
            window.location.href = data.redirect;
            return;
        }
        if (!data.success) {
            renderUnavailable();
            return;
        }

        const items = Array.isArray(data.items) ? data.items : [];
        const count = Number(data.count || 0);
        renderDropdown(items, count);
    }

    ensureNotificationNavItem();
    loadNotifications();
    refreshTimer = setInterval(loadNotifications, 30000);

    window.addEventListener('beforeunload', function () {
        if (refreshTimer) {
            clearInterval(refreshTimer);
        }
    });
});

