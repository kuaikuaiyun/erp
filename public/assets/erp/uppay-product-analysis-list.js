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


    const year = filter.querySelector('[data-shortcut-year]');
    const months = filter.querySelectorAll('[data-month]');
    const metrics = root.querySelectorAll('[data-metric]');
    const views = root.querySelectorAll('[data-report-view]');
    const pickers = [];
    function updateSearchHint() {
        const hint = filter.elements.search_type.selectedOptions[0]?.dataset.hint || '';
        filter.elements.q.placeholder = hint;
        filter.elements.q.title = hint;
    }
    filter.elements.search_type.addEventListener('change', updateSearchHint);

    function buildPicker(select) {
        const picker = document.createElement('details');
        picker.className = 'flt-picker';
        picker.innerHTML = '<summary></summary><div class="flt-picker-panel"><input type="search"><div class="flt-picker-options"></div></div>';
        const summary = picker.querySelector('summary');
        const input = picker.querySelector('input');
        const options = picker.querySelector('.flt-picker-options');
        input.placeholder = root.dataset.search;
        input.setAttribute('aria-label', root.dataset.search);
        select.hidden = true;
        select.after(picker);
        const refresh = () => {
            summary.textContent = select.selectedOptions[0]?.textContent ?? select.options[0].textContent;
            summary.setAttribute('aria-disabled', String(select.disabled));
            picker.open = false;
        };
        function render() {
            const keyword = input.value.toLocaleLowerCase().trim();
            const nodes = [];
            for (const option of select.options) {
                if (option.hidden) continue;
                if (!option.textContent.toLocaleLowerCase().includes(keyword)) continue;
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = option.textContent;
                button.dataset.value = option.value;
                button.setAttribute('aria-pressed', String(option.selected));
                nodes.push(button);
            }
            options.replaceChildren(...nodes);
            if (!nodes.length) options.textContent = root.dataset.noResults;
        }
        picker.addEventListener('toggle', () => {
            if (!picker.open) return;
            if (select.disabled) {
                picker.open = false;
                return;
            }
            pickers.forEach(other => { if (other.picker !== picker) other.picker.open = false; });
            input.value = '';
            render();
            input.focus();
        });
        input.addEventListener('input', render);
        picker.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                picker.open = false;
                summary.focus();
            }
            if (event.key === 'Enter' && event.target === input) {
                event.preventDefault();
                options.querySelector('button')?.click();
            }
        });
        options.addEventListener('click', event => {
            const option = event.target.closest('button');
            if (!option) return;
            select.value = option.dataset.value;
            select.dispatchEvent(new Event('change', {bubbles: true}));
            refresh();
            summary.focus();
        });
        return {picker, refresh};
    }
    filter.querySelectorAll('[data-search-filter]').forEach(select => pickers.push(buildPicker(select)));
    function syncCategories() {
        const {category, tag, services} = filter.elements;
        const hidden = new Set();
        for (const option of category.options) {
            const service = option.dataset.service;
            option.hidden = (services.value === 'exclude' && service === '1')
                || (services.value === 'only' && service === '0');
            if (option.hidden) hidden.add(option.value);
        }
        if (hidden.has(category.value)) category.value = '';
        for (const option of tag.options) {
            const parent = option.dataset.parent;
            option.hidden = parent !== undefined && (hidden.has(parent) || (category.value !== '' && parent !== category.value));
        }
        if (tag.selectedOptions[0]?.hidden) tag.value = '';
        pickers.forEach(({refresh}) => refresh());
    }
    filter.addEventListener('change', event => {
        if (['category', 'services'].includes(event.target.name)) syncCategories();
    });
    document.addEventListener('click', event => {
        pickers.forEach(({picker}) => { if (!picker.contains(event.target)) picker.open = false; });
    });

    function monthRange(month) {
        const prefix = year.value + '-' + String(month).padStart(2, '0');
        return [prefix + '-01', prefix + '-' + new Date(Date.UTC(Number(year.value), month, 0)).getUTCDate()];
    }

    function highlightMonths() {
        months.forEach(button => {
            const [start, end] = monthRange(Number(button.dataset.month));
            button.setAttribute('aria-pressed', String(filter.elements.from.value === start && filter.elements.to.value === end));
        });
    }

    function applyMonth(month) {
        const [from, to] = monthRange(month);
        filter.elements.from.value = from;
        filter.elements.to.value = to;
        highlightMonths();
        filter.requestSubmit();
    }
    months.forEach(button => button.addEventListener('click', () => applyMonth(Number(button.dataset.month))));
    year.addEventListener('change', () => {
        const current = filter.querySelector('[data-month][aria-pressed="true"]');
        if (current) applyMonth(Number(current.dataset.month));
    });
    filter.addEventListener('input', event => {
        if (event.target.type === 'date') highlightMonths();
    });
    views.forEach(button => button.addEventListener('click', () => {
        const target = new URL(appliedUrl);
        target.searchParams.set('view', button.dataset.reportView);
        target.searchParams.delete('page');
        if (button.dataset.reportView !== 'products') target.searchParams.delete('tag');
        if (['categories', 'pending'].includes(button.dataset.reportView)) target.searchParams.delete('category');
        navigate(target, true);
    }));

    async function download(scope, ids = []) {
        const url = new URL(root.dataset.exportUrl);
        if (scope === 'report') url.search = appliedUrl.search;
        else url.searchParams.set('services', appliedUrl.searchParams.get('services') || 'exclude');
        const response = await fetch(url, {
            method: 'POST', headers: {'X-CSRF-TOKEN': root.dataset.token, 'Content-Type': 'application/json', Accept: 'application/json'},
            body: JSON.stringify({scope, ids}),
        });
        if (!response.ok || !response.headers.get('content-type')?.includes('spreadsheetml')) {
            throw new Error(root.dataset.exportFailed);
        }
        const filename = response.headers.get('content-disposition') || '';
        const link = document.createElement('a');
        link.download = decodeURIComponent(filename.match(/filename\*=utf-8''([^;]+)/i)?.[1]
            || filename.match(/filename="?([^";]+)/i)?.[1] || 'uppay.xlsx');
        link.href = URL.createObjectURL(await response.blob());
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 30000);
    }
    root.downloadProducts = download;
    root.querySelector('[data-export-report]').addEventListener('click', async event => {
        const button = event.currentTarget;
        button.disabled = true;
        try {
            await download('report');
        } catch {
            root.notifyProduct(root.dataset.exportFailed, 'error');
        } finally {
            button.disabled = false;
        }
    });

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
        ['q', 'search_type', 'from', 'to', 'category', 'tag', 'services', 'shop', 'owner', 'minimum', 'state'].forEach(key => {
            const value = params.get(key)?.trim();
            if (value) scope.set(key, value);
        });
        if (params.get('view') === 'pending') scope.set('view', 'pending');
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
            metrics.forEach(metric => { metric.textContent = result[metric.dataset.metric]; });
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
        root.dispatchEvent(new CustomEvent('products-loading'));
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
            metrics.forEach(metric => { metric.textContent = '—'; });
            rate.textContent = '—';
            note.textContent = root.dataset.totalsLoading;
            retryTotals.hidden = true;
        }
        const label = root.querySelector('[data-product-list-label]');
        label.textContent = '—';
        try {
            const result = await fetchData(root.dataset.listUrl, params, request.signal, root.dataset.listFailed);
            if (listRequest !== request) return;
            content.innerHTML = result.html;
            root.dispatchEvent(new CustomEvent('products-loaded', {detail: {scope}}));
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
        if (!appliedUrl.searchParams.get('view')) appliedUrl.searchParams.set('view', 'categories');
        const defaults = {view: 'categories', services: 'exclude', search_type: 'auto', sort: 'order_count', direction: 'desc', per_page: '50'};
        Array.from(filter.elements).forEach(field => {
            if (field.name) field.value = appliedUrl.searchParams.get(field.name) || defaults[field.name] || '';
        });
        updateSearchHint();
        const view = filter.elements.view.value;
        const reset = new URL(filter.action);
        reset.searchParams.set('view', view);
        root.querySelector('[data-product-list-reset]').href = reset.href;
        views.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.reportView === view)));
        filter.elements.tag.disabled = view === 'pending';
        filter.elements.category.disabled = view === 'pending';
        if (view === 'pending') {
            filter.elements.tag.value = '0';
            filter.elements.category.value = '0';
        }
        syncCategories();
        year.value = filter.elements.from.value.slice(0, 4) || root.dataset.year;
        if (!year.value) year.value = root.dataset.year;
        highlightMonths();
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
