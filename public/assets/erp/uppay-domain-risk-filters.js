(function () {
    const data = document.querySelector('[data-risk-facet-data]');
    if (!data) return;
    const links = JSON.parse(data.textContent);
    const collator = new Intl.Collator('zh-CN', {numeric: true});
    document.querySelectorAll('[data-risk-facets]').forEach((container) => {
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
    });

    document.querySelectorAll('[data-risk-dimension], [data-risk-page-size]').forEach((select) => {
        select.addEventListener('change', () => select.form.requestSubmit());
    });
    const dialog = document.querySelector('[data-risk-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    document.querySelector('.risk-results')?.addEventListener('click', (event) => {
        const link = event.target.closest('[data-risk-open]');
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
})();
