(() => {
    const root = document.querySelector('[data-payment-collection]');
    if (!root || root.dataset.ready) return;
    root.dataset.ready = '1';
    const find = selector => root.querySelector(selector);
    const projects = JSON.parse(find('[data-payment-projects]').textContent);
    const copy = JSON.parse(find('[data-payment-copy]').textContent);
    const form = find('.flt-filters');
    const table = find('[data-payment-rows]');
    const all = find('[data-payment-all]');
    const size = find('[data-payment-size]');
    const jump = find('[data-payment-jump] input');
    const dialog = find('dialog');
    const selected = new Set();
    const initial = new URLSearchParams(location.search);
    const allLabel = find('.flt-picker summary').textContent;
    let page = 1;
    let visible = [];
    let filtered = projects;
    let detailRequest;

    function element(tag, text, className) {
        const item = document.createElement(tag);
        if (text !== undefined) item.textContent = text ?? '—';
        if (className) item.className = className;
        return item;
    }

    function rate(success, denominator, reported) {
        if (denominator === null || success === null) return reported === null ? '—' : Number(reported).toFixed(2) + '% (' + copy.reported + ')';
        return (Number(denominator) ? (100 * success / denominator).toFixed(2) : '0.00') + '%';
    }

    function updateSelection() {
        const count = visible.filter(record => selected.has(record.key)).length;
        all.checked = count > 0 && count === visible.length;
        all.indeterminate = count > 0 && count < visible.length;
        all.disabled = !visible.length;
        find('[data-payment-clear]').disabled = !selected.size;
        find('[data-payment-selected]').textContent = copy.selected_count.replace('{count}', selected.size);
        find('[data-payment-stat="selected"]').textContent = selected.size;
        table.querySelectorAll('input').forEach(input => {
            input.checked = selected.has(input.value);
            input.closest('tr').dataset.selected = input.checked ? '1' : '0';
        });
    }

    function render() {
        const pageSize = Number(size.value);
        const pages = Math.ceil(filtered.length / pageSize);
        visible = filtered.slice((page - 1) * pageSize, page * pageSize);
        table.replaceChildren(...visible.map(record => {
            const row = element('tr');
            const checkbox = element('input');
            checkbox.type = 'checkbox';
            checkbox.value = record.key;
            checkbox.setAttribute('aria-label', record.name);
            const mark = element('td');
            mark.append(checkbox);
            const name = element('td', undefined, 'flt-name');
            name.append(element('strong', record.name), element('small', [record.channel, record.currency].filter(Boolean).join(' · ')));
            const state = element('td');
            const badge = element('span', copy.statuses[record.status], 'flt-status');
            badge.dataset.status = record.status === 'fresh' ? 'active' : record.status === 'uncollected' ? 'disabled' : 'pending';
            state.append(badge);
            const actions = element('td');
            if (record.id) {
                const detail = element('button', copy.detail, 'flt-row-action');
                detail.type = 'button';
                detail.onclick = () => showDetail(record);
                actions.append(detail);
            }
            row.append(mark, name, element('td', record.total), element('td', record.success),
                element('td', rate(record.success, record.rate_orders, record.reported_rate)), element('td', record.covered, 'flt-time'),
                element('td', record.received, 'flt-time'), state, actions);
            return row;
        }));
        const fresh = filtered.filter(record => record.status === 'fresh').length;
        find('[data-payment-stat="all"]').textContent = filtered.length;
        find('[data-payment-stat="fresh"]').textContent = fresh;
        find('[data-payment-stat="pending"]').textContent = filtered.length - fresh;
        find('[data-payment-total]').textContent = copy.projects_count.replace('{count}', filtered.length);
        find('[data-payment-page]').textContent = copy.page_label.replace('{page}', pages ? page : 0).replace('{pages}', pages);
        find('[data-payment-empty]').hidden = !!pages;
        find('[data-payment-prev]').disabled = page <= 1;
        find('[data-payment-next]').disabled = page >= pages;
        find('[data-payment-jump] button').disabled = !pages;
        jump.max = Math.max(1, pages);
        jump.value = '';
        find('.flt-table-scroll').scrollTop = 0;
        updateSelection();
    }

    function pickerLabels() {
        form.querySelectorAll('.flt-picker').forEach(picker => {
            const labels = Array.from(picker.querySelectorAll('input:checked')).filter(input => input.value)
                .map(input => input.closest('label').textContent.trim());
            picker.querySelector('summary').textContent = labels.join('、') || allLabel;
            picker.open = false;
        });
    }

    function query() {
        const values = new FormData(form);
        const channels = values.getAll('channel');
        const keyword = values.get('keyword').trim().toLocaleLowerCase();
        const status = values.get('status');
        if (values.get('day') !== form.elements.day.defaultValue) {
            location.assign(root.dataset.endpoint + '?' + new URLSearchParams(Array.from(values)).toString());
            return;
        }
        page = 1;
        filtered = projects.filter(record => (!channels.length || channels.includes(record.channel))
            && (!status || status === record.status) && record.name.toLocaleLowerCase().includes(keyword));
        pickerLabels();
        render();
    }

    async function showDetail(record) {
        detailRequest?.abort();
        const request = new AbortController();
        detailRequest = request;
        const panel = find('[data-payment-detail]');
        dialog.querySelector('h3').textContent = record.name;
        panel.textContent = copy.loading;
        dialog.showModal();
        try {
            const url = new URL(root.dataset.endpoint);
            url.searchParams.set('detail', record.id);
            const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: request.signal});
            if (!response.ok) throw new Error();
            const details = await response.json();
            if (!details.length) {
                panel.textContent = copy.detail_empty;
                return;
            }
            const detailTable = element('table');
            const header = detailTable.createTHead().insertRow();
            ['dimension', 'site', 'total', 'success', 'denominator', 'rate'].forEach(key => header.append(element('th', copy.columns[key])));
            const body = detailTable.createTBody();
            details.forEach(detail => {
                const row = body.insertRow();
                [copy.dimensions[detail.dimension], detail.site, detail.total_orders, detail.success_orders, detail.rate_orders,
                    rate(detail.success_orders, detail.rate_orders, detail.reported_rate)]
                    .forEach(value => row.append(element('td', value)));
            });
            panel.replaceChildren(detailTable);
        } catch {
            if (!request.signal.aborted) panel.textContent = copy.detail_error;
        }
    }

    form.querySelectorAll('[name="channel"],[name="status"]').forEach(input => {
        if (initial.has(input.name)) input.checked = initial.getAll(input.name).includes(input.value);
    });
    form.elements.keyword.value = initial.get('keyword') || '';
    form.onchange = event => {
        if (event.target.name === 'status') pickerLabels();
        if (event.target.name === 'channel') {
            const picker = event.target.closest('details');
            pickerLabels();
            picker.open = true;
        }
    };
    root.addEventListener('click', event => {
        form.querySelectorAll('details[open]').forEach(picker => {
            if (!picker.contains(event.target)) picker.open = false;
        });
    });
    form.onsubmit = event => { event.preventDefault(); query(); };
    form.onreset = () => setTimeout(() => { form.elements.day.value = form.elements.day.max; query(); }, 0);
    table.onchange = event => {
        if (event.target.checked) selected.add(event.target.value);
        else selected.delete(event.target.value);
        updateSelection();
    };
    all.onchange = () => {
        visible.forEach(record => all.checked ? selected.add(record.key) : selected.delete(record.key));
        updateSelection();
    };
    find('[data-payment-clear]').onclick = () => { selected.clear(); updateSelection(); };
    size.onchange = () => { page = 1; render(); };
    find('[data-payment-prev]').onclick = () => { page--; render(); };
    find('[data-payment-next]').onclick = () => { page++; render(); };
    find('[data-payment-jump]').onsubmit = event => { event.preventDefault(); page = Number(jump.value); render(); };
    dialog.addEventListener('close', () => detailRequest?.abort());
    query();
})();
