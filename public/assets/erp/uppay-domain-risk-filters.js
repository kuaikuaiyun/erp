(function () {
    const page = document.querySelector('[data-risk-page]');
    if (!page) return;
    let panel = page.querySelector('[data-risk-source-id]');
    const collator = new Intl.Collator('zh-CN', {numeric: true});
    const viewRevision = (section) => section.dataset.riskScopeId
        ? section.dataset.riskSourceId + ':' + section.dataset.riskScopeId : section.dataset.riskSourceId;

    function initializeDates(panel) {
        const container = panel.querySelector('[data-risk-period]');
        if (!container) return;
        const preset = container.querySelector('select');
        const from = container.querySelector('[name="order_from"]');
        const to = container.querySelector('[name="order_to"]');
        const validate = () => {
            to.setCustomValidity(from.value && to.value && from.value > to.value ? '结束日期不能早于开始日期。' : '');
        };
        preset.addEventListener('change', () => {
            if (!preset.value) return;
            from.value = preset.value;
            to.value = to.max;
            validate();
        });
        container.addEventListener('input', (event) => {
            if (event.target === preset) return;
            preset.value = '';
            validate();
        });
        from.form.addEventListener('formdata', ({formData}) => {
            if (from.value === from.min && to.value === to.max) {
                formData.delete(from.name);
                formData.delete(to.name);
            }
        });
    }

    function initializeFacets(panel) {
        initializeDates(panel);
        const links = JSON.parse(panel.querySelector('[data-risk-facet-data]').textContent);
        const container = panel.querySelector('[data-risk-facets]');
        const selects = Array.from(container.querySelectorAll('[data-risk-facet]'));
        const labels = Object.fromEntries(selects.map((select) => [
            select.name, new Map(Array.from(select.options, (option) => [option.value, option.textContent])),
        ]));
        const refresh = () => {
            const active = selects.map((select) => [select.name, select.value]).filter(([, value]) => value !== '');
            for (const select of selects) {
                const selected = select.value;
                const possible = new Set(links
                    .filter((link) => active.every(([field, value]) => field === select.name || link[field] === value))
                    .map((link) => link[select.name]).filter(Boolean));
                if (selected) possible.add(selected);
                const values = Array.from(possible).sort((a, b) =>
                    collator.compare(labels[select.name].get(a) || a, labels[select.name].get(b) || b));
                select.replaceChildren(new Option(labels[select.name].get(''), ''), ...values.map((value) =>
                    new Option(labels[select.name].get(value) || value, value, false, value === selected)));
            }
        };
        selects.forEach((select) => select.addEventListener('change', refresh));
        refresh();
    }

    initializeFacets(panel);
    window.jQuery?.(page).tooltip?.({selector: '[data-risk-column-help]', container: 'body', placement: 'top'});

    page.addEventListener('change', (event) => {
        if (event.target.matches('[data-risk-dimension], [data-risk-page-size]')) {
            event.target.form.requestSubmit();
        }
    });

    const formValues = () => JSON.stringify(Array.from(panel.querySelectorAll('form'),
        (form) => Array.from(new FormData(form))));
    let appliedValues = formValues();
    function canRefresh() {
        const selection = window.getSelection();
        return !document.hidden && !document.querySelector('dialog[open]')
            && !page.matches(':active') && !page.querySelector('input:focus, select:focus')
            && !page.querySelector('[data-risk-column-help]:hover, [data-risk-column-help]:focus')
            && !(selection && !selection.isCollapsed && panel.contains(selection.anchorNode))
            && formValues() === appliedValues;
    }
    let checking = false;

    function replaceResults(nextPanel) {
        // Keep a selected filter visible even if the new batch has no matching alerts.
        panel.querySelectorAll('#risk-account, #risk-currency, [data-risk-facet]').forEach((select) => {
            if (!select.value || panel.dataset.riskScopeId !== nextPanel.dataset.riskScopeId) return;
            const next = nextPanel.querySelector('#' + select.id);
            if (!Array.from(next.options).some((option) => option.value === select.value)) {
                next.add(select.selectedOptions[0].cloneNode(true));
            }
            next.value = select.value;
        });
        initializeFacets(nextPanel);

        const references = panel.querySelector('.risk-section');
        const nextReferences = nextPanel.querySelector('.risk-section');
        if (references && nextReferences) nextReferences.open = references.open;

        const scrollPositions = ['.risk-references', '.risk-results'].map((selector) => {
            const current = panel.querySelector(selector);
            return [nextPanel.querySelector(selector), current?.scrollLeft ?? 0, current?.scrollTop ?? 0];
        });
        const active = document.activeElement;
        let nextFocus;
        if (panel.contains(active)) {
            nextFocus = active.id && nextPanel.querySelector('#' + CSS.escape(active.id));
            if (active.matches('a[href]')) {
                nextFocus = Array.from(nextPanel.querySelectorAll('a[href]')).find((link) => link.href === active.href);
            }
            if (active.matches('summary')) nextFocus = nextReferences?.querySelector('summary');
            nextFocus ||= nextPanel.querySelector('.risk-results');
        }

        const {scrollX, scrollY} = window;
        panel.replaceWith(nextPanel);
        panel = nextPanel;
        appliedValues = formValues();
        nextFocus?.focus({preventScroll: true});
        for (const [table, left, top] of scrollPositions) {
            table?.scrollTo({left, top, behavior: 'instant'});
        }
        window.scrollTo({left: scrollX, top: scrollY, behavior: 'instant'});
    }

    async function checkForNewResults() {
        if (checking || !canRefresh()) return;
        checking = true;
        const url = new URL(window.location.href);
        try {
            const response = await fetch(url, {
                method: 'HEAD', cache: 'no-store', signal: AbortSignal.timeout(8000),
            });
            const revision = response.headers.get('X-Uppay-Risk-View-Revision') || response.headers.get('X-Uppay-Risk-Source-Id');
            if (!response.ok || !revision || revision === viewRevision(panel) || !canRefresh()) return;

            const update = await fetch(url, {
                headers: {'X-Uppay-Risk-Refresh': '1'}, cache: 'no-store', signal: AbortSignal.timeout(8000),
            });
            if (update.status === 422 && url.searchParams.has('order_from')) {
                // The bill date advanced and moved the selected dates outside this menu.
                url.searchParams.delete('order_from');
                url.searchParams.delete('order_to');
                url.searchParams.delete('page');
                if (canRefresh()) window.location.replace(url.href);
                return;
            }
            if (!update.ok || update.redirected) return;

            const template = document.createElement('template');
            template.innerHTML = await update.text();
            const nextPanel = template.content.querySelector('[data-risk-source-id]');
            if (!nextPanel || viewRevision(nextPanel) === viewRevision(panel)
                || window.location.href !== url.href || !canRefresh()) return;

            replaceResults(nextPanel);
            const currentPage = url.searchParams.get('page');
            const updatedPage = nextPanel.dataset.riskPageNumber;
            if (currentPage && Number(currentPage) !== Number(updatedPage)) {
                url.searchParams.set('page', updatedPage);
                window.history.replaceState(window.history.state, '', url);
            }
        } catch (_) {
            // Keep the current results until the next check succeeds.
        } finally {
            checking = false;
        }
    }

    window.setInterval(checkForNewResults, 30000);
    window.setInterval(() => {
        if (panel.querySelector('[data-risk-date-pending]')) checkForNewResults();
    }, 5000);
    document.addEventListener('visibilitychange', checkForNewResults);
    window.addEventListener('pageshow', checkForNewResults);

    const dialog = page.querySelector('[data-risk-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    page.addEventListener('click', (event) => {
        const link = event.target.closest('.risk-results [data-risk-open]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const template = link.parentElement.querySelector('template');
        if (!template) return;
        event.preventDefault();
        dialog.replaceChildren(template.content.cloneNode(true));
        dialog.showModal();
    });
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog || event.target.closest('[data-risk-close]')) dialog.close();
    });
    dialog.addEventListener('close', checkForNewResults);
})();
