// never throws, always returns { ok, status, data }
async function apiRequest(method, url, body) {
    const options = { method, headers: { 'Content-Type': 'application/json' } };

    if (method !== 'GET') {
        options.body = JSON.stringify(body || {});
    }

    try {
        const response = await fetch(url, options);
        const data = await response.json().catch(() => ({}));
        return { ok: response.ok, status: response.status, data };
    } catch (error) {
        return { ok: false, status: 0, data: { error: 'Could not reach the server' } };
    }
}

const api = {
    health:      ()     => apiRequest('GET',  '/api/core/health'),
    me:          ()     => apiRequest('GET',  '/api/core/me'),
    register:    (form) => apiRequest('POST', '/api/core/register', form),
    login:       (form) => apiRequest('POST', '/api/core/login', form),
    logout:      ()     => apiRequest('POST', '/api/core/logout'),
    house:       ()     => apiRequest('GET',  '/api/core/house'),
    createHouse: (form) => apiRequest('POST', '/api/core/house', form),
    joinHouse:   (form) => apiRequest('POST', '/api/core/house/join', form),

    changeNickname: (form) => apiRequest('POST', '/api/core/settings/nickname', form),

    subscriptions:      ()     => apiRequest('GET',  '/api/core/subscriptions'),
    addSubscription:    (form) => apiRequest('POST', '/api/core/subscriptions', form),
    editSubscription:   (form) => apiRequest('POST', '/api/core/subscriptions/edit', form),
    cancelSubscription: (form) => apiRequest('POST', '/api/core/subscriptions/cancel', form),

    payments:       ()     => apiRequest('GET',  '/api/core/payments'),
    markPaid:       (form) => apiRequest('POST', '/api/core/payments/paid', form),
    undoPaid:       (form) => apiRequest('POST', '/api/core/payments/undo', form),
    paymentHistory: (id)   => apiRequest('GET',  `/api/core/payments/history?subscription_id=${id}`),

    toggleUsage: (form) => apiRequest('POST', '/api/core/usage/toggle', form),
    cancelFlags: ()     => apiRequest('GET',  '/api/insights/cancel-flags'),
    balances:    ()     => apiRequest('GET',  '/api/insights/balances'),
    shameBoard:  ()     => apiRequest('GET',  '/api/insights/shame-board'),
    spending:    ()     => apiRequest('GET',  '/api/insights/spending'),
    feed:        (since) => apiRequest('GET',  `/api/insights/feed?since=${since}`),
};
