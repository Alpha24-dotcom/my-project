// WRPlumb - Main JavaScript

document.addEventListener('DOMContentLoaded', function() {
    // Persist sidebar scroll position across module page navigation.
    const sidebar = document.querySelector('.sidebar');
    const sidebarScrollKey = 'wrplumb_sidebar_scroll_top';
    const sidebarCollapseKey = 'wrplumb_sidebar_collapse_state';
    const shouldRestoreSidebar = !!sidebar;
    let persistSidebarState = function () {};

    if (shouldRestoreSidebar) {
        const savedTop = parseInt(sessionStorage.getItem(sidebarScrollKey) || '0', 10);
        if (!Number.isNaN(savedTop) && savedTop > 0) {
            requestAnimationFrame(function () {
                sidebar.scrollTop = savedTop;
            });
        }

        const sidebarCollapses = Array.from(sidebar.querySelectorAll('.sidebar-submenu.collapse[id]'));
        let collapseState = {};
        try {
            const parsed = JSON.parse(sessionStorage.getItem(sidebarCollapseKey) || '{}');
            if (parsed && typeof parsed === 'object') {
                collapseState = parsed;
            }
        } catch (e) {
            collapseState = {};
        }

        function writeCollapseState() {
            sessionStorage.setItem(sidebarCollapseKey, JSON.stringify(collapseState));
        }

        function syncToggleState(collapseEl, isOpen) {
            const toggle = sidebar.querySelector('[data-bs-toggle="collapse"][href="#' + collapseEl.id + '"]');
            if (!toggle) {
                return;
            }
            toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            toggle.classList.toggle('collapsed', !isOpen);
        }

        function captureCollapseState() {
            sidebarCollapses.forEach(function (collapseEl) {
                collapseState[collapseEl.id] = collapseEl.classList.contains('show');
            });
            writeCollapseState();
        }

        // Merge saved UI state with server-highlighted menu:
        // keep user-opened groups open while still auto-opening the current module group.
        sidebarCollapses.forEach(function (collapseEl) {
            const serverShow = collapseEl.classList.contains('show');
            const savedShow = Object.prototype.hasOwnProperty.call(collapseState, collapseEl.id)
                ? !!collapseState[collapseEl.id]
                : false;
            const shouldShow = serverShow || savedShow;
            collapseEl.classList.toggle('show', shouldShow);
            collapseState[collapseEl.id] = shouldShow;
            syncToggleState(collapseEl, shouldShow);
        });
        writeCollapseState();

        // Force independent multi-open behavior for sidebar groups.
        // We intentionally bypass Bootstrap's default collapse toggling here.
        const sidebarToggleLinks = Array.from(sidebar.querySelectorAll('[data-bs-toggle="collapse"][href^="#"]'));
        sidebarToggleLinks.forEach(function (toggleEl) {
            toggleEl.addEventListener('click', function (e) {
                const targetSelector = toggleEl.getAttribute('href') || '';
                const targetEl = sidebar.querySelector(targetSelector);
                if (!targetEl || !targetEl.classList.contains('sidebar-submenu')) {
                    return;
                }

                e.preventDefault();
                e.stopPropagation();
                if (typeof e.stopImmediatePropagation === 'function') {
                    e.stopImmediatePropagation();
                }

                const shouldShow = !targetEl.classList.contains('show');
                targetEl.classList.toggle('show', shouldShow);
                collapseState[targetEl.id] = shouldShow;
                syncToggleState(targetEl, shouldShow);
                writeCollapseState();
            }, true);
        });

        persistSidebarState = function () {
            sessionStorage.setItem(sidebarScrollKey, String(sidebar.scrollTop || 0));
            captureCollapseState();
        };

        sidebar.addEventListener('scroll', function () {
            sessionStorage.setItem(sidebarScrollKey, String(sidebar.scrollTop || 0));
        }, { passive: true });

        // Save immediately when a sidebar link is clicked.
        sidebar.querySelectorAll('a[href]').forEach(function(link) {
            link.addEventListener('click', function() {
                persistSidebarState();
            });
        });
    }

    // Initialize Bootstrap dropdowns
    var dropdownElementList = [].slice.call(document.querySelectorAll('.dropdown-toggle'));
    var dropdownList = dropdownElementList.map(function (dropdownToggleEl) {
        return new bootstrap.Dropdown(dropdownToggleEl);
    });
    
    // Ensure dropdowns work even in scrollable container
    document.querySelectorAll('.dropdown-toggle').forEach(function(toggle) {
        toggle.addEventListener('click', function(e) {
            e.stopPropagation();
        });
    });
    
    // Auto-hide alerts after 5 seconds
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        setTimeout(function() {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        }, 5000);
    });

    // Confirm delete actions
    const deleteButtons = document.querySelectorAll('.btn-delete, .delete-confirm');
    deleteButtons.forEach(function(button) {
        button.addEventListener('click', function(e) {
            if (!confirm('Are you sure you want to archive this record? You can restore it later from Archived view.')) {
                e.preventDefault();
            }
        });
    });

    // Format currency
    function formatCurrency(amount) {
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: 'USD'
        }).format(amount);
    }

    // Format date
    function formatDate(dateString) {
        const date = new Date(dateString);
        return date.toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        });
    }

    // Calculate totals for quotation/invoice items
    function calculateTotal() {
        const items = document.querySelectorAll('.item-row');
        let total = 0;
        
        items.forEach(function(item) {
            const quantity = parseFloat(item.querySelector('.item-quantity')?.value || 0);
            const price = parseFloat(item.querySelector('.item-price')?.value || 0);
            const subtotal = quantity * price;
            
            const subtotalElement = item.querySelector('.item-subtotal');
            if (subtotalElement) {
                subtotalElement.textContent = formatCurrency(subtotal);
            }
            
            total += subtotal;
        });
        
        const totalElement = document.getElementById('total-amount');
        if (totalElement) {
            totalElement.textContent = formatCurrency(total);
        }
        
        const totalInput = document.getElementById('total');
        if (totalInput) {
            totalInput.value = total.toFixed(2);
        }
    }

    // Initialize total calculation if on quotation/invoice page
    if (document.querySelector('.item-row')) {
        document.querySelectorAll('.item-quantity, .item-price').forEach(function(input) {
            input.addEventListener('input', calculateTotal);
        });
        calculateTotal();
    }

    // Smooth scrolling for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(function(anchor) {
        if (anchor.hasAttribute('data-bs-toggle')) {
            return;
        }
        anchor.addEventListener('click', function(e) {
            const targetSelector = this.getAttribute('href');
            const target = document.querySelector(targetSelector);
            if (!target) {
                return;
            }
            if (target.classList && target.classList.contains('collapse')) {
                return;
            }
            e.preventDefault();
            if (target) {
                target.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });
    });

    window.addEventListener('beforeunload', function () {
        persistSidebarState();
    });
});
