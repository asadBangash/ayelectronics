function readCookie(name) {
    const match = document.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : '';
}

function csrfHeaders() {
    const xsrf = readCookie('XSRF-TOKEN');
    if (xsrf) return { 'X-XSRF-TOKEN': xsrf };
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? { 'X-CSRF-TOKEN': meta.getAttribute('content') } : {};
}

/** Same auth as the admin SPA: Passport laravel_token + X-XSRF-TOKEN (see lib/http.js). */
const BASE = '/api/copilot/';

async function request(method, path, body) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...csrfHeaders(),
    };
    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    const res = await fetch(BASE + path.replace(/^\//, ''), {
        method,
        credentials: 'same-origin',
        headers,
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });

    if (res.status === 401 || res.status === 419) {
        const err = new Error('Unauthenticated');
        err.status = res.status;
        throw err;
    }

    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const err = new Error(data.message || `HTTP ${res.status}`);
        err.status = res.status;
        err.data = data;
        throw err;
    }

    return data;
}

export default {
    bootstrap: () => request('GET', 'bootstrap'),
    chat: (payload) => request('POST', 'chat', payload),
    newConversation: () => request('POST', 'conversations', {}),
};