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

    function drawTrend(panel) {
        const canvas = panel.querySelector('[data-dispute-chart]');
        if (!canvas) return;
        const points = [...panel.querySelectorAll('[data-period-from]')].filter(p => p.dataset.periodFrom).reverse();
        if (!points.length) return;
        canvas.hidden = false;
        const width = canvas.clientWidth;
        const height = canvas.clientHeight;
        const scale = window.devicePixelRatio || 1;
        canvas.width = width * scale;
        canvas.height = height * scale;
        const ctx = canvas.getContext('2d');
        ctx.scale(scale, scale);
        ctx.font = '12px sans-serif';
        const max = Math.max(1, Math.ceil(Math.max(...points.map(p => Number(p.dataset.rate)))));
        const plotHeight = height - 46;
        ctx.textAlign = 'right';
        for (let i = 0; i <= 4; i++) {
            const y = 16 + i * plotHeight / 4;
            ctx.fillStyle = '#607a8f';
            ctx.fillText((max * (4 - i) / 4) + '%', 51, y + 4);
            ctx.fillStyle = '#e1eaf1';
            ctx.fillRect(60, y, width - 100, 1);
        }
        const markers = points.map((point, index) => ({
            x: 60 + (width - 104) * (points.length === 1 ? 0.5 : index / (points.length - 1)),
            y: 16 + (1 - Number(point.dataset.rate) / max) * plotHeight,
            label: point.dataset.periodLabel.split(' ')[0],
        }));
        ctx.strokeStyle = '#1884bf';
        ctx.lineWidth = 2;
        ctx.beginPath();
        markers.forEach(point => ctx.lineTo(point.x, point.y));
        ctx.stroke();
        ctx.textAlign = 'center';
        let lastLabel = -100;
        markers.forEach(({x, y, label}) => {
            ctx.fillStyle = '#1884bf';
            ctx.beginPath();
            ctx.arc(x, y, 3.5, 0, 2 * Math.PI);
            ctx.fill();
            if (x - lastLabel >= 85) {
                ctx.fillStyle = '#607a8f';
                ctx.fillText(label, x, height - 8);
                lastLabel = x;
            }
        });
    }
    window.addEventListener('resize', () => {
        if (dialog.open && activeTab === 'trend') drawTrend(dialog);
    });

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
            drawTrend(panel);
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
            if (current.unit) url.searchParams.set('unit', current.unit);
            if (current.period) {
                if (current.period.from) {
                    url.searchParams.set('period_from', current.period.from);
                    url.searchParams.set('period_to', current.period.to);
                } else {
                    url.searchParams.set('undated', '1');
                }
            }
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
            drawTrend(panel);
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
        tabs.forEach(tab => {
            tab.hidden = button.dataset.kind === 'tag' && ['sources', 'history'].includes(tab.dataset.productDetailTab);
        });
        dialog.showModal();
        selectTab('overview');
        tabs[0].focus();
    });

    dialog.addEventListener('click', event => {
        const tab = event.target.closest('[data-product-detail-tab]');
        const page = event.target.closest('[data-product-detail-page]');
        const period = event.target.closest('[data-period-from]');
        const unit = event.target.closest('[data-period-unit]');
        if (period) {
            state.orders = {page: 1, perPage: 10, period: {from: period.dataset.periodFrom, to: period.dataset.periodTo}};
            selectTab('orders');
            return;
        }
        if (unit) update({unit: unit.dataset.periodUnit, page: 1});
        else if (event.target.closest('[data-period-clear]')) update({period: null, page: 1});
        else if (tab) selectTab(tab.dataset.productDetailTab);
        else if (page && !page.disabled) update({page: Number(page.dataset.productDetailPage)});
        else if (event.target.closest('[data-product-detail-retry]')) load(state[activeTab]);
        else if (event.target.closest('[data-product-detail-close]')) dialog.close();
    });
    dialog.addEventListener('keydown', event => {
        const visible = tabs.filter(tab => !tab.hidden);
        const index = visible.indexOf(event.target);
        if (index === -1 || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const positions = {ArrowLeft: (index + visible.length - 1) % visible.length,
            ArrowRight: (index + 1) % visible.length, Home: 0, End: visible.length - 1};
        visible[positions[event.key]].focus();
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
