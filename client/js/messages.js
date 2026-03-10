document.addEventListener('DOMContentLoaded', async function () {
    const auth = await Utils.checkClientAuth();
    if (!auth || !auth.authenticated) return;

    if (auth.client_name) {
        const nameEl = document.getElementById('client-name');
        if (nameEl) nameEl.textContent = auth.client_name;
    }

    const form = document.getElementById('send-message-form');
    const input = document.getElementById('message-input');
    const sendBtn = document.getElementById('send-message-btn');
    const thread = document.getElementById('messages-thread');
    const syncEl = document.getElementById('last-sync');
    let isSending = false;

    async function loadMessages(forceScroll) {
        const shouldStick = forceScroll || isNearBottom(thread);
        const data = await API.get('messages.php');

        if (!data.success) {
            if (data.redirect) {
                window.location.href = data.redirect;
                return;
            }
            showError(data.error || 'Unable to load messages right now.');
            return;
        }

        hideError();
        renderMessages(Array.isArray(data.messages) ? data.messages : []);

        if (shouldStick && thread) {
            thread.scrollTop = thread.scrollHeight;
        }
        if (syncEl) {
            syncEl.textContent = 'Sync: ' + new Date().toLocaleTimeString();
        }
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (isSending) return;

        const message = String(input.value || '').trim();
        if (!message) {
            input.focus();
            return;
        }

        isSending = true;
        sendBtn.disabled = true;
        const originalBtn = sendBtn.innerHTML;
        sendBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';

        const data = await API.post('messages.php', { message });
        if (data.success) {
            input.value = '';
            await loadMessages(true);
        } else if (data.redirect) {
            window.location.href = data.redirect;
            return;
        } else {
            showError(data.error || 'Unable to send message.');
        }

        sendBtn.innerHTML = originalBtn;
        sendBtn.disabled = false;
        isSending = false;
    });

    await loadMessages(true);
    const poller = setInterval(function () {
        loadMessages(false);
    }, 12000);

    window.addEventListener('beforeunload', function () {
        clearInterval(poller);
    });
});

function renderMessages(messages) {
    const thread = document.getElementById('messages-thread');
    if (!thread) return;

    if (!messages.length) {
        thread.innerHTML = '<p class="text-muted mb-0">No messages yet. Start the conversation with HR.</p>';
        return;
    }

    thread.innerHTML = messages.map(function (item) {
        const isClient = String(item.sender_type || '').toLowerCase() === 'client';
        const alignClass = isClient ? 'justify-content-end' : 'justify-content-start';
        const bubbleClass = isClient ? 'message-bubble message-bubble-client' : 'message-bubble message-bubble-hr';
        const sender = isClient ? 'You' : (item.hr_sender_name || 'HR');
        const text = formatMessageText(item.message_text || '');
        const stamp = Utils.formatDateTime(item.created_at || '');

        return `
            <div class="d-flex ${alignClass} mb-2">
                <div class="${bubbleClass}">
                    <div class="fw-semibold small">${Utils.escapeHtml(sender)}</div>
                    <div>${text}</div>
                    <div class="message-meta">${Utils.escapeHtml(stamp)}</div>
                </div>
            </div>
        `;
    }).join('');
}

function formatMessageText(text) {
    return Utils.escapeHtml(String(text || '')).replace(/\n/g, '<br>');
}

function isNearBottom(element) {
    if (!element) return true;
    return (element.scrollHeight - element.scrollTop - element.clientHeight) < 120;
}

function showError(message) {
    const errorEl = document.getElementById('messages-error');
    if (errorEl) {
        errorEl.textContent = message;
        errorEl.classList.remove('d-none');
    }
}

function hideError() {
    const errorEl = document.getElementById('messages-error');
    if (errorEl) {
        errorEl.classList.add('d-none');
    }
}

