(() => {
    'use strict';

    const table = document.querySelector('[data-store-order-sync]');
    if (!table) return;

    const pending = new Set();

    function show(button, status, message, active = false) {
        const note = button.parentElement.querySelector('[data-store-sync-message]');
        button.disabled = active;
        button.textContent = active ? message : table.dataset.refresh;
        note.textContent = active ? '' : message;
        note.dataset.status = status;
    }

    async function request(url, method) {
        const response = await fetch(url, {
            method,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': table.dataset.csrf },
            signal: AbortSignal.timeout(15000),
        });
        if (response.status === 403) {
            return { status: 'failed', active: false, message: table.dataset.forbidden };
        }
        if (!response.ok) throw new Error();
        const data = await response.json();
        if (typeof data.active !== 'boolean' || typeof data.message !== 'string') throw new Error();

        return data;
    }

    async function poll(button) {
        while (true) {
            await new Promise(resolve => setTimeout(resolve, 3000));
            const result = await request(button.dataset.statusUrl, 'GET');
            const message = result.status === 'idle' ? table.dataset.statusUnavailable : result.message;
            show(button, result.status === 'idle' ? 'failed' : result.status, message, result.active);
            if (!result.active) return;
        }
    }

    async function sync(button, start) {
        if (pending.has(button)) return;
        pending.add(button);
        try {
            if (start) {
                show(button, 'queued', table.dataset.queued, true);
                const result = await request(button.dataset.startUrl, 'POST');
                show(button, result.status, result.message, result.active);
                if (!result.active) return;
            }
            await poll(button);
        } catch {
            show(button, 'failed', start ? table.dataset.retry : table.dataset.statusUnavailable);
        } finally {
            pending.delete(button);
        }
    }

    table.addEventListener('click', event => {
        const button = event.target.closest('[data-store-sync-button]');
        if (button) sync(button, true);
    });
    table.querySelectorAll('[data-store-sync-button][data-active="1"]').forEach(button => sync(button, false));
})();
