/**
 * Settlement modal interaction, float-free amount validation,
 * and Fetch API recording with loading state and duplicate prevention.
 */
(function () {
    const modal = document.getElementById('settle-modal');
    if (!modal) return;

    const form = modal.querySelector('form[data-settlement-form]');
    const currency = form?.getAttribute('data-currency') || 'USD';
    const recipientSelect = modal.querySelector('[name="paid_to"]');
    const paidByInput = modal.querySelector('[name="paid_by"]');
    const amountInput = modal.querySelector('[name="amount"]');
    const dateInput = modal.querySelector('[name="settlement_date"]');
    const amountHelp = document.getElementById('settle_amount_help');
    const previewEl = modal.querySelector('[data-settle-preview]');
    const alertBox = modal.querySelector('[data-settle-alert]');
    const submitBtn = modal.querySelector('[data-settle-submit]');
    const spinner = modal.querySelector('[data-settle-spinner]');
    const submitLabel = modal.querySelector('[data-settle-label]');

    const SYMBOLS = { USD: '$', CAD: 'CA$', AUD: 'A$', EUR: '€', GBP: '£', BDT: '৳', INR: '₹' };
    let lastTrigger = null;
    let isSubmitting = false;

    function parsePositiveCents(raw) {
        const trimmed = String(raw || '').trim();
        if (!/^\d+(?:\.\d{1,2})?$/.test(trimmed)) return null;
        const parts = trimmed.split('.');
        const wholeStr = parts[0].replace(/^0+/, '') || '0';
        if (wholeStr.length > 6) return null;
        const fracStr = (parts[1] || '').padEnd(2, '0');
        const cents = parseInt(wholeStr, 10) * 100 + parseInt(fracStr, 10);
        return cents >= 1 && cents <= 99999999 ? cents : null;
    }

    function toDecimal(cents) {
        return `${Math.floor(cents / 100)}.${String(cents % 100).padStart(2, '0')}`;
    }

    function formatMoney(cents) {
        const whole = String(Math.floor(cents / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        const frac = String(cents % 100).padStart(2, '0');
        const prefix = SYMBOLS[currency] || currency + ' ';
        return `${prefix}${whole}.${frac}`;
    }

    function selectedOptionMeta() {
        const opt = recipientSelect?.selectedOptions[0];
        if (!opt) return { fromId: '', fromName: 'Member', maxCents: 0, name: '' };
        return {
            fromId: opt.getAttribute('data-from-id') || '',
            fromName: opt.getAttribute('data-from-name') || 'Member',
            maxCents: parseInt(opt.getAttribute('data-max-cents') || '0', 10),
            name: opt.getAttribute('data-name') || 'member',
        };
    }

    function setError(input, errorId, message) {
        const el = document.getElementById(errorId);
        if (el) {
            el.textContent = message;
            el.classList.toggle('hidden', !message);
        }
        if (input) {
            input.setAttribute('aria-invalid', message ? 'true' : 'false');
            input.classList.toggle('border-rose-500', !!message);
            input.classList.toggle('border-slate-300', !message);
        }
        return !message;
    }

    function syncRecipient(prefillAmount) {
        const { fromId, maxCents } = selectedOptionMeta();
        if (paidByInput && fromId) paidByInput.value = fromId;
        if (amountHelp) amountHelp.textContent = `Max ${formatMoney(maxCents)}`;
        if (prefillAmount && amountInput) {
            amountInput.value = toDecimal(maxCents);
        }
        updatePreview();
    }

    function updatePreview() {
        if (!previewEl) return;
        const { fromName, maxCents, name } = selectedOptionMeta();
        const cents = parsePositiveCents(amountInput?.value);

        if (cents === null || cents > maxCents) {
            previewEl.textContent = `Enter an amount up to ${formatMoney(maxCents)} for ${fromName} to pay ${name}.`;
            return;
        }
        const remaining = maxCents - cents;
        previewEl.textContent = `${fromName} pays ${name} ${formatMoney(cents)} · remaining after: ${formatMoney(remaining)}`;
    }

    function openModal(trigger, targetUserId, fromUserId) {
        lastTrigger = trigger;
        if (targetUserId && recipientSelect) {
            const matchIndex = Array.from(recipientSelect.options).findIndex((opt) => (
                opt.value === String(targetUserId)
                && (!fromUserId || opt.getAttribute('data-from-id') === String(fromUserId))
            ));
            if (matchIndex >= 0) {
                recipientSelect.selectedIndex = matchIndex;
            } else {
                recipientSelect.value = String(targetUserId);
            }
        }
        syncRecipient(true);
        setError(amountInput, 'settle_amount_error', '');
        setError(dateInput, 'settle_date_error', '');
        if (alertBox) alertBox.classList.add('hidden');

        modal.classList.remove('hidden');
        modal.classList.add('flex');
        amountInput?.focus();
    }

    function closeModal() {
        if (isSubmitting) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        if (lastTrigger && typeof lastTrigger.focus === 'function') {
            lastTrigger.focus();
        }
    }

    document.querySelectorAll('[data-open-settle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            openModal(btn, btn.getAttribute('data-settle-to'), btn.getAttribute('data-settle-from'));
        });
    });

    modal.querySelectorAll('[data-close-settle]').forEach((btn) => {
        btn.addEventListener('click', closeModal);
    });

    modal.addEventListener('click', (event) => {
        if (event.target === modal) closeModal();
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });

    recipientSelect?.addEventListener('change', () => syncRecipient(true));
    amountInput?.addEventListener('input', updatePreview);

    if (form && window.SplitMate) {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (isSubmitting) return;

            if (alertBox) alertBox.classList.add('hidden');
            const { maxCents } = selectedOptionMeta();
            const cents = parsePositiveCents(amountInput?.value);

            let valid = true;
            let amtErr = '';
            if (cents === null) {
                amtErr = 'Enter a valid amount greater than 0.00 (max 2 decimal places).';
            } else if (cents > maxCents) {
                amtErr = `Amount cannot exceed ${formatMoney(maxCents)}.`;
            }
            if (!setError(amountInput, 'settle_amount_error', amtErr)) valid = false;

            const dateErr = !/^\d{4}-\d{2}-\d{2}$/.test(dateInput?.value || '') ? 'Please enter a valid date.' : '';
            if (!setError(dateInput, 'settle_date_error', dateErr)) valid = false;

            if (!valid) return;

            isSubmitting = true;
            if (submitBtn) submitBtn.disabled = true;
            if (spinner) spinner.classList.remove('hidden');
            if (submitLabel) submitLabel.textContent = 'Recording…';

            try {
                const data = await window.SplitMate.request(form.action, {
                    method: 'POST',
                    body: JSON.stringify({
                        paid_by: paidByInput ? paidByInput.value : '',
                        paid_to: recipientSelect.value,
                        amount: amountInput.value.trim(),
                        settlement_date: dateInput.value,
                        submission_token: form.querySelector('[name="submission_token"]')?.value || '',
                    }),
                });
                window.location.href = data.redirect;
            } catch (error) {
                const fields = error.payload?.error?.fields || {};
                setError(recipientSelect, 'settle_paid_to_error', fields.paid_to || fields.paid_by || '');
                setError(amountInput, 'settle_amount_error', fields.amount || '');
                setError(dateInput, 'settle_date_error', fields.settlement_date || '');

                if (alertBox) {
                    alertBox.textContent = error.message || 'Could not record settlement.';
                    alertBox.classList.remove('hidden');
                }
                isSubmitting = false;
                if (submitBtn) submitBtn.disabled = false;
                if (spinner) spinner.classList.add('hidden');
                if (submitLabel) submitLabel.textContent = 'Record settlement';
            }
        });
    }
})();
