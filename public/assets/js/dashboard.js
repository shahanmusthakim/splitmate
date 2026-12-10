/**
 * Dashboard Fetch API loader, Chart.js rendering, and safe DOM updates.
 */
(function () {
    const root = document.querySelector('[data-dashboard-root]');
    if (!root || !window.SplitMate) return;

    const endpoint = root.getAttribute('data-endpoint');
    const groupsUrl = root.getAttribute('data-groups-url') || '/groups';

    const loadingEl = root.querySelector('[data-dashboard-loading]');
    const errorEl = root.querySelector('[data-dashboard-error]');
    const errorMsgEl = root.querySelector('[data-error-message]');
    const contentEl = root.querySelector('[data-dashboard-content]');

    const noGroupsBanner = root.querySelector('[data-no-groups-empty]');
    const analyticsGrid = root.querySelector('[data-analytics-grid]');
    const activityGrid = root.querySelector('[data-activity-grid]');

    const rangeButtons = Array.from(root.querySelectorAll('[data-months]'));
    const refreshBtn = root.querySelector('[data-dashboard-refresh]');
    const retryBtn = root.querySelector('[data-dashboard-retry]');

    let currentMonths = 6;
    let currencyPrefix = '$';
    let monthlyChartInstance = null;
    let groupChartInstance = null;

    const SYMBOLS = { USD: '$', CAD: 'CA$', AUD: 'A$', EUR: '€', GBP: '£', BDT: '৳', INR: '₹' };
    const CHART_COLORS = ['#4F46E5', '#0EA5E9', '#10B981', '#F59E0B', '#EC4899', '#8B5CF6', '#64748B'];

    function setState(state, message = '') {
        loadingEl.classList.toggle('hidden', state !== 'loading');
        errorEl.classList.toggle('hidden', state !== 'error');
        contentEl.classList.toggle('hidden', state !== 'ready');
        if (state === 'error' && errorMsgEl) {
            errorMsgEl.textContent = message || 'Please check your connection and try again.';
        }
    }

    function updateRangeButtons() {
        rangeButtons.forEach((btn) => {
            const m = parseInt(btn.getAttribute('data-months') || '6', 10);
            const active = m === currentMonths;
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            btn.classList.toggle('bg-indigo-50', active);
            btn.classList.toggle('text-indigo-700', active);
            btn.classList.toggle('text-slate-600', !active);
        });
    }

    function renderStats(stats) {
        const code = (stats.currency_code || 'USD').toUpperCase();
        currencyPrefix = SYMBOLS[code] || `${code} `;

        root.querySelector('[data-stat="total_groups"]').textContent = String(stats.total_groups ?? 0);
        root.querySelector('[data-stat="total_paid"]').textContent = stats.total_paid_formatted || '$0.00';
        root.querySelector('[data-stat="you_owe"]').textContent = stats.you_owe_formatted || '$0.00';
        root.querySelector('[data-stat="owed_to_you"]').textContent = stats.owed_to_you_formatted || '$0.00';
        const indEl = root.querySelector('[data-stat="my_individual"]');
        if (indEl) indEl.textContent = stats.my_individual_formatted || '$0.00';

        const hasGroups = (stats.total_groups ?? 0) > 0;
        noGroupsBanner.classList.toggle('hidden', hasGroups);
        analyticsGrid.classList.toggle('hidden', !hasGroups);
        activityGrid.classList.toggle('hidden', !hasGroups);
    }

    function renderMonthlyChart(monthlyData) {
        const wrap = root.querySelector('[data-monthly-chart-wrap]');
        const empty = root.querySelector('[data-monthly-empty]');
        const canvas = document.getElementById('monthly-expenses-chart');
        if (!wrap || !empty || !canvas) return;

        const hasActivity = monthlyData.some((m) => m.share_cents > 0 || m.paid_cents > 0);
        wrap.classList.toggle('hidden', !hasActivity);
        empty.classList.toggle('hidden', hasActivity);

        if (monthlyChartInstance) {
            monthlyChartInstance.destroy();
            monthlyChartInstance = null;
        }
        if (!hasActivity || typeof window.Chart !== 'function') return;

        monthlyChartInstance = new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels: monthlyData.map((m) => m.label),
                datasets: [
                    {
                        label: 'Your share',
                        data: monthlyData.map((m) => Number(m.share_decimal)),
                        backgroundColor: '#4F46E5',
                        borderRadius: 6,
                    },
                    {
                        label: 'Paid by you',
                        data: monthlyData.map((m) => Number(m.paid_decimal)),
                        backgroundColor: '#CBD5E1',
                        borderRadius: 6,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, usePointStyle: true } },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { callback: (val) => currencyPrefix + Number(val).toFixed(0) },
                        grid: { color: '#F1F5F9' },
                    },
                    x: { grid: { display: false } },
                },
            },
        });
    }

    function renderGroupChart(groupData) {
        const wrap = root.querySelector('[data-group-chart-wrap]');
        const empty = root.querySelector('[data-group-empty]');
        const canvas = document.getElementById('group-spending-chart');
        if (!wrap || !empty || !canvas) return;

        const nonZero = groupData.filter((g) => g.total_spent_cents > 0);
        wrap.classList.toggle('hidden', nonZero.length === 0);
        empty.classList.toggle('hidden', nonZero.length > 0);

        if (groupChartInstance) {
            groupChartInstance.destroy();
            groupChartInstance = null;
        }
        if (nonZero.length === 0 || typeof window.Chart !== 'function') return;

        groupChartInstance = new window.Chart(canvas, {
            type: 'doughnut',
            data: {
                labels: nonZero.map((g) => `${g.group_name} (${g.currency_code})`),
                datasets: [
                    {
                        data: nonZero.map((g) => Number(g.total_spent_decimal)),
                        backgroundColor: nonZero.map((_, i) => CHART_COLORS[i % CHART_COLORS.length]),
                        borderWidth: 2,
                        borderColor: '#FFFFFF',
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, usePointStyle: true } },
                },
            },
        });
    }

    function renderBalances(items) {
        const list = root.querySelector('[data-balances-list]');
        const empty = root.querySelector('[data-balances-empty]');
        list.innerHTML = '';
        empty.classList.toggle('hidden', items.length > 0);

        items.forEach((b) => {
            const li = document.createElement('li');
            li.className = 'flex items-center justify-between gap-3 py-3';

            const left = document.createElement('div');
            left.className = 'min-w-0';

            const title = document.createElement('a');
            title.href = `${groupsUrl}/${b.group_id}`;
            title.className = 'block truncate font-medium text-slate-900 hover:text-indigo-600 hover:underline';
            title.textContent = b.direction === 'you_owe'
                ? `You owe ${b.other_name}`
                : `${b.other_name} owes you`;

            const sub = document.createElement('p');
            sub.className = 'truncate text-xs text-slate-500';
            sub.textContent = b.group_name;

            left.appendChild(title);
            left.appendChild(sub);

            const amt = document.createElement('span');
            amt.className = `shrink-0 font-semibold tabular-nums ${
                b.direction === 'you_owe' ? 'text-rose-700' : 'text-emerald-700'
            }`;
            amt.textContent = b.amount_formatted;

            li.appendChild(left);
            li.appendChild(amt);
            list.appendChild(li);
        });
    }

    function renderRecentExpenses(items) {
        const list = root.querySelector('[data-recent-expenses]');
        const empty = root.querySelector('[data-expenses-empty]');
        list.innerHTML = '';
        empty.classList.toggle('hidden', items.length > 0);

        items.forEach((exp) => {
            const li = document.createElement('li');
            li.className = 'flex items-start justify-between gap-3 py-3';

            const left = document.createElement('div');
            left.className = 'min-w-0';

            const link = document.createElement('a');
            link.href = `${groupsUrl}/${exp.group_id}`;
            link.className = 'block truncate font-medium text-slate-900 hover:text-indigo-600 hover:underline';
            link.textContent = exp.description;

            const meta = document.createElement('p');
            meta.className = 'truncate text-xs text-slate-500';
            if (exp.is_pool_expense || exp.paid_by === null) {
                meta.textContent = `${exp.group_name} · Paid from Group Balance · ${exp.date_formatted}`;
            } else {
                const payerLabel = exp.paid_by_me ? 'You' : exp.paid_by_name;
                meta.textContent = `${exp.group_name} · Paid by ${payerLabel} · ${exp.date_formatted}`;
            }

            left.appendChild(link);
            left.appendChild(meta);

            const right = document.createElement('div');
            right.className = 'shrink-0 text-right';

            const amt = document.createElement('p');
            amt.className = 'font-semibold tabular-nums text-slate-900';
            amt.textContent = exp.amount_formatted;
            right.appendChild(amt);

            if (exp.user_share_formatted) {
                const share = document.createElement('p');
                share.className = 'text-xs tabular-nums text-indigo-700';
                share.textContent = `Share ${exp.user_share_formatted}`;
                right.appendChild(share);
            }

            li.appendChild(left);
            li.appendChild(right);
            list.appendChild(li);
        });
    }

    function renderRecentSettlements(items) {
        const list = root.querySelector('[data-recent-settlements]');
        const empty = root.querySelector('[data-settlements-empty]');
        list.innerHTML = '';
        empty.classList.toggle('hidden', items.length > 0);

        items.forEach((s) => {
            const li = document.createElement('li');
            li.className = 'flex items-start justify-between gap-3 py-3';

            const left = document.createElement('div');
            left.className = 'min-w-0';

            const link = document.createElement('a');
            link.href = `${groupsUrl}/${s.group_id}`;
            link.className = 'block truncate font-medium text-slate-900 hover:text-indigo-600 hover:underline';
            const fromText = s.paid_by_me ? 'You' : s.paid_by_name;
            const toText = s.paid_to_me ? 'you' : s.paid_to_name;
            link.textContent = `${fromText} paid ${toText}`;

            const meta = document.createElement('p');
            meta.className = 'truncate text-xs text-slate-500';
            meta.textContent = `${s.group_name} · ${s.date_formatted}`;

            left.appendChild(link);
            left.appendChild(meta);

            const amt = document.createElement('span');
            amt.className = 'shrink-0 font-semibold tabular-nums text-slate-900';
            amt.textContent = s.amount_formatted;

            li.appendChild(left);
            li.appendChild(amt);
            list.appendChild(li);
        });
    }

    function renderIndividualExpenses(items) {
        const list = root.querySelector('[data-recent-individual]');
        const empty = root.querySelector('[data-individual-empty]');
        if (!list || !empty) return;

        list.innerHTML = '';
        empty.classList.toggle('hidden', items.length > 0);

        const typeLabels = { fine: 'Fine', penalty: 'Penalty', extra_bill: 'Extra bill', custom: 'Custom' };

        items.forEach((ie) => {
            const li = document.createElement('li');
            li.className = 'flex items-start justify-between gap-3 py-3';

            const left = document.createElement('div');
            left.className = 'min-w-0';

            const link = document.createElement('a');
            link.href = `${groupsUrl}/${ie.group_id}`;
            link.className = 'block truncate font-medium text-slate-900 hover:text-indigo-600 hover:underline';
            const badge = typeLabels[ie.expense_type] || 'Charge';
            link.textContent = `${badge}: ${ie.description}`;

            const meta = document.createElement('p');
            meta.className = 'truncate text-xs text-slate-500';
            meta.textContent = `${ie.group_name} · ${ie.expense_date}`;

            left.appendChild(link);
            left.appendChild(meta);

            const amt = document.createElement('span');
            amt.className = 'shrink-0 font-semibold tabular-nums text-rose-700';
            amt.textContent = ie.amount_formatted;

            li.appendChild(left);
            li.appendChild(amt);
            list.appendChild(li);
        });
    }

    async function loadDashboard() {
        setState('loading');
        if (refreshBtn) refreshBtn.disabled = true;

        try {
            const data = await window.SplitMate.request(`${endpoint}?months=${currentMonths}`);
            renderStats(data.stats || {});
            renderMonthlyChart(data.monthly_chart || []);
            renderGroupChart(data.group_chart || []);
            renderBalances(data.balances || []);
            renderRecentExpenses(data.recent_expenses || []);
            renderRecentSettlements(data.recent_settlements || []);
            renderIndividualExpenses(data.recent_individual_expenses || []);
            setState('ready');
        } catch (error) {
            setState('error', error.message);
        } finally {
            if (refreshBtn) refreshBtn.disabled = false;
        }
    }

    rangeButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const next = parseInt(btn.getAttribute('data-months') || '6', 10);
            if (next !== currentMonths) {
                currentMonths = next;
                updateRangeButtons();
                loadDashboard();
            }
        });
    });

    refreshBtn?.addEventListener('click', loadDashboard);
    retryBtn?.addEventListener('click', loadDashboard);

    updateRangeButtons();
    loadDashboard();
})();
