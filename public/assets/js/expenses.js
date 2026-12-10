/**
 * Expense form validation, float-free integer-cent live split preview,
 * and Fetch API actions (submit expense + delete expense).
 */
(function () {
    const SYMBOLS = {
        USD: '$',
        CAD: 'CA$',
        AUD: 'A$',
        EUR: '€',
        GBP: '£',
        BDT: '৳',
        INR: '₹',
    };

    /** Parse decimal string into positive integer cents without floating-point math. */
    function parsePositiveCents(raw) {
        const trimmed = String(raw || '').trim();
        if (!/^\d+(?:\.\d{1,2})?$/.test(trimmed)) return null;

        const parts = trimmed.split('.');
        const wholeStr = parts[0].replace(/^0+/, '') || '0';
        if (wholeStr.length > 6) return null;

        const fracStr = (parts[1] || '').padEnd(2, '0');
        const cents = parseInt(wholeStr, 10) * 100 + parseInt(fracStr, 10);
        if (cents < 1 || cents > 99999999) return null;
        return cents;
    }

    function formatMoney(cents, currencyCode) {
        const whole = String(Math.floor(cents / 100));
        const frac = String(cents % 100).padStart(2, '0');
        const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        const prefix = SYMBOLS[currencyCode] || currencyCode + ' ';
        return `${prefix}${grouped}.${frac}`;
    }

    function setFieldError(input, errorId, message) {
        const errorEl = document.getElementById(errorId);
        if (errorEl) {
            errorEl.textContent = message;
            errorEl.classList.toggle('hidden', !message);
        }
        if (input) {
            input.setAttribute('aria-invalid', message ? 'true' : 'false');
            input.classList.toggle('border-rose-500', !!message);
            input.classList.toggle('border-slate-300', !message);
        }
        return !message;
    }

    // ------------------------------------------------------------------
    // 1. Add / Edit Expense Form + Live Split Preview + Fetch Submit
    // ------------------------------------------------------------------
    const expenseForm = document.querySelector('form[data-expense-form]');
    if (expenseForm) {
        const currency = expenseForm.getAttribute('data-currency') || 'USD';
        const eligibleUrl = expenseForm.getAttribute('data-eligible-url') || '';
        const descInput = expenseForm.querySelector('[name="description"]');
        const amountInput = expenseForm.querySelector('[name="amount"]');
        const dateInput = expenseForm.querySelector('[name="expense_date"]');
        const categoryInput = expenseForm.querySelector('[name="category"]');
        const paidByInput = expenseForm.querySelector('[name="paid_by"]');
        const checkboxes = Array.from(expenseForm.querySelectorAll('input[name="participants[]"]'));
        const memberRows = Array.from(expenseForm.querySelectorAll('[data-member-row]'));
        const lateNotice = expenseForm.querySelector('[data-late-joiner-notice]');
        const alertBox = expenseForm.querySelector('[data-form-alert]');
        const submitBtn = expenseForm.querySelector('[data-submit-btn]');
        const spinner = expenseForm.querySelector('[data-spinner]');
        const submitLabel = expenseForm.querySelector('[data-submit-label]');

        const previewList = expenseForm.querySelector('[data-preview-list]');
        const previewCount = expenseForm.querySelector('[data-preview-count]');
        const previewTotal = expenseForm.querySelector('[data-preview-total]');

        function selectedCheckboxes() {
            return checkboxes.filter((cb) => !cb.disabled && cb.checked);
        }

        function updatePreview() {
            const selected = selectedCheckboxes();
            if (previewCount) {
                previewCount.textContent = `${selected.length} selected`;
            }

            const cents = parsePositiveCents(amountInput.value);
            if (!previewList || !previewTotal) return;

            if (cents === null || selected.length === 0 || cents < selected.length) {
                previewList.innerHTML = '';
                const li = document.createElement('li');
                li.className = 'py-3 text-slate-500';
                li.textContent = cents !== null && selected.length > 0 && cents < selected.length
                    ? `Amount must be at least ${formatMoney(selected.length, currency)} for ${selected.length} participants.`
                    : 'Enter an amount and pick participants to preview each share.';
                previewList.appendChild(li);
                previewTotal.textContent = cents !== null ? formatMoney(cents, currency) : '--';
                return;
            }

            const count = selected.length;
            const base = Math.floor(cents / count);
            const remainder = cents % count;

            previewList.innerHTML = '';
            selected.forEach((cb, index) => {
                const share = base + (index < remainder ? 1 : 0);
                const li = document.createElement('li');
                li.className = 'flex items-center justify-between py-2.5';

                const nameSpan = document.createElement('span');
                nameSpan.className = 'truncate pr-3 text-slate-700';
                nameSpan.textContent = cb.getAttribute('data-participant-name') || 'Member';

                const amtSpan = document.createElement('span');
                amtSpan.className = 'shrink-0 font-medium tabular-nums text-slate-900';
                amtSpan.textContent = formatMoney(share, currency);

                li.appendChild(nameSpan);
                li.appendChild(amtSpan);
                previewList.appendChild(li);
            });

            previewTotal.textContent = `${formatMoney(cents, currency)} ✓`;
        }

        function validateAll() {
            let valid = true;

            const desc = descInput.value.trim();
            let descErr = '';
            if (!desc) descErr = 'Description is required.';
            else if (desc.length < 2 || desc.length > 255) descErr = 'Description must be between 2 and 255 characters.';
            if (!setFieldError(descInput, 'description_error', descErr)) valid = false;

            const selected = selectedCheckboxes();
            const cents = parsePositiveCents(amountInput.value);
            const poolLimitCents = parseInt(paidByInput.getAttribute('data-pool-limit-cents') || '0', 10);
            const payingFromPool = paidByInput.value === '';

            let amtErr = '';
            if (cents === null) {
                amtErr = 'Enter a valid amount between 0.01 and 999,999.99 (max 2 decimal places).';
            } else if (selected.length > 0 && cents < selected.length) {
                amtErr = `Amount must be at least ${formatMoney(selected.length, currency)} to split among ${selected.length} participants.`;
            } else if (payingFromPool && cents > poolLimitCents) {
                amtErr = `Amount exceeds available Group Balance (${formatMoney(poolLimitCents, currency)}).`;
            }
            if (!setFieldError(amountInput, 'amount_error', amtErr)) valid = false;

            const dateErr = !/^\d{4}-\d{2}-\d{2}$/.test(dateInput.value) ? 'Please enter a valid date.' : '';
            if (!setFieldError(dateInput, 'expense_date_error', dateErr)) valid = false;

            setFieldError(paidByInput, 'paid_by_error', '');

            const partErr = selected.length === 0 ? 'Select at least one participant.' : '';
            setFieldError(null, 'participants_error', partErr);
            if (partErr) valid = false;

            return valid;
        }

        function applyEligibility(eligibleIds) {
            const excludedNames = [];
            memberRows.forEach((row) => {
                const uid = parseInt(row.getAttribute('data-user-id') || '0', 10);
                const cb = row.querySelector('input[name="participants[]"]');
                const badge = row.querySelector('[data-late-joiner-badge]');
                const eligible = eligibleIds.has(uid);

                if (cb) {
                    if (!eligible) {
                        cb.checked = false;
                        cb.disabled = true;
                        excludedNames.push(cb.getAttribute('data-participant-name') || 'Member');
                    } else {
                        cb.disabled = false;
                    }
                }
                row.classList.toggle('opacity-60', !eligible);
                if (badge) badge.classList.toggle('hidden', eligible);
            });

            if (lateNotice) {
                if (excludedNames.length > 0) {
                    lateNotice.textContent = `Late-joiner rule applied: ${excludedNames.join(', ')} joined after this expense date and cannot be charged automatically.`;
                    lateNotice.classList.remove('hidden');
                } else {
                    lateNotice.textContent = '';
                    lateNotice.classList.add('hidden');
                }
            }
            updatePreview();
        }

        async function refreshEligibleMembers() {
            const dateVal = dateInput?.value || '';
            if (!/^\d{4}-\d{2}-\d{2}$/.test(dateVal)) return;

            const fallbackEligible = () => {
                const ids = new Set();
                memberRows.forEach((row) => {
                    const eff = row.getAttribute('data-effective-from') || '';
                    if (eff === '' || eff <= dateVal) {
                        ids.add(parseInt(row.getAttribute('data-user-id') || '0', 10));
                    }
                });
                applyEligibility(ids);
            };

            if (!eligibleUrl || !window.SplitMate) {
                fallbackEligible();
                return;
            }

            try {
                const res = await window.SplitMate.request(`${eligibleUrl}?date=${encodeURIComponent(dateVal)}`);
                const ids = new Set((res.members || []).map((m) => Number(m.user_id)));
                applyEligibility(ids);
            } catch (_err) {
                fallbackEligible();
            }
        }

        expenseForm.querySelector('[data-select-all]')?.addEventListener('click', () => {
            checkboxes.forEach((cb) => { if (!cb.disabled) cb.checked = true; });
            updatePreview();
        });

        expenseForm.querySelector('[data-select-none]')?.addEventListener('click', () => {
            checkboxes.forEach((cb) => { cb.checked = false; });
            updatePreview();
        });

        amountInput.addEventListener('input', updatePreview);
        dateInput?.addEventListener('change', refreshEligibleMembers);
        paidByInput.addEventListener('change', () => {
            if (amountInput.value.trim() !== '') validateAll();
        });
        checkboxes.forEach((cb) => cb.addEventListener('change', updatePreview));
        refreshEligibleMembers();

        if (window.SplitMate) {
            const originalText = submitLabel ? submitLabel.textContent : 'Save';
            expenseForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                if (alertBox) alertBox.classList.add('hidden');

                if (!validateAll()) return;

                if (submitBtn) submitBtn.disabled = true;
                if (spinner) spinner.classList.remove('hidden');
                if (submitLabel) submitLabel.textContent = 'Saving…';

                try {
                    const data = await window.SplitMate.request(expenseForm.action, {
                        method: 'POST',
                        body: JSON.stringify({
                            description: descInput.value.trim(),
                            amount: amountInput.value.trim(),
                            expense_date: dateInput.value,
                            category: categoryInput ? categoryInput.value : 'other',
                            paid_by: paidByInput.value,
                            participants: selectedCheckboxes().map((cb) => cb.value),
                        }),
                    });

                    window.location.href = data.redirect;
                } catch (error) {
                    const fields = error.payload?.error?.fields || {};
                    setFieldError(descInput, 'description_error', fields.description || '');
                    setFieldError(amountInput, 'amount_error', fields.amount || '');
                    setFieldError(dateInput, 'expense_date_error', fields.expense_date || '');
                    setFieldError(categoryInput, 'category_error', fields.category || '');
                    setFieldError(paidByInput, 'paid_by_error', fields.paid_by || '');
                    setFieldError(null, 'participants_error', fields.participants || '');

                    if (alertBox) {
                        alertBox.textContent = error.message || 'Could not save the expense.';
                        alertBox.classList.remove('hidden');
                    }
                    if (submitBtn) submitBtn.disabled = false;
                    if (spinner) spinner.classList.add('hidden');
                    if (submitLabel) submitLabel.textContent = originalText;
                }
            });
        }
    }

    // ------------------------------------------------------------------
    // 2. Delete Expense via Fetch on Group Details page
    // ------------------------------------------------------------------
    const statusBanner = document.querySelector('[data-expense-status]');

    function showExpenseStatus(message, isError) {
        if (!statusBanner) return;
        statusBanner.textContent = message;
        statusBanner.classList.remove('hidden', 'border-emerald-200', 'bg-emerald-50', 'text-emerald-700', 'border-rose-200', 'bg-rose-50', 'text-rose-700');
        if (isError) {
            statusBanner.classList.add('border-rose-200', 'bg-rose-50', 'text-rose-700');
        } else {
            statusBanner.classList.add('border-emerald-200', 'bg-emerald-50', 'text-emerald-700');
        }
    }

    document.querySelectorAll('form[data-delete-expense]').forEach((form) => {
        if (!window.SplitMate) return;

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const title = form.getAttribute('data-expense-title') || 'this expense';
            if (!window.confirm(`Reverse "${title}"? It will be excluded from active balances while preserving audit history and notifying members.`)) {
                return;
            }

            const btn = form.querySelector('button[type="submit"]');
            const expenseId = form.getAttribute('data-delete-expense');
            const row = document.querySelector(`[data-expense-row="${expenseId}"]`);

            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Reversing…';
            }

            try {
                const data = await window.SplitMate.request(form.action, { method: 'POST' });
                if (row) row.remove();
                showExpenseStatus(data.message || 'Expense reversed.', false);

                // Refresh page smoothly if list became empty or count changed so totals update accurately.
                window.setTimeout(() => window.location.reload(), 600);
            } catch (error) {
                showExpenseStatus(error.message || 'Could not reverse the expense.', true);
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = 'Reverse';
                }
            }
        });
    });
})();
