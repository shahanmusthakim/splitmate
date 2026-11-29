/**
 * SplitMate foundation client helpers.
 * Automatically attaches the session CSRF token to Fetch API requests.
 */
window.SplitMate = {
    csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    },

    async request(url, options = {}) {
        const method = (options.method || 'GET').toUpperCase();
        const headers = new Headers(options.headers || {});
        headers.set('Accept', 'application/json');

        if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
            headers.set('X-CSRF-Token', this.csrfToken());
        }

        if (options.body && !(options.body instanceof FormData) && !headers.has('Content-Type')) {
            headers.set('Content-Type', 'application/json');
        }

        const response = await fetch(url, {
            ...options,
            method,
            headers,
            credentials: 'same-origin',
        });

        const payload = await response.json();
        if (!response.ok || !payload.success) {
            const msg = payload?.error?.message || 'Request failed.';
            const err = new Error(msg);
            err.payload = payload;
            err.status = response.status;
            throw err;
        }

        return payload.data;
    },
};
