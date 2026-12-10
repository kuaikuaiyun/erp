(function () {
    const dialog = document.querySelector('[data-product-detail]');
    if (!dialog) return;

    const root = dialog.closest('[data-uppay-products]');
    const tabs = Array.from(dialog.querySelectorAll('[data-product-detail-tab]'));
    const panels = dialog.querySelectorAll('[data-product-detail-panel]');
    const region = dialog.querySelector('[data-product-detail-scroll]');
    const loading = dialog.querySelector('[data-product-detail-loading]');
    const error = dialog.querySelector('[data-product-detail-error]');
    const errorMessage = dialog.querySelector('[data-product-detail-error-message]');
    let sourceUrl;
    let trigger;
    let activeTab;
    let request;
    let state = {};

    function cancelRequest() {
        request?.abort();
        request = null;
        loading.hidden = true;
        region.setAttribute('aria-busy', 'false');
    }

    function selectTab(tab) {
        activeTab = tab;
        dialog.dataset.activeTab = tab;
        tabs.forEach(button => {
            const selected = button.dataset.productDetailTab === tab;
            button.setAttribute('aria-selected', String(selected));
            button.tabIndex = selected ? 0 : -1;
        });
        const current = state[tab] ??= {page: 1, perPage: 10, keyword: '', loaded: false};
        load(current);
    }

    async function load(current) {
        cancelRequest();
        error.hidden = true;
        const panel = dialog.querySelector('[data-product-detail-panel="' + activeTab + '"]');
        const restoreFocus = panel.contains(document.activeElement)
            || document.activeElement === dialog.querySelector('[data-product-detail-retry]');
        panels.forEach(element => { element.hidden = true; });
        if (current.loaded) {
            panel.hidden = false;
            return;
        }

        const pending = new AbortController();
        request = pending;
        loading.hidden = false;
        region.setAttribute('aria-busy', 'true');
        const url = new URL(sourceUrl, window.location.origin);
        url.searchParams.set('tab', activeTab);
        if (activeTab !== 'overview') {
            url.searchParams.set('page', current.page);
            url.searchParams.set('per_page', current.perPage);
            if (current.keyword) url.searchParams.set('keyword', current.keyword);
        }

        try {
            const response = await fetch(url, {
                headers: {Accept: 'application/json'},
                credentials: 'same-origin',
                cache: 'no-store',
                signal: pending.signal,
            });
            const payload = await response.json();
            if (request !== pending || !dialog.open) return;
            if (!response.ok || typeof payload.html !== 'string') {
                throw new Error(response.status === 404 && payload.message ? payload.message : errorMessage.dataset.fallback);
            }
            panel.innerHTML = payload.html;
            panel.hidden = false;
            current.loaded = true;
            if (restoreFocus) panel.focus();
        } catch (failure) {
            if (request !== pending || !dialog.open) return;
            errorMessage.textContent = failure instanceof SyntaxError || failure instanceof TypeError
                ? errorMessage.dataset.fallback : failure.message;
            error.hidden = false;
            if (restoreFocus) dialog.querySelector('[data-product-detail-retry]').focus();
        } finally {
            if (request === pending) cancelRequest();
        }
    }

    function update(values) {
        const current = state[activeTab];
        Object.assign(current, values, {loaded: false});
        load(current);
    }

    root.addEventListener('click', event => {
        const button = event.target.closest('[data-product-detail-url]');
        if (!button) return;
        trigger = button;
        sourceUrl = button.dataset.productDetailUrl;
        cancelRequest();
        state = {};
        panels.forEach(panel => panel.replaceChildren());
        dialog.querySelector('[data-product-detail-title]').textContent = button.dataset.productTitle;
        dialog.querySelector('[data-product-detail-source]').textContent =
            [button.dataset.productStore, button.dataset.productPlatform].filter(Boolean).join(' · ');
        const image = dialog.querySelector('[data-product-detail-image]');
        const imageUrl = button.closest('tr')?.querySelector('.uppay-product-label img')?.getAttribute('src');
        image.parentElement.hidden = !imageUrl;
        image.alt = button.dataset.productTitle;
        if (imageUrl) image.src = imageUrl;
        else image.removeAttribute('src');
        dialog.showModal();
        selectTab('overview');
        tabs[0].focus();
    });

    dialog.addEventListener('click', event => {
        const tab = event.target.closest('[data-product-detail-tab]');
        const page = event.target.closest('[data-product-detail-page]');
        if (tab) selectTab(tab.dataset.productDetailTab);
        else if (page && !page.disabled) update({page: Number(page.dataset.productDetailPage)});
        else if (event.target.closest('[data-product-detail-retry]')) load(state[activeTab]);
        else if (event.target.closest('[data-product-detail-close]')) dialog.close();
    });
    dialog.addEventListener('keydown', event => {
        const index = tabs.indexOf(event.target);
        if (index === -1 || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const positions = {ArrowLeft: (index + tabs.length - 1) % tabs.length,
            ArrowRight: (index + 1) % tabs.length, Home: 0, End: tabs.length - 1};
        tabs[positions[event.key]].focus();
    });
    dialog.addEventListener('change', event => {
        if (event.target.matches('[data-product-detail-size]')) update({page: 1, perPage: Number(event.target.value)});
    });
    dialog.addEventListener('submit', event => {
        event.preventDefault();
        const form = event.target;
        if (form.matches('[data-product-detail-filter]')) update({page: 1, keyword: form.elements.keyword.value.trim()});
        if (form.matches('[data-product-detail-jump]')) update({page: form.elements.page.valueAsNumber});
    });
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        cancelRequest();
        trigger?.focus();
    });
})();
