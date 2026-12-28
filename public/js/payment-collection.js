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
    const companies = new Map(JSON.parse(find('[data-payment-companies]')?.textContent ?? '[]').map(company => [
        company.id, { ...company, projects: new Map(Object.entries(company.portal_codes_by_project)
            .map(([key, codes]) => [key, new Set(codes)])) },
    ]));
    const copy = JSON.parse(find('[data-payment-copy]').textContent);
    const table = find('[data-payment-rows]');
    const all = find('[data-payment-all]');
    const size = find('[data-payment-size]');
    const jump = find('[data-payment-jump] input');
    const dialog = find('.payment-collection-detail');
    const filterHead = find('[data-payment-filter-head]');
    const filterHeadTime = find('[data-payment-filter-head-time]');
    const selected = new Set();
    const days = ['today', 'yesterday'];
    let page = 1;
    let visible = [];
    let filtered = projects;
    let detailRequest;
    let activeShortcut = 'week';

    function element(tag, text, className) {
        const item = document.createElement(tag);
        if (text !== undefined) item.textContent = text ?? '—';
        if (className) item.className = className;
        return item;
    }

    function rate(success, denominator, reported) {
        if (denominator === null || success === null) return reported == null ? '—' : Number(reported).toFixed(2) + '% (' + copy.reported + ')';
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

    function periodFor(record, periodKey) {
        return periodKey === 'week' || periodKey === 'month'
            ? record.ranges?.[periodKey] || {total: null, success: null, rate_orders: null, reported_rate: null}
            : record.periods[periodKey];
    }

    function filterDates() {
        if (activeShortcut === 'today' || activeShortcut === 'yesterday') {
            const date = find('[data-payment-summary="' + activeShortcut + '"] time')?.textContent || '';
            return {start: date, end: date};
        }
        const end = root.dataset.paymentRangeEnd;
        const date = new Date(end + 'T00:00:00');
        date.setDate(date.getDate() - (activeShortcut === 'week' ? 6 : 29));
        return {start: date.toISOString().slice(0, 10), end};
    }

    function periodCell(record, periodKey) {
        const isRange = periodKey === 'week' || periodKey === 'month';
        const period = periodFor(record, periodKey);
        const cell = element('td', undefined, 'payment-period-cell');
        cell.append(metrics(periodMetrics(period)));
        if (!isRange) cell.append(metrics(financialMetrics(period), 'payment-financial-metrics'));
        const note = element('div', undefined, 'payment-period-note');
        if (isRange) {
            note.append(element('span', copy.periods[activeShortcut]));
        } else {
            note.append(stateBadge(period.status));
            if (period.covered) note.append(element('span', copy.covered_at.replace('{time}', period.covered)));
            if (period.currency) note.append(element('span', period.currency));
        }
        cell.append(note);
        return cell;
    }

    function renderPeriodHeader() {
        if (!filterHead || !filterHeadTime) return;
        filterHead.firstChild.textContent = copy.filter_result + ' · ' + copy.periods[activeShortcut] + ' ';
        if (activeShortcut === 'today' || activeShortcut === 'yesterday') {
            const card = find('[data-payment-summary="' + activeShortcut + '"]');
            filterHeadTime.textContent = card?.querySelector('time')?.textContent || '';
            filterHeadTime.dateTime = filterHeadTime.textContent;
            const label = find('[data-payment-filter-period-label]');
            if (label) label.textContent = copy.periods[activeShortcut] + ' ' + filterHeadTime.textContent;
            return;
        }
        const {start, end} = filterDates();
        filterHeadTime.textContent = start + ' 至 ' + end;
        filterHeadTime.dateTime = start + '/' + end;
        const label = find('[data-payment-filter-period-label]');
        if (label) label.textContent = copy.periods[activeShortcut] + ' ' + start + ' 至 ' + end;
    }

    function renderSummary() {
        for (const day of days) {
            const periods = projects.map(record => record.periods[day]);
            const included = periods.filter(period => period.covered !== null && period.total !== null);
            const withDenominator = included.filter(period => period.rate_orders !== null && period.success !== null);
            const rated = withDenominator.filter(period => Number(period.rate_orders) > 0);
            const older = included.filter(period => period.status !== 'fresh').length;
            const sum = (rows, key) => rows.reduce((value, row) => value + Number(row[key]), 0);
            const denominator = sum(rated, 'rate_orders');
            const values = {
                total: included.length ? sum(included, 'total') : '—',
                success: included.length ? sum(included, 'success') : '—',
                denominator: withDenominator.length ? denominator : '—',
                rate: rated.length ? rate(sum(rated, 'success'), denominator, null) : '—',
                scope: copy.summary_scope.replace('{included}', included.length).replace('{total}', periods.length)
                    .replace('{older}', older).replace('{missing}', periods.length - included.length).replace('{rated}', rated.length),
            };
            const card = find('[data-payment-summary="' + day + '"]');
            Object.entries(values).forEach(([key, value]) => { card.querySelector('[data-metric="' + key + '"]').textContent = value; });
        }
        const selectedRanges = projects.map(record => activeShortcut === 'today'
            ? record.periods.today : activeShortcut === 'yesterday' ? record.periods.yesterday : record.ranges?.[activeShortcut])
            .filter(item => item && item.total !== null);
        const sum = (rows, key) => rows.reduce((value, row) => value + Number(row[key] || 0), 0);
        const denominator = sum(selectedRanges, 'rate_orders');
        const rangeCard = find('[data-payment-range-summary]');
        if (!rangeCard) return;
        rangeCard.querySelector('h3').textContent = copy.periods[activeShortcut];
        rangeCard.querySelector('time').textContent = activeShortcut === 'today'
            ? document.querySelector('[data-payment-summary="today"] time').textContent
            : activeShortcut === 'yesterday'
                ? document.querySelector('[data-payment-summary="yesterday"] time').textContent
                : activeShortcut === 'week'
                    ? copy.periods.week
                    : copy.periods.month;
        rangeCard.querySelector('[data-metric="range-total"]').textContent = selectedRanges.length ? sum(selectedRanges, 'total') : '—';
        rangeCard.querySelector('[data-metric="range-success"]').textContent = selectedRanges.length ? sum(selectedRanges, 'success') : '—';
        rangeCard.querySelector('[data-metric="range-denominator"]').textContent = denominator || '—';
        rangeCard.querySelector('[data-metric="range-rate"]').textContent = denominator
            ? rate(sum(selectedRanges, 'success'), denominator, null)
            : '—';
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
            const names = Array.from(companies.values())
                .filter(company => company.projects.get(record.key)?.size).map(company => company.name);
            if (names.length) {
                const companyList = element('div', undefined, 'payment-project-companies');
                companyList.setAttribute('aria-label', copy.company_binding.companies);
                companyList.append(...names.map(name => element('span', name)));
                name.append(companyList);
            }
            const actions = element('td', undefined, 'payment-row-actions');
            const detail = element('button', copy.detail, 'flt-row-action');
            detail.type = 'button';
            detail.onclick = () => showDetail(record);
            actions.append(detail);
            if (record.failure_details) {
                const failures = element('button', copy.failure_detail, 'flt-row-action');
                failures.type = 'button';
                failures.onclick = () => showDetail(record, true);
                actions.append(failures);
            }
            row.append(mark, name, ...days.map(day => periodCell(record, day)), periodCell(record, activeShortcut), actions);
            return row;
        }));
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

    function initFilters(form) {
        const initial = new URLSearchParams(location.search);
        const allLabel = form.querySelector('.flt-picker summary').textContent;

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
        query();
    }

    function showDetail(record, failures = false) {
        dialog.querySelector('h3').textContent = failures ? record.name + ' · ' + copy.failure_detail : record.name;
        dialog.querySelectorAll('[data-payment-period]').forEach(button => {
            button.onclick = () => showPeriodDetails(record, button.dataset.paymentPeriod, failures);
        });
        dialog.showModal();
        showPeriodDetails(record, 'today', failures);
    }

    async function showPeriodDetails(record, day, failures) {
        detailRequest?.abort();
        const request = new AbortController();
        detailRequest = request;
        const panel = find('[data-payment-detail]');
        const isFilter = day === 'filter';
        const periodKey = isFilter ? activeShortcut : day;
        const isRange = isFilter && (periodKey === 'week' || periodKey === 'month');
        const period = periodFor(record, periodKey);
        dialog.querySelectorAll('[data-payment-period]').forEach(button => {
            const selected = button.dataset.paymentPeriod === day;
            button.classList.toggle('flt-primary', selected);
            button.setAttribute('aria-pressed', String(selected));
        });
        const metadata = element('div', undefined, 'payment-period-note');
        if (isRange) {
            const {start, end} = filterDates();
            metadata.append(element('span', copy.filter_result + ' · ' + start + ' 至 ' + end));
        } else {
            metadata.append(stateBadge(period.status));
            if (period.covered) metadata.append(element('span', copy.covered_at.replace('{time}', period.covered)));
            if (period.received) metadata.append(element('span', copy.received_at.replace('{time}', period.received)));
        }
        const empty = failures ? copy.failure_empty : copy.detail_empty;
        const detailsPanel = element('div', period.id || isRange ? copy.loading : empty);
        panel.replaceChildren(metadata, detailsPanel);
        if (!failures) panel.prepend(metrics({...periodMetrics(period), ...financialMetrics(period)}));
        if (!period.id && !isRange) return;
        try {
            const url = new URL(root.dataset.endpoint);
            if (isRange) {
                const {start, end} = filterDates();
                url.searchParams.set('detail_project', record.key);
                url.searchParams.set('detail_start', start);
                url.searchParams.set('detail_end', end);
            } else {
                url.searchParams.set('detail', period.id);
            }
            const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: request.signal});
            if (!response.ok) throw new Error();
            const details = (await response.json()).filter(detail => (detail.dimension === 'failureReason') === failures);
            if (!details.length) {
                detailsPanel.textContent = empty;
                return;
            }
            if (failures) {
                renderFailureReasons(detailsPanel, details);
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

    function renderFailureReasons(panel, reasons) {
        const total = reasons.reduce((sum, entry) => sum + Number(entry.total_orders), 0);
        const group = element('section', undefined, 'payment-detail-group payment-failure-group');
        const detailTable = element('table');
        const header = detailTable.createTHead().insertRow();
        for (const label of [copy.failure_reason, copy.failure_count, copy.failure_share]) {
            const cell = element('th', label);
            cell.scope = 'col';
            header.append(cell);
        }
        const body = detailTable.createTBody();
        for (const {site, total_orders} of reasons) {
            body.insertRow().append(element('td', site), element('td', total_orders),
                element('td', (100 * total_orders / total).toFixed(2) + '%'));
        }
        group.append(element('h4', copy.failure_total.replace('{count}', total)), detailTable);
        panel.replaceChildren(group);
    }

    function initCompanyBindings() {
        const binding = find('[data-payment-bind-dialog]');
        if (!binding) return;

        const bindingForm = binding.querySelector('form');
        const companySelect = bindingForm.elements.company_id;
        const projectSelect = bindingForm.elements.project_key;
        const search = bindingForm.elements.project_search;
        const fields = binding.querySelector('fieldset');
        const systems = binding.querySelector('[data-payment-bind-systems]');
        const checkboxes = systems.querySelectorAll('input[type="checkbox"]');
        const summary = binding.querySelector('[data-payment-bind-summary]');
        const status = binding.querySelector('[data-payment-bind-status]');
        const submit = binding.querySelector('[type="submit"]');
        const closeButtons = binding.querySelectorAll('[data-payment-bind-close]');
        const messages = copy.company_binding;
        const drafts = new Map();
        let saving = false;

        const scopeKey = () => companySelect.value + '/' + projectSelect.value;
        const savedSystems = () => companies.get(companySelect.value)?.projects.get(projectSelect.value) ?? new Set();

        function changes(saved, draft) {
            return {
                add: [...draft].filter(key => !saved.has(key)),
                remove: [...saved].filter(key => !draft.has(key)),
            };
        }

        function refreshControls() {
            const draft = drafts.get(scopeKey());
            const pending = draft ? changes(savedSystems(), draft) : {add: [], remove: []};
            summary.textContent = draft ? messages.count.replace('{count}', draft.size) : '';
            submit.disabled = saving || !draft || !(pending.add.length || pending.remove.length);
        }

        function showSystems() {
            const configured = Boolean(companySelect.value && projectSelect.value);
            systems.hidden = !configured;
            systems.disabled = !configured;
            if (configured) {
                if (!drafts.has(scopeKey())) drafts.set(scopeKey(), new Set(savedSystems()));
                const draft = drafts.get(scopeKey());
                checkboxes.forEach(checkbox => { checkbox.checked = draft.has(checkbox.value); });
            }
            refreshControls();
        }

        function showProjects() {
            const companySelected = Boolean(companySelect.value);
            const previousProject = projectSelect.value;
            const term = search.value.trim().toLocaleLowerCase();
            const matching = companySelected ? projects.filter(project =>
                project.name.toLocaleLowerCase().includes(term) || project.channel.toLocaleLowerCase().includes(term)) : [];
            const placeholder = companySelected && !matching.length ? messages.no_projects : messages.choose_project;
            projectSelect.replaceChildren(new Option(placeholder, ''), ...matching.map(project =>
                new Option(project.name + ' · ' + project.channel, project.key)));
            projectSelect.value = matching.some(project => project.key === previousProject) ? previousProject : '';
            projectSelect.disabled = !matching.length;
            search.disabled = !companySelected;
            showSystems();
        }

        function setStatus(message, error = false) {
            status.textContent = message;
            status.dataset.error = error ? '1' : '0';
        }

        find('[data-payment-bind-open]').onclick = () => {
            drafts.clear();
            bindingForm.reset();
            setStatus(companySelect.options.length > 1 ? '' : messages.no_companies);
            showProjects();
            binding.showModal();
        };
        closeButtons.forEach(button => { button.onclick = () => binding.close(); });
        binding.oncancel = event => { if (saving) event.preventDefault(); };
        companySelect.onchange = () => {
            projectSelect.value = '';
            search.value = '';
            setStatus('');
            showProjects();
        };
        projectSelect.onchange = () => {
            setStatus('');
            showSystems();
        };
        search.oninput = () => {
            setStatus('');
            showProjects();
        };
        search.onkeydown = event => { if (event.key === 'Enter') event.preventDefault(); };
        systems.onchange = event => {
            const draft = drafts.get(scopeKey());
            if (event.target.checked) draft.add(event.target.value);
            else draft.delete(event.target.value);
            setStatus('');
            refreshControls();
        };

        bindingForm.onsubmit = async event => {
            event.preventDefault();
            if (submit.disabled) return;
            const company = companies.get(companySelect.value);
            const project = projectSelect.value;
            const key = scopeKey();
            const pending = changes(savedSystems(), drafts.get(key));
            saving = true;
            fields.disabled = true;
            closeButtons.forEach(button => { button.disabled = true; });
            setStatus(messages.saving);
            refreshControls();
            try {
                const response = await fetch(bindingForm.action, {
                    method: 'PUT',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': bindingForm.elements._token.value,
                    },
                    body: JSON.stringify({company_id: company.id, project_key: project, ...pending}),
                });
                const result = await response.json();
                if (!response.ok) {
                    setStatus(response.status === 422 ? Object.values(result.errors || {}).flat()[0] || messages.save_failed : messages.save_failed, true);
                    return;
                }
                company.projects.set(project, new Set(result.portal_codes));
                drafts.delete(key);
                const scroll = find('.flt-table-scroll');
                const top = scroll.scrollTop;
                render();
                scroll.scrollTop = top;
                showSystems();
                setStatus(messages.saved);
            } catch {
                setStatus(messages.save_failed, true);
            } finally {
                saving = false;
                fields.disabled = false;
                closeButtons.forEach(button => { button.disabled = false; });
                refreshControls();
            }
        };
    }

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
    initCompanyBindings();
    renderSummary();
    renderPeriodHeader();
    const filters = find('.flt-filters');
    if (filters) {
        initFilters(filters);
    root.addEventListener('click', event => {
        const button = event.target.closest('[data-payment-shortcut]');
        if (!button || !root.contains(button)) return;
        event.preventDefault();
        event.stopPropagation();
        activeShortcut = button.dataset.paymentShortcut;
        root.querySelectorAll('[data-payment-shortcut]').forEach(item => item.classList.toggle('flt-primary', item === button));
        renderSummary();
        renderPeriodHeader();
        render();
    });
    } else {
        render();
    }
});
