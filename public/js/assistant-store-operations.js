(() => {
    'use strict';
    const dialog = document.querySelector('#store-operations');
    if (!dialog) return;
    const find = selector => dialog.querySelector(selector);
    const text = JSON.parse(find('[data-labels]').textContent);
    const form = find('form'), fields = form.elements, message = find('[data-message]');
    const preview = find('.op-preview'), submit = find('[type=submit]');
    let url, info, editing, pendingPreview, saving = false, refresh = false, sequence = 0;

    form.querySelectorAll('select').forEach(select => {
        select.dataset.filterMultiselect = '';
        select.addEventListener('invalid', event => {
            event.preventDefault();
            select.nextElementSibling.querySelector('summary').focus();
            notify(select === fields.region ? text.region_required : select.dataset.searchPlaceholder, true);
        });
    });
    window.ErpAssistantFilterMultiselect.initialize(form, {
        dynamic: true,
        renderOption(select, option, label) {
            label.querySelector('input').removeAttribute('name');
            return option.value ? label : document.createDocumentFragment();
        },
    });
    form.querySelectorAll('details').forEach(picker => {
        picker.querySelector('input[type=search]').addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
        picker.addEventListener('toggle', () => {
            if (picker.open) {
                const rect = picker.getBoundingClientRect();
                const bounds = dialog.getBoundingClientRect();
                const bottom = bounds.bottom - rect.bottom;
                const top = rect.top - bounds.top;
                picker.classList.toggle('opens-up', bottom < 240 && top > bottom);
                picker.querySelector('.flt-picker-options').style.maxHeight =
                    Math.max(75, Math.min(220, Math.max(top, bottom) - 110)) + 'px';
                picker.classList.add('ready');
            } else {
                picker.classList.remove('ready');
                const search = picker.querySelector('input[type=search]');
                search.value = '';
                search.dispatchEvent(new Event('input'));
            }
        });
    });

    function notify(value, error = false) {
        message.className = error ? 'text-danger' : 'text-success';
        message.textContent = value;
    }
    async function request(payload) {
        const response = await fetch(url, {
            method: payload ? 'POST' : 'GET',
            cache: 'no-store',
            signal: payload ? undefined : AbortSignal.timeout?.(15000),
            headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': fields._token.value},
            body: payload ? JSON.stringify(payload) : undefined,
        });
        const result = await response.json().catch(() => null);
        if (!response.ok || !result) throw new Error(Object.values(result?.errors || {}).flat()[0] || text.error);
        return result;
    }
    function options(select, choices, value, label) {
        select.replaceChildren(new Option('—', ''));
        choices.forEach(([id, name]) => select.add(new Option(name, id)));
        if (value && !Array.from(select.options).some(option => option.value === String(value))) {
            select.add(new Option(label || value, value));
        }
        select.value = value || '';
        select.dispatchEvent(new Event('change'));
    }
    function owners(row) {
        const list = info.owners[fields.operation_department_id.value] || [];
        options(fields.owner_user_id, list.map(user => [user.id, user.name + ' (' + user.username + ')' +
            (user.is_disabled ? ' [' + text.disabled + ']' : '')]), row?.owner_user_id, row?.owner_name_snapshot);
    }
    function defaults(keepRegion = false) {
        const dept = info.departments.find(d => d.id === Number(fields.operation_department_id.value));
        const owner = info.owners[dept?.id]?.find(u => u.id === Number(fields.owner_user_id.value));
        const row = info.rows.find(item => item.id === editing);
        const same = row && row.operation_department_id === Number(fields.operation_department_id.value)
            && row.owner_user_id === Number(fields.owner_user_id.value);
        const original = same ? info.editDefaults[row.id] : null;
        const manual = original?.manual ?? !!dept?.manual;
        let teams = original?.team ?? (owner?.team ? [owner.team] : []);
        fields.region.disabled = !manual;
        fields.region.nextElementSibling.inert = fields.region.disabled;
        fields.region.required = manual;
        find('[data-op-required]').hidden = !manual;
        if (manual) {
            if (!keepRegion) fields.region.value = original?.region || '';
            const match = info.teamsByRegion[fields.region.value];
            teams = match ? [match] : [];
        } else {
            const region = original ? original.region : (teams.length === 1 && info.teams[teams[0]]);
            fields.region.value = region || '';
        }
        showLocation(teams, fields.region.value, original?.preserved);
    }
    function showLocation(teams, region, preserved = false) {
        fields.team.value = teams.join(' / ');
        fields.region.value = region || '';
        fields.region.dispatchEvent(new Event('change'));
        const warning = find('[data-location-warning]');
        if (!fields.region.disabled) {
            warning.textContent = text.region_team_ambiguous;
            warning.hidden = !fields.region.value || teams.length > 0;
            return;
        }
        warning.textContent = preserved ? text.location_preserved : text.location_unresolved;
        warning.hidden = !fields.owner_user_id.value || !fields.operation_department_id.value
            || (!preserved && teams.length > 0 && !!fields.region.value);
    }
    function resetPreview() {
        pendingPreview = null;
        preview.hidden = true;
        submit.textContent = text.preview;
    }
    function editor(row, add) {
        resetPreview();
        notify('');
        editing = add ? null : row.id;
        form.hidden = false;
        fields.effective_from.value = add ? '' : row.from.replace(' ', 'T');
        for (const key of ['shop_name', 'domain']) fields[key].value = row[key] || '';
        fields.reason.value = '';
        options(fields.project, Object.values(info.projects).map(name => [name, name]), row.project);
        options(fields.operation_department_id, info.departments.map(d => [d.id, d.name]), row.operation_department_id, row.operation_department_name_snapshot);
        owners(row);
        options(fields.region, Object.entries(info.regions), row.region);
        defaults();
        fields.effective_from.focus();
    }
    const columns = ['shop_name', 'domain', 'operation_department_id', 'owner_user_id', 'team', 'region', 'project'];
    const historyBody = find('.op-table tbody');
    function node(tag, value, style) {
        const el = document.createElement(tag);
        if (value != null) el.textContent = value;
        if (style) el.className = style;
        return el;
    }
    function display(row, key) {
        if (!row) return '—';
        if (key === 'team') return (row.team || []).join(' / ') || '—';
        if (key === 'region') return info.regions[row.region] || row.region || '—';
        if (key === 'owner_user_id') return row.owner_name_snapshot || (row[key] ? '#' + row[key] : '—');
        if (key === 'operation_department_id') return row.operation_department_name_snapshot || (row[key] ? '#' + row[key] : '—');
        return row[key] || '—';
    }
    function differs(a, b, key) {
        return display(a, key) !== display(b, key) ||
            (key.endsWith('_id') && String(a?.[key] ?? '') !== String(b?.[key] ?? ''));
    }
    function status(ended) {
        return node('span', ended ? text.ended : text.active, 'op-tag ' + (ended ? 'ended' : 'active'));
    }
    function showPreview(response) {
        const {from, old, until, result, current, ownership: plan} = response;
        const row = info.rows.find(r => r.id === editing);
        const prior = current || row;
        const start = old && old < from ? old : from;
        const header = node('div', null, 'op-heading');
        header.append(node('strong', text.summary), status(until),
            node('span', text.affects + '  ' + start + ' → ' + (until || text.current)));
        if (!row) header.append(node('span', text.new_entry, 'op-tag manual'));
        if (current) header.append(node('small', text.basis));
        preview.replaceChildren(header);
        const table = node('table');
        const labels = table.createTHead().insertRow();
        for (const label of [text.field, text.prior, text.after]) labels.append(node('th', label));
        const body = table.createTBody();
        const same = [];
        for (const key of ['effective_from', ...columns]) {
            const tr = body.insertRow();
            const time = key === 'effective_from';
            let before = time ? (old || row?.from || '—') : display(prior, key);
            let after = time ? from : display(result, key);
            const changed = time ? before !== after : !prior || differs(prior, result, key);
            if (changed && before === after && key.endsWith('_id')) {
                before += ' #' + (prior?.[key] ?? '—');
                after += ' #' + (result[key] ?? '—');
            }
            if (changed) tr.className = 'op-diff';
            else same.push(tr);
            tr.append(node('th', text.fields[key]), node('td', before), node('td', after));
            // A live store can already have the new location while the recorded period still has the old one.
            if (current && row && ['team', 'region'].includes(key) && differs(row, current, key) && differs(row, result, key)) {
                const history = body.insertRow();
                history.className = 'op-diff';
                history.append(node('th', text.history_field.replace(':field', text.fields[key])),
                    node('td', display(row, key)), node('td', after));
            }
        }
        const empty = node('div', text.same, 'op-same');
        preview.append(empty, table);
        const toggle = node('button', null, 'op-toggle');
        toggle.type = 'button';
        function expand(all) {
            same.forEach(tr => tr.hidden = !all);
            table.hidden = !all && same.length === body.rows.length;
            empty.hidden = !table.hidden;
            toggle.textContent = all ? text.collapse : text.expand;
            toggle.setAttribute('aria-expanded', String(all));
        }
        toggle.onclick = () => expand(toggle.getAttribute('aria-expanded') !== 'true');
        if (same.length) header.append(toggle);
        expand(false);
        const impact = node('div', null, 'op-impact' + (plan ? ' warning' : ''));
        impact.append(node('strong', text.impact), node('span', current ? text.live : text.historyOnly));
        if (plan) {
            const time = plan.previous && plan.previous !== plan.from ? plan.previous + ' → ' + plan.from : plan.from;
            impact.append(node('span', text[plan.action] + '  ' + time));
            const [prefix, suffix] = text.orders.replace(':from', plan.from).split(':count');
            const orders = node('span', prefix);
            orders.append(node('strong', plan.count), suffix || '');
            impact.append(orders);
        } else if (current) impact.append(node('span', text.unchanged));
        preview.append(impact);
        preview.hidden = false;
    }
    function draw(savedRow) {
        find('[data-shop]').textContent = info.current.shop_name;
        find('[data-add]').hidden = !info.editable;
        historyBody.replaceChildren();
        for (const row of info.rows) {
            const tr = historyBody.insertRow();
            if (!row.until) tr.className = 'is-current';
            if (row === savedRow) tr.classList.add('is-saved');
            tr.insertCell().append(status(row.until));
            const period = tr.insertCell();
            period.className = 'op-period';
            for (const [label, value] of [[text.start, row.from], [text.end, row.until || text.current]]) {
                const line = node('div');
                line.append(node('small', label), value);
                period.append(line);
            }
            const shop = tr.insertCell();
            for (const key of columns) {
                const value = node(key === 'owner_user_id' ? 'strong' : 'div', display(row, key));
                const cell = key === 'shop_name' || key === 'domain' ? shop : tr.insertCell();
                cell.append(value);
            }
            const action = tr.insertCell();
            if (info.editable) {
                const edit = node('button', text.edit, 'btn btn-default btn-xs');
                edit.type = 'button';
                edit.onclick = () => { if (!saving) editor(row, false); };
                action.append(edit);
            }
            const meta = historyBody.insertRow();
            meta.className = 'op-meta';
            const details = meta.insertCell();
            details.colSpan = tr.cells.length;
            const line = node('div');
            line.append(node('span', text.events[row.event] || row.event, 'op-tag ' + row.event));
            for (const [label, value] of [[text.operator, row.actor], [text.updated, row.updated], [text.fields.reason, row.reason]]) {
                if (value) line.append(node('span', label + ' · ' + value));
            }
            details.append(line);
        }
        if (savedRow) {
            find('.op-table').scrollLeft = 0;
            historyBody.querySelector('.is-saved').scrollIntoView({block: 'nearest', inline: 'nearest'});
        }
    }
    function confirmedRow(result, saved) {
        // Rows are newest first. A new entry has no client ID, but its start is unique.
        const index = result.rows.findIndex(row => row.from === saved.from && (saved.id === null || row.id === saved.id));
        const row = result.rows[index];
        const previous = result.rows[index + 1];
        if (!result.version || result.version === saved.version || !row || row.until !== saved.until
            || (previous && previous.until !== row.from)
            || columns.some(key => JSON.stringify(row[key]) !== JSON.stringify(saved.result[key]))) {
            throw new Error(text.refresh_failed);
        }
        return row;
    }
    async function load(saved = null) {
        const ticket = ++sequence;
        form.hidden = true;
        historyBody.replaceChildren();
        find('[data-add]').hidden = true;
        notify(saved ? text.refreshing : text.loading);
        try {
            const result = await request();
            if (ticket !== sequence) return;
            const savedRow = saved && confirmedRow(result, saved);
            info = result;
            draw(savedRow);
            notify(saved ? text.saved : (info.rows.length ? '' : text.empty));
        } catch (e) {
            if (ticket !== sequence) return;
            historyBody.replaceChildren();
            find('[data-add]').hidden = true;
            notify(saved ? text.refresh_failed : (e.message || text.error), true);
            const retry = node('button', text.reload, 'btn btn-sm btn-default');
            retry.type = 'button';
            retry.onclick = () => load(saved);
            message.append(' ', retry);
            message.scrollIntoView({block: 'nearest'});
        }
    }
    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-operations-url]');
        if (!trigger) return;
        url = trigger.dataset.operationsUrl;
        find('[data-shop]').textContent = '';
        dialog.showModal();
        load();
    });
    find('[data-close]').onclick = () => { if (!saving) dialog.close(); };
    dialog.oncancel = event => { if (saving) event.preventDefault(); };
    dialog.onclose = () => { sequence++; if (refresh) location.reload(); };
    find('[data-add]').onclick = () => { if (!saving) editor(info.rows[0] || info.current, true); };
    find('[data-cancel]').onclick = () => { form.hidden = true; notify(''); };
    form.oninput = resetPreview;
    form.onchange = event => {
        resetPreview();
        if (event.target === fields.operation_department_id) owners();
        if (['operation_department_id', 'owner_user_id', 'effective_from', 'region'].includes(event.target.name)) {
            defaults(event.target === fields.effective_from || event.target === fields.region);
        }
    };
    form.onsubmit = async event => {
        event.preventDefault();
        if (saving || form.hidden) return;
        const values = Object.fromEntries(new FormData(form));
        delete values._token;
        delete values.team;
        saving = find('fieldset').disabled = true;
        notify('');
        try {
            const response = await request({...values, id: editing, version: info.version, confirmation: pendingPreview?.confirmation});
            if (response.confirmation) {
                pendingPreview = response;
                showLocation(response.result.team, response.result.region, response.locationPreserved);
                showPreview(response);
                submit.textContent = text.save;
            } else {
                refresh ||= response.current;
                const {from, until, result} = pendingPreview;
                resetPreview();
                await load({id: editing, version: info.version, from, until, result});
            }
        } catch (e) {
            resetPreview();
            notify(e.message, true);
            message.scrollIntoView({block: 'nearest'});
        } finally {
            saving = find('fieldset').disabled = false;
        }
    };
})();
