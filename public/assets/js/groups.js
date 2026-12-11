/**
 * Group pages: client-side validation, confirmations, character counters
 * and adding members with the Fetch API.
 *
 * Every rule here is repeated on the server (Validator / GroupService);
 * this file only improves the experience.
 */
(function () {
    function showFieldError(input, errorEl, message) {
        if (!errorEl) return;
        errorEl.textContent = message;
        errorEl.classList.toggle('hidden', message === '');
        input.setAttribute('aria-invalid', message ? 'true' : 'false');
        input.classList.toggle('border-rose-500', message !== '');
        input.classList.toggle('border-slate-300', message === '');
    }

    // Confirmation prompts for destructive actions (leave, remove).
    document.addEventListener('submit', (event) => {
        const form = event.target;
        const message = form.getAttribute && form.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    // Live character counters.
    document.querySelectorAll('[data-char-count]').forEach((field) => {
        const counter = document.getElementById(field.getAttribute('data-char-count'));
        const max = parseInt(field.getAttribute('maxlength') || '0', 10);
        const update = () => { if (counter) counter.textContent = `${field.value.length}/${max}`; };
        field.addEventListener('input', update);
        update();
    });

    // Create / edit group validation (mirrors Validator::validateGroup).
    document.querySelectorAll('form[data-group-form]').forEach((form) => {
        const name = form.querySelector('[name="name"]');
        const description = form.querySelector('[name="description"]');

        const validateName = () => {
            const value = name.value.trim();
            let message = '';
            if (!value) message = 'Group name is required.';
            else if (value.length < 2 || value.length > 100) message = 'Group name must be between 2 and 100 characters.';
            showFieldError(name, document.getElementById('name_error'), message);
            return message === '';
        };

        const validateDescription = () => {
            const message = description.value.trim().length > 500 ? 'Description must be 500 characters or fewer.' : '';
            showFieldError(description, document.getElementById('description_error'), message);
            return message === '';
        };

        name.addEventListener('blur', validateName);
        description.addEventListener('blur', validateDescription);

        form.addEventListener('submit', (event) => {
            const nameOk = validateName();
            const descriptionOk = validateDescription();
            if (!nameOk || !descriptionOk) {
                event.preventDefault();
                (nameOk ? description : name).focus();
            }
        });
    });

    // Delete group: enable the button only when the typed name matches.
    document.querySelectorAll('form[data-delete-group]').forEach((form) => {
        const expected = form.getAttribute('data-group-name');
        const input = form.querySelector('[name="confirm_name"]');
        const button = form.querySelector('button[type="submit"]');
        const sync = () => { button.disabled = input.value.trim() !== expected; };
        input.addEventListener('input', sync);
        sync();
    });

    // Add member with Fetch; falls back to a normal form post without JS.
    const addForm = document.querySelector('form[data-add-member]');
    if (!addForm || !window.SplitMate) return;

    const emailInput = addForm.querySelector('[name="email"]');
    const effectiveInput = addForm.querySelector('[name="effective_from"]');
    const errorEl = document.getElementById('member_email_error');
    const statusEl = addForm.querySelector('[data-add-member-status]');
    const submitButton = addForm.querySelector('button[type="submit"]');
    const list = document.querySelector('[data-member-list]');
    const template = document.getElementById('member-row-template');

    function initials(name) {
        return name.trim().split(/\s+/).slice(0, 2).map((part) => part.charAt(0).toUpperCase()).join('') || '?';
    }

    function appendMemberRow(member) {
        if (!template || !list) return;
        const row = template.content.firstElementChild.cloneNode(true);
        row.querySelector('[data-field="initials"]').textContent = initials(member.full_name);
        row.querySelector('[data-field="full_name"]').textContent = member.full_name; // textContent: no HTML injection
        row.querySelector('[data-field="email"]').textContent = member.email;
        const effEl = row.querySelector('[data-field="effective_from"]');
        if (effEl && member.effective_from) {
            effEl.textContent = `Effective from ${member.effective_from}`;
        }
        row.querySelectorAll('form[data-action-template]').forEach((form) => {
            form.action = form.getAttribute('data-action-template').replace('__USER_ID__', String(member.user_id));
        });
        list.appendChild(row);

        const countEl = document.querySelector('[data-member-count]');
        const labelEl = document.querySelector('[data-member-label]');
        if (countEl) {
            const count = parseInt(countEl.textContent, 10) + 1;
            countEl.textContent = String(count);
            if (labelEl) labelEl.textContent = count === 1 ? 'member' : 'members';
        }
    }

    addForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        statusEl.classList.add('hidden');

        const email = emailInput.value.trim();
        const effective_from = effectiveInput ? effectiveInput.value.trim() : '';
        if (!email) {
            showFieldError(emailInput, errorEl, 'Email address is required.');
            emailInput.focus();
            return;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) || email.length > 255) {
            showFieldError(emailInput, errorEl, 'Please enter a valid email address.');
            emailInput.focus();
            return;
        }
        showFieldError(emailInput, errorEl, '');

        submitButton.disabled = true;
        submitButton.textContent = 'Adding…';

        try {
            const data = await window.SplitMate.request(addForm.action, {
                method: 'POST',
                body: JSON.stringify({ email, effective_from }),
            });
            appendMemberRow(data.member);
            emailInput.value = '';
            statusEl.textContent = data.message;
            statusEl.classList.remove('hidden');
        } catch (error) {
            const fieldMessage = error.payload?.error?.fields?.email || error.payload?.error?.fields?.effective_from;
            showFieldError(emailInput, errorEl, fieldMessage || error.message || 'Could not add the member. Please try again.');
            emailInput.focus();
        } finally {
            submitButton.disabled = false;
            submitButton.textContent = 'Add';
        }
    });
})();

