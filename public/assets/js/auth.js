/**
 * Client-side authentication and profile form validation + UX helpers.
 * Mirrors the server-side rules in app/Helpers/Validator.php.
 */
(function () {
    const NAME_REGEX = /^[\p{L}\s'-]+$/u;
    const EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    function validateName(value) {
        const trimmed = value.trim();
        if (!trimmed) return 'Full name is required.';
        if (trimmed.length < 2 || trimmed.length > 100) {
            return 'Full name must be between 2 and 100 characters.';
        }
        if (!NAME_REGEX.test(trimmed)) {
            return 'Full name may only contain letters, spaces, hyphens, and apostrophes.';
        }
        return '';
    }

    function validateEmail(value) {
        const trimmed = value.trim();
        if (!trimmed) return 'Email address is required.';
        if (trimmed.length > 255 || !EMAIL_REGEX.test(trimmed)) {
            return 'Please enter a valid email address.';
        }
        return '';
    }

    function validateStrongPassword(value) {
        if (!value) return 'Password is required.';
        if (
            value.length < 8 ||
            !/[A-Z]/.test(value) ||
            !/[a-z]/.test(value) ||
            !/[0-9]/.test(value)
        ) {
            return 'Password must be at least 8 characters with one uppercase letter, one lowercase letter, and one digit.';
        }
        return '';
    }

    function setFieldError(input, message) {
        const errorId = input.getAttribute('aria-describedby')?.split(' ')[0];
        const errorEl = errorId ? document.getElementById(errorId) : null;

        if (message) {
            input.setAttribute('aria-invalid', 'true');
            input.classList.remove('border-slate-300', 'focus:border-indigo-500');
            input.classList.add('border-rose-500');
            if (errorEl) {
                errorEl.textContent = message;
                errorEl.classList.remove('hidden');
            }
            return false;
        }

        input.setAttribute('aria-invalid', 'false');
        input.classList.remove('border-rose-500');
        input.classList.add('border-slate-300', 'focus:border-indigo-500');
        if (errorEl) {
            errorEl.textContent = '';
            errorEl.classList.add('hidden');
        }
        return true;
    }

    function updateStrengthChecklist(input) {
        const targetId = input.getAttribute('data-strength-target');
        const list = targetId ? document.getElementById(targetId) : null;
        if (!list) return;

        const val = input.value;
        const checks = {
            length: val.length >= 8,
            upper: /[A-Z]/.test(val),
            lower: /[a-z]/.test(val),
            digit: /[0-9]/.test(val),
        };

        Object.entries(checks).forEach(([rule, passed]) => {
            const item = list.querySelector(`[data-rule="${rule}"]`);
            if (!item) return;
            const label = item.textContent.replace(/^[\u2713\u25CB]\s*/, '');
            item.textContent = (passed ? '\u2713 ' : '\u25CB ') + label;
            item.classList.toggle('text-emerald-700', passed);
            item.classList.toggle('text-slate-500', !passed);
        });
    }

    function validateField(formType, input) {
        const form = input.form;
        const name = input.name;
        const val = input.value;

        if (name === 'full_name') return setFieldError(input, validateName(val));
        if (name === 'email') return setFieldError(input, validateEmail(val));

        if (formType === 'login' && name === 'password') {
            return setFieldError(input, val ? '' : 'Please enter your password.');
        }

        if (name === 'current_password') {
            return setFieldError(input, val ? '' : 'Please enter your current password.');
        }

        if (name === 'password' || name === 'new_password') {
            return setFieldError(input, validateStrongPassword(val));
        }

        if (name === 'confirm_password') {
            const primary = form.querySelector('input[name="password"], input[name="new_password"]');
            if (!val) return setFieldError(input, 'Please confirm your password.');
            if (primary && val !== primary.value) {
                return setFieldError(input, 'Passwords do not match.');
            }
            return setFieldError(input, '');
        }

        return true;
    }

    // Password visibility toggles
    document.querySelectorAll('[data-toggle-password]').forEach((button) => {
        button.addEventListener('click', () => {
            const target = document.getElementById(button.getAttribute('data-toggle-password'));
            if (!target) return;
            const isHidden = target.type === 'password';
            target.type = isHidden ? 'text' : 'password';
            button.textContent = isHidden ? 'Hide' : 'Show';
            button.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
        });
    });

    // Live password rules indicator
    document.querySelectorAll('[data-strength-target]').forEach((input) => {
        input.addEventListener('input', () => updateStrengthChecklist(input));
    });

    // Blur + submit validation
    document.querySelectorAll('form[data-validate-form]').forEach((form) => {
        const formType = form.getAttribute('data-validate-form');
        const inputs = Array.from(form.querySelectorAll('input[name]')).filter((el) => el.type !== 'hidden');

        inputs.forEach((input) => {
            input.addEventListener('blur', () => validateField(formType, input));
        });

        form.addEventListener('submit', (event) => {
            let firstInvalid = null;
            let allValid = true;

            inputs.forEach((input) => {
                if (!validateField(formType, input)) {
                    allValid = false;
                    if (!firstInvalid) firstInvalid = input;
                }
            });

            if (!allValid) {
                event.preventDefault();
                if (firstInvalid) firstInvalid.focus();
            }
        });
    });

    // Loading state during Google OAuth redirect
    document.querySelectorAll('[data-google-auth-btn]').forEach((el) => {
        const setBusy = () => {
            el.setAttribute('aria-busy', 'true');
            el.classList.add('opacity-75', 'pointer-events-none');
            const label = el.querySelector('[data-google-auth-label]');
            if (label) {
                label.textContent = 'Connecting to Google...';
            }
        };

        if (el.tagName === 'BUTTON' && el.form) {
            el.form.addEventListener('submit', setBusy);
        } else {
            el.addEventListener('click', setBusy);
        }
    });
})();
