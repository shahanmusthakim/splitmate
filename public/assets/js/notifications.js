/**
 * Async in-app notifications bell dropdown & Fetch API actions.
 * Renders untrusted strings exclusively with textContent to avoid XSS.
 */
(function () {
    const root = document.querySelector('[data-notif-root]');
    if (!root || !window.SplitMate) return;

    const listUrl = root.getAttribute('data-list-url') || '';
    const readAllUrl = root.getAttribute('data-read-all-url') || '';
    const toggleBtn = root.querySelector('[data-notif-toggle]');
    const badge = root.querySelector('[data-notif-badge]');
    const popover = root.querySelector('[data-notif-popover]');
    const markAllBtn = root.querySelector('[data-notif-mark-all]');
    const statusBox = root.querySelector('[data-notif-status]');
    const loadingBox = root.querySelector('[data-notif-loading]');
    const errorBox = root.querySelector('[data-notif-error]');
    const errorText = root.querySelector('[data-notif-error-text]');
    const retryBtn = root.querySelector('[data-notif-retry]');
    const emptyBox = root.querySelector('[data-notif-empty]');
    const listBox = root.querySelector('[data-notif-list]');

    let isOpen = false;
    let isLoading = false;
    let currentItems = [];
    let unreadCount = parseInt(root.getAttribute('data-unread-count') || '0', 10) || 0;

    function updateBadge(count) {
        unreadCount = Math.max(0, Number(count) || 0);
        if (!badge) return;
        if (unreadCount > 0) {
            badge.textContent = unreadCount > 99 ? '99+' : String(unreadCount);
            badge.classList.remove('hidden');
            badge.classList.add('inline-flex');
        } else {
            badge.textContent = '0';
            badge.classList.add('hidden');
            badge.classList.remove('inline-flex');
        }
        if (markAllBtn) {
            markAllBtn.disabled = unreadCount === 0;
        }
    }

    function showStatus(message, isError) {
        if (!statusBox) return;
        statusBox.textContent = message;
        statusBox.className = isError
            ? 'px-4 py-2 text-xs bg-rose-50 text-rose-700 border-b border-rose-200'
            : 'px-4 py-2 text-xs bg-emerald-50 text-emerald-700 border-b border-emerald-200';
        statusBox.hidden = false;
    }

    function clearStatus() {
        if (!statusBox) return;
        statusBox.hidden = true;
        statusBox.textContent = '';
    }

    function setState({ loading = false, error = '', empty = false }) {
        if (loadingBox) loadingBox.hidden = !loading;
        if (errorBox) {
            errorBox.hidden = !error;
            if (errorText && error) errorText.textContent = error;
        }
        if (emptyBox) emptyBox.hidden = !empty;
        if (listBox) listBox.hidden = loading || Boolean(error) || empty;
    }

    function badgeInfo(notificationType) {
        const t = String(notificationType || '');
        if (t.includes('deposit')) return { label: 'Deposit', cls: 'bg-emerald-50 text-emerald-700' };
        if (t.includes('individual')) return { label: 'Individual', cls: 'bg-rose-50 text-rose-700' };
        if (t.includes('expense')) return { label: 'Expense', cls: 'bg-amber-50 text-amber-800' };
        if (t.includes('report')) return { label: 'Report', cls: 'bg-indigo-50 text-indigo-700' };
        return { label: 'Update', cls: 'bg-slate-100 text-slate-700' };
    }

    function renderItems(items) {
        currentItems = Array.isArray(items) ? items : [];
        if (!listBox) return;
        listBox.replaceChildren();

        if (currentItems.length === 0) {
            setState({ empty: true });
            return;
        }

        currentItems.forEach((item) => {
            const row = document.createElement('div');
            row.className = item.is_read
                ? 'px-4 py-3 bg-white hover:bg-slate-50 transition-colors space-y-1.5'
                : 'px-4 py-3 bg-indigo-50/50 hover:bg-indigo-50 transition-colors space-y-1.5';

            const top = document.createElement('div');
            top.className = 'flex items-center justify-between gap-2';

            const leftMeta = document.createElement('div');
            leftMeta.className = 'flex items-center gap-1.5 min-w-0';

            if (!item.is_read) {
                const dot = document.createElement('span');
                dot.className = 'inline-block h-2 w-2 shrink-0 rounded-full bg-indigo-600';
                leftMeta.appendChild(dot);
            }

            const tag = badgeInfo(item.notification_type);
            const tagEl = document.createElement('span');
            tagEl.className = `inline-flex items-center rounded px-1.5 py-0.5 text-[10px] font-medium ${tag.cls}`;
            tagEl.textContent = tag.label;
            leftMeta.appendChild(tagEl);

            const groupEl = document.createElement('span');
            groupEl.className = 'truncate text-[11px] font-medium text-slate-500';
            groupEl.textContent = item.group_name || '';
            leftMeta.appendChild(groupEl);

            const timeEl = document.createElement('span');
            timeEl.className = 'shrink-0 text-[11px] text-slate-400';
            timeEl.textContent = item.created_label || '';

            top.appendChild(leftMeta);
            top.appendChild(timeEl);

            const titleEl = document.createElement('p');
            titleEl.className = 'text-xs font-semibold text-slate-900 leading-snug';
            titleEl.textContent = item.title || '';

            const msgEl = document.createElement('p');
            msgEl.className = 'text-xs text-slate-600 leading-relaxed';
            msgEl.textContent = item.message || '';

            const actions = document.createElement('div');
            actions.className = 'flex items-center justify-between pt-0.5';

            const groupLink = document.createElement('a');
            groupLink.href = item.group_url || '#';
            groupLink.className = 'text-[11px] font-medium text-indigo-600 hover:underline';
            groupLink.textContent = 'View group';
            actions.appendChild(groupLink);

            if (!item.is_read && item.mark_read_url) {
                const readBtn = document.createElement('button');
                readBtn.type = 'button';
                readBtn.className = 'text-[11px] font-medium text-slate-600 hover:text-slate-900';
                readBtn.textContent = 'Mark read';
                readBtn.addEventListener('click', () => handleMarkRead(item, readBtn));
                actions.appendChild(readBtn);
            }

            row.appendChild(top);
            row.appendChild(titleEl);
            row.appendChild(msgEl);
            row.appendChild(actions);
            listBox.appendChild(row);
        });

        setState({});
    }

    async function loadNotifications() {
        if (!listUrl || isLoading) return;
        isLoading = true;
        clearStatus();
        setState({ loading: true });

        try {
            const data = await window.SplitMate.request(`${listUrl}?limit=15`);
            updateBadge(data.unread_count);
            renderItems(data.items);
        } catch (err) {
            setState({ error: err.message || 'Could not load notifications.' });
        } finally {
            isLoading = false;
        }
    }

    async function handleMarkRead(item, button) {
        button.disabled = true;
        button.textContent = 'Saving...';
        clearStatus();

        try {
            const data = await window.SplitMate.request(item.mark_read_url, { method: 'POST' });
            item.is_read = true;
            updateBadge(data.unread_count);
            renderItems(currentItems);
            showStatus('Notification marked as read.', false);
        } catch (err) {
            button.disabled = false;
            button.textContent = 'Mark read';
            showStatus(err.message || 'Failed to update notification.', true);
        }
    }

    async function handleMarkAllRead() {
        if (!readAllUrl || unreadCount === 0 || !markAllBtn) return;
        markAllBtn.disabled = true;
        clearStatus();

        try {
            const data = await window.SplitMate.request(readAllUrl, { method: 'POST' });
            currentItems.forEach((item) => {
                item.is_read = true;
            });
            updateBadge(data.unread_count);
            renderItems(currentItems);
            showStatus('All notifications marked as read.', false);
        } catch (err) {
            updateBadge(unreadCount);
            showStatus(err.message || 'Could not mark notifications read.', true);
        }
    }

    function openPopover() {
        if (!popover || !toggleBtn) return;
        isOpen = true;
        popover.hidden = false;
        toggleBtn.setAttribute('aria-expanded', 'true');
        loadNotifications();
    }

    function closePopover() {
        if (!popover || !toggleBtn) return;
        isOpen = false;
        popover.hidden = true;
        toggleBtn.setAttribute('aria-expanded', 'false');
    }

    updateBadge(unreadCount);

    toggleBtn?.addEventListener('click', (e) => {
        e.stopPropagation();
        if (isOpen) {
            closePopover();
        } else {
            openPopover();
        }
    });

    markAllBtn?.addEventListener('click', handleMarkAllRead);
    retryBtn?.addEventListener('click', loadNotifications);

    document.addEventListener('click', (e) => {
        if (isOpen && !root.contains(e.target)) {
            closePopover();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (isOpen && e.key === 'Escape') {
            closePopover();
            toggleBtn?.focus();
        }
    });
})();
