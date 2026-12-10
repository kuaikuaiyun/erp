(function () {
    const root = document.querySelector('[data-uppay-products][data-list-url]');
    if (!root) return;

    const filter = root.querySelector('[data-product-list-filter]');
    const content = root.querySelector('[data-product-list-content]');
    const loading = root.querySelector('[data-product-list-loading]');
    const error = root.querySelector('[data-product-list-error]');
    const errorMessage = root.querySelector('[data-product-list-error-message]');
    const rate = root.querySelector('[data-product-totals-rate]');
    const note = root.querySelector('[data-product-totals-note]');
    const retryTotals = root.querySelector('[data-product-totals-retry]');
    let appliedUrl;
    let listRequest;
    let totalsRequest;
    let totalsScope;
    let totalsLoadedAt = 0;

    async function fetchData(endpoint, params, signal, failure) {
        const url = new URL(endpoint, window.location.origin);
        url.search = params.toString();
        const response = await fetch(url, {
            headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            signal,
            cache: 'no-store',
        });
        if (response.status === 422) {
            const payload = await response.json();
            throw new Error(Object.values(payload.errors || {})[0]?.[0] || failure);
        }
        if (!response.ok || response.redirected || !response.headers.get('content-type')?.includes('application/json')) {
            throw new Error(failure);
        }
        return response.json();
    }

    function scopeFor(params) {
        const scope = new URLSearchParams();
        ['q', 'from', 'to'].forEach(key => {
            const value = params.get(key)?.trim();
            if (value) scope.set(key, value);
        });
        return scope.toString();
    }

    async function loadTotals() {
        if (Date.now() - totalsLoadedAt < 45000 || totalsRequest) return;
        const request = new AbortController();
        totalsRequest = request;
        note.textContent = root.dataset.totalsLoading;
        retryTotals.hidden = true;
        try {
            const result = await fetchData(root.dataset.totalsUrl, new URLSearchParams(totalsScope), request.signal, root.dataset.totalsFailed);
            if (totalsRequest !== request) return;
            rate.textContent = result.rate;
            note.textContent = result.note;
            totalsLoadedAt = Date.now();
        } catch {
            if (totalsRequest !== request) return;
            note.textContent = root.dataset.totalsFailed;
            retryTotals.hidden = false;
        } finally {
            if (totalsRequest === request) totalsRequest = null;
        }
    }

    async function loadList(restoreFocus) {
        listRequest?.abort();
        const request = new AbortController();
        listRequest = request;
        content.hidden = true;
        content.setAttribute('aria-busy', 'true');
        loading.hidden = false;
        error.hidden = true;
        const params = appliedUrl.searchParams;
        const scope = scopeFor(params);
        if (scope !== totalsScope) {
            totalsRequest?.abort();
            totalsRequest = null;
            totalsScope = scope;
            totalsLoadedAt = 0;
            rate.textContent = '—';
            note.textContent = root.dataset.totalsLoading;
            retryTotals.hidden = true;
        }
        const total = root.querySelector('[data-product-list-total]');
        const label = root.querySelector('[data-product-list-label]');
        total.textContent = label.textContent = '—';
        try {
            const result = await fetchData(root.dataset.listUrl, params, request.signal, root.dataset.listFailed);
            if (listRequest !== request) return;
            content.innerHTML = result.html;
            total.textContent = result.total;
            label.textContent = result.label;
            content.hidden = false;
            if (restoreFocus) content.focus();
        } catch (failure) {
            if (listRequest !== request) return;
            errorMessage.textContent = failure instanceof TypeError || failure instanceof SyntaxError
                ? root.dataset.listFailed : failure.message;
            error.hidden = false;
            if (restoreFocus) error.querySelector('button').focus();
        } finally {
            if (listRequest === request) {
                loading.hidden = true;
                content.setAttribute('aria-busy', 'false');
                listRequest = null;
                loadTotals();
            }
        }
    }

    function navigate(url, push, restoreFocus = false) {
        appliedUrl = new URL(url, window.location.origin);
        if (push && appliedUrl.href !== window.location.href) history.pushState(null, '', appliedUrl);
        const defaults = {sort: 'order_count', direction: 'desc', per_page: '50'};
        Array.from(filter.elements).forEach(field => {
            if (field.name) field.value = appliedUrl.searchParams.get(field.name) || defaults[field.name] || '';
        });
        loadList(restoreFocus);
    }

    root.addEventListener('submit', event => {
        const form = event.target;
        if (form !== filter && !content.contains(form)) return;
        event.preventDefault();
        const url = new URL(form.action);
        url.search = '';
        new FormData(form).forEach((value, key) => {
            if (value.trim()) url.searchParams.set(key, value.trim());
        });
        navigate(url, true, form !== filter);
    });
    root.addEventListener('change', event => {
        if (event.target.matches('[data-product-page-size]')) event.target.form.requestSubmit();
    });
    root.addEventListener('click', event => {
        if (event.target.closest('[data-product-list-retry]')) loadList(true);
        if (event.target.closest('[data-product-totals-retry]')) loadTotals();
        const link = event.target.closest('a');
        if (!link || (!content.contains(link) && !link.matches('[data-product-list-reset]'))
            || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
        event.preventDefault();
        navigate(link.href, true, content.contains(link));
    });
    window.addEventListener('popstate', () => navigate(window.location.href, false));
    navigate(window.location.href, false);
})();
