(function registerPaymentCollection(init) {
    if (window.jQuery) {
        window.jQuery(document).on('pjax:end.paymentCollection', init);
    }
    init();
})(function initPaymentCollection() {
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
    const days = ['today', 'yesterday'];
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
        table.querySelectorAll('input').forEach(input => {
            input.checked = selected.has(input.value);
            input.closest('tr').dataset.selected = input.checked ? '1' : '0';
        });
    }

    function metrics(values, className = '') {
        const list = element('dl', undefined, ['payment-metrics', className].filter(Boolean).join(' '));
        Object.entries(values).forEach(([key, value]) => {
            const field = element('div');
            field.append(element('dt', copy.columns[key]), element('dd', value));
            list.append(field);
        });
        return list;
    }

    function periodMetrics(period) {
        return {
            total: period.total, success: period.success, denominator: period.rate_orders,
            rate: rate(period.success, period.rate_orders, period.reported_rate),
        };
    }

    function currencyAmount(currency, value) {
        const [whole, decimals] = value.split('.');
        const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return currency + ' ' + grouped + '.' + decimals;
    }

    function averageOrderValue(amounts) {
        const values = [];
        for (const amount of amounts) {
            const count = Number(amount.success_orders);
            if (!Number.isSafeInteger(count) || count <= 0) continue;
            const cents = BigInt(amount.success_amount.replace('.', ''));
            const divisor = BigInt(count);
            const absolute = cents < 0n ? -cents : cents;
            const rounded = (absolute + divisor / 2n) / divisor;
            const average = (cents < 0n && rounded > 0n ? '-' : '') + String(rounded / 100n) + '.' + String(rounded % 100n).padStart(2, '0');
            values.push(currencyAmount(amount.currency, average));
        }
        return values.join('\n') || '—';
    }

    function financialMetrics(record) {
        const amounts = record.amounts || [];
        return {
            total_amount: amounts.map(amount => currencyAmount(amount.currency, amount.total_amount)).join('\n') || '—',
            success_amount: amounts.map(amount => currencyAmount(amount.currency, amount.success_amount)).join('\n') || '—',
            average_order_value: averageOrderValue(amounts),
            reported_block_rate: record.reported_block_rate == null ? '—' : Number(record.reported_block_rate).toFixed(2) + '%',
        };
    }

    function stateBadge(status) {
        const badge = element('span', copy.statuses[status], 'flt-status');
        badge.dataset.status = status === 'fresh' ? 'active' : status === 'uncollected' ? 'disabled' : 'pending';
        return badge;
    }

    function periodCell(record, day) {
        const period = record.periods[day];
        const cell = element('td', undefined, 'payment-period-cell');
        cell.append(metrics(periodMetrics(period)), metrics(financialMetrics(period), 'payment-financial-metrics'));
        const note = element('div', undefined, 'payment-period-note');
        note.append(stateBadge(period.status));
        if (period.covered) note.append(element('span', copy.covered_at.replace('{time}', period.covered)));
        if (period.currency) note.append(element('span', period.currency));
        cell.append(note);
        return cell;
    }

    function renderSummary() {
        for (const day of days) {
            const periods = filtered.map(record => record.periods[day]);
            const included = periods.filter(period => period.status === 'fresh' && period.total !== null);
            const rated = included.filter(period => Number(period.rate_orders) > 0 && period.success !== null);
            const sum = (rows, key) => rows.reduce((value, row) => value + Number(row[key]), 0);
            const denominator = sum(rated, 'rate_orders');
            const values = {
                total: included.length ? sum(included, 'total') : '—',
                success: included.length ? sum(included, 'success') : '—',
                denominator: rated.length ? denominator : '—',
                rate: rated.length ? rate(sum(rated, 'success'), denominator, null) : '—',
                scope: copy.summary_scope.replace('{included}', included.length).replace('{total}', periods.length)
                    .replace('{rated}', rated.length),
            };
            const card = find('[data-payment-summary="' + day + '"]');
            Object.entries(values).forEach(([key, value]) => { card.querySelector('[data-metric="' + key + '"]').textContent = value; });
        }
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
            name.append(element('strong', record.name), element('small', record.channel));
            const actions = element('td');
            const detail = element('button', copy.detail, 'flt-row-action');
            detail.type = 'button';
            detail.onclick = () => showDetail(record);
            actions.append(detail);
            row.append(mark, name, ...days.map(day => periodCell(record, day)), actions);
            return row;
        }));
        renderSummary();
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
        page = 1;
        filtered = projects.filter(record => (!channels.length || channels.includes(record.channel))
            && (!status || days.some(day => record.periods[day].status === status)) && record.name.toLocaleLowerCase().includes(keyword));
        pickerLabels();
        render();
    }

    function showDetail(record) {
        dialog.querySelector('h3').textContent = record.name;
        dialog.querySelectorAll('[data-payment-period]').forEach(button => {
            button.onclick = () => showPeriodDetails(record, button.dataset.paymentPeriod);
        });
        dialog.showModal();
        showPeriodDetails(record, 'today');
    }

    async function showPeriodDetails(record, day) {
        detailRequest?.abort();
        const request = new AbortController();
        detailRequest = request;
        const panel = find('[data-payment-detail]');
        const period = record.periods[day];
        dialog.querySelectorAll('[data-payment-period]').forEach(button => {
            const selected = button.dataset.paymentPeriod === day;
            button.classList.toggle('flt-primary', selected);
            button.setAttribute('aria-pressed', String(selected));
        });
        const metadata = element('div', undefined, 'payment-period-note');
        metadata.append(stateBadge(period.status));
        if (period.covered) metadata.append(element('span', copy.covered_at.replace('{time}', period.covered)));
        if (period.received) metadata.append(element('span', copy.received_at.replace('{time}', period.received)));
        const detailsPanel = element('div', period.id ? copy.loading : copy.detail_empty);
        panel.replaceChildren(metrics({...periodMetrics(period), ...financialMetrics(period)}), metadata, detailsPanel);
        if (!period.id) return;
        try {
            const url = new URL(root.dataset.endpoint);
            url.searchParams.set('detail', period.id);
            const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: request.signal});
            if (!response.ok) throw new Error();
            const details = await response.json();
            if (!details.length) {
                detailsPanel.textContent = copy.detail_empty;
                return;
            }
            const byDimension = new Map();
            for (const detail of details) {
                if (!byDimension.has(detail.dimension)) byDimension.set(detail.dimension, []);
                byDimension.get(detail.dimension).push(detail);
            }
            detailsPanel.replaceChildren(...Array.from(byDimension, ([dimension, entries]) => {
                const group = element('section', undefined, 'payment-detail-group');
                const label = copy.dimensions[dimension] || dimension;
                const detailTable = element('table');
                const header = detailTable.createTHead().insertRow();
                header.append(element('th', label));
                ['total', 'success', 'denominator', 'rate', 'total_amount', 'success_amount', 'average_order_value', 'reported_block_rate']
                    .forEach(key => header.append(element('th', copy.columns[key])));
                const body = detailTable.createTBody();
                entries.forEach(detail => {
                    const row = body.insertRow();
                    [detail.site, detail.total_orders, detail.success_orders, detail.rate_orders,
                        rate(detail.success_orders, detail.rate_orders, detail.reported_rate)]
                        .forEach(value => row.append(element('td', value)));
                    Object.values(financialMetrics(detail))
                        .forEach(value => row.append(element('td', value, 'payment-money')));
                });
                group.append(element('h4', label), detailTable);
                return group;
            }));
        } catch {
            if (!request.signal.aborted) detailsPanel.textContent = copy.detail_error;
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
    form.onreset = () => setTimeout(query, 0);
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
});