// Group Details Tab Navigation (Overview / Transactions / Members / Reports)
(function () {
    const root = document.querySelector('[data-group-tabs-root]');
    if (!root) return;

    const tabs = Array.from(root.querySelectorAll('[data-tab-target]'));
    const panels = Array.from(root.querySelectorAll('[data-tab-panel]'));
    if (!tabs.length || !panels.length) return;

    function activateTab(targetName, updateHash) {
        const valid = tabs.some((t) => t.getAttribute('data-tab-target') === targetName);
        const active = valid ? targetName : 'overview';

        tabs.forEach((tab) => {
            const isActive = tab.getAttribute('data-tab-target') === active;
            tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
            tab.setAttribute('tabindex', isActive ? '0' : '-1');
        });

        panels.forEach((panel) => {
            const isMatch = panel.getAttribute('data-tab-panel') === active;
            panel.hidden = !isMatch;
            panel.classList.toggle('hidden', !isMatch);
        });

        if (updateHash && history.replaceState) {
            history.replaceState(null, '', '#' + active);
        }
    }

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => {
            activateTab(tab.getAttribute('data-tab-target'), true);
        });

        tab.addEventListener('keydown', (e) => {
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
            e.preventDefault();
            const nextIndex = e.key === 'ArrowRight'
                ? (index + 1) % tabs.length
                : (index - 1 + tabs.length) % tabs.length;
            tabs[nextIndex].focus();
            activateTab(tabs[nextIndex].getAttribute('data-tab-target'), true);
        });
    });

    const hash = window.location.hash.replace('#', '');
    const params = new URLSearchParams(window.location.search);
    if (hash && tabs.some((t) => t.getAttribute('data-tab-target') === hash)) {
        activateTab(hash, false);
    } else if (params.has('q') || params.has('page')) {
        activateTab('transactions', false);
    } else {
        activateTab('overview', false);
    }

    // Member Deposit History Modal
    const modal = document.getElementById('member-history-modal');
    const modalTitle = document.getElementById('member-history-modal-title');
    const modalList = document.getElementById('member-history-modal-list');
    if (modal && modalTitle && modalList) {
        let lastTrigger = null;
        const closeModal = () => {
            modal.hidden = true;
            modal.classList.add('hidden');
            if (lastTrigger) lastTrigger.focus();
        };

        document.querySelectorAll('[data-member-history-btn]').forEach((btn) => {
            btn.addEventListener('click', () => {
                lastTrigger = btn;
                const name = btn.getAttribute('data-member-name') || 'Member';
                let items = [];
                try {
                    items = JSON.parse(btn.getAttribute('data-member-history') || '[]');
                } catch (_) {
                    items = [];
                }

                modalTitle.textContent = `${name} — Deposit History`;
                modalList.innerHTML = '';

                if (!items.length) {
                    const empty = document.createElement('li');
                    empty.className = 'py-6 text-center text-slate-500';
                    empty.textContent = 'No deposits recorded.';
                    modalList.appendChild(empty);
                } else {
                    items.forEach((item) => {
                        const li = document.createElement('li');
                        li.className = 'flex items-center justify-between gap-3 py-3';

                        const left = document.createElement('div');
                        const dateEl = document.createElement('p');
                        dateEl.className = 'font-medium text-slate-900 tabular-nums';
                        dateEl.textContent = item.date + (item.method ? ` · ${item.method}` : '');
                        left.appendChild(dateEl);

                        if (item.note) {
                            const noteEl = document.createElement('p');
                            noteEl.className = 'text-xs text-slate-500';
                            noteEl.textContent = item.note;
                            left.appendChild(noteEl);
                        }

                        const amtEl = document.createElement('span');
                        amtEl.className = 'font-semibold tabular-nums text-emerald-700';
                        amtEl.textContent = item.amount;

                        li.appendChild(left);
                        li.appendChild(amtEl);
                        modalList.appendChild(li);
                    });
                }

                modal.hidden = false;
                modal.classList.remove('hidden');
            });
        });

        modal.querySelectorAll('[data-close-history-modal]').forEach((el) => {
            el.addEventListener('click', closeModal);
        });
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeModal();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !modal.hidden) closeModal();
        });
    }
})();
