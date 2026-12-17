'use strict';
window.initializeStoreOperations = function ({root, create, rows, settings, selectedRows, filtered, refresh, notify, purchase, total, resetEditor}) {
    const batch = root.querySelector('[data-batch]');
    const check = root.querySelector('[data-domain-check]');
    const {copy:t, labels, options, tones} = JSON.parse(batch.dataset.config);
    const fields = JSON.parse(root.querySelector('[data-store-dialog="export"]').dataset.fields);
    const fmt = (key, values) => t[key].replace(/:(\w+)/g, (_, name) => values[name]);
    const el = (tag, text) => {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const table = (host, headers, values) => {
        host.replaceChildren();
        if (!values.length) {
            host.append(el('p', t.no_results));
            return;
        }
        const grid = el('table');
        const head = grid.createTHead().insertRow();
        headers.forEach(title => head.append(el('th', title)));
        const body = grid.createTBody();
        values.forEach(row => {
            const tr = body.insertRow();
            row.forEach(value => tr.append(el('td', value || t.empty)));
        });
        host.append(grid);
    };
    const display = (key, value) => Array.isArray(value) ? value.join(' / ') :
        (options[key] && Object.hasOwn(options[key], value) ? options[key][value] : value);
    function writeValue(item, key, value) {
        item.store[key] = value;
        const target = key === 'remark' ? item.group.querySelector('.store-v2-note-content span:last-child') :
            item.group.querySelector('[data-column="' + key + '"]');
        if (!target) return;
        const status = target.querySelector('.flt-status');
        if (status) status.dataset.status = tones[value];
        (status || target).textContent = display(key, value) || t.empty;
    }

    // ERP is a multi-select in the editor; empty legacy values must stay empty.
    rows.forEach(({store}) => {
        store.erp = store.erp ? [store.erp] : [];
    });
    for (const dialog of [batch, check]) {
        dialog.querySelectorAll('[data-close]').forEach(button => button.onclick = () => dialog.close());
    }

    const b = selector => batch.querySelector(selector);
    const edit = b('[data-edit]');
    const compare = b('[data-compare]');
    const warning = b('[data-warning]');
    const controls = new Map();
    let targets = [];
    let changes = [];
    const choices = [...batch.querySelectorAll('[data-field]')];

    // Move the live controls so custom options and picker listeners stay shared.
    function mount(key) {
        const field = create.querySelector('[data-entry="' + key + '"]');
        const anchor = document.createComment(key);
        field.before(anchor);
        const host = el('div');
        host.className = 'v2-batch-entry';
        host.dataset.key = key;
        host.append(field);
        if (key === 'domain_check_status') {
            // Bulk changes must be explicit, regardless of the new-store default.
            const select = field.querySelector('select');
            select.selectedIndex = -1;
            select.dispatchEvent(new Event('change'));
        }
        const modes = key === 'erp' ? ['add','remove','replace','clear'] :
            key === 'remark' ? ['add','replace','clear'] :
            ['shop_status','domain_check_status','email_bound','project','site_builder'].includes(key) ? [] : ['clear'];
        if (modes.length) {
            const actions = el('div');
            actions.className = 'v2-modes';
            modes.forEach((mode, index) => {
                const label = el('label');
                const input = el('input');
                input.type = modes.length === 1 ? 'checkbox' : 'radio';
                input.name = 'mode-' + key;
                input.value = mode;
                input.checked = index === 0 && modes.length > 1;
                input.onchange = () => field.classList.toggle('is-clearing', mode === 'clear' && input.checked);
                label.append(input, t[mode]);
                actions.append(label);
            });
            host.append(actions);
        }
        b('.v2-fields').append(host);
        controls.set(key, {host, field, anchor});
    }
    function unmount(key) {
        const {host, field, anchor} = controls.get(key);
        field.classList.remove('is-clearing');
        field.querySelectorAll('details[open]').forEach(picker => { picker.open = false; });
        anchor.replaceWith(field);
        host.remove();
        controls.delete(key);
    }
    choices.forEach(choice => choice.onchange = () => {
        if (choice.checked) mount(choice.value);
        else unmount(choice.value);
        b('[data-values]').hidden = !controls.size;
        b('[data-preview]').disabled = !controls.size;
        warning.hidden = true;
    });

    function showPreview(active) {
        edit.hidden = active;
        compare.hidden = !active;
        b('[data-back]').hidden = b('[data-apply]').hidden = !active;
        b('[data-preview]').hidden = active;
        b('h3').textContent = active ? t.compare : t.batch;
        batch.scrollTop = 0;
    }
    root.querySelector('[data-operation="batch"]').onclick = () => {
        if (!settings.can('batch')) return;
        targets = selectedRows();
        if (!targets.length) return;
        resetEditor();
        b('.v2-names summary').textContent = fmt('stores', {count:targets.length});
        b('.v2-names p').textContent = targets.map(item => item.store.shop_name).join(' / ');
        showPreview(false);
        b('[data-limit]').hidden = targets.length <= 20;
        edit.hidden = b('[data-preview]').hidden = targets.length > 20;
        warning.hidden = true;
        batch.showModal();
    };
    batch.addEventListener('close', () => {
        controls.forEach((_, key) => unmount(key));
        choices.forEach(choice => { choice.checked = false; });
        batch.querySelectorAll('details').forEach(detail => { detail.open = false; });
        b('[data-values]').hidden = b('[data-preview]').disabled = true;
        resetEditor();
        changes = [];
    });

    function transform(key, old, mode, value) {
        if (mode === 'clear') return key === 'erp' ? [] : '';
        if (key === 'erp') {
            if (mode === 'add') return [...new Set([...old, ...value])];
            if (mode === 'remove') return old.filter(name => !value.includes(name));
            if (old.length === value.length && old.every(name => value.includes(name))) return old;
        }
        if (key === 'remark' && mode === 'add' && old) return old + '\n' + value;
        return value;
    }
    edit.addEventListener('input', () => { warning.hidden = true; });
    edit.addEventListener('change', () => { warning.hidden = true; });
    function fail(message) {
        notify(message, true);
        warning.hidden = false;
        warning.textContent = message;
        warning.scrollIntoView({block:'center'});
    }
    b('[data-preview]').onclick = () => {
        const edits = [];
        for (const [key, {field, host}] of controls) {
            const mode = host.querySelector('.v2-modes input:checked')?.value || 'replace';
            const input = field.querySelector(':scope > select, :scope > input, :scope > textarea');
            const value = key === 'erp' ? [...field.querySelectorAll('.v2-checks input:checked')].map(x => x.value) : input.value.trim();
            if (mode !== 'clear' && (!value.length || (input && !input.validity.valid))) {
                return fail(fmt('need', {field:labels[key]}));
            }
            edits.push({key, mode, value});
        }
        changes = [];
        const same = [];
        for (const item of targets) {
            const count = changes.length;
            for (const {key, mode, value} of edits) {
                const old = item.store[key];
                const next = transform(key, old, mode, value);
                if (key === 'remark' && next.length > 2000) return fail(t.long);
                if (JSON.stringify(old) !== JSON.stringify(next)) changes.push({item, key, old, next});
            }
            const email = changes.slice(count).find(change => change.key === 'email');
            if (email) {
                const old = item.store.email_purchased, next = purchase(email.next);
                if (old !== next) changes.push({item,key:'email_purchased',old,next});
            }
            if (count === changes.length) same.push(item.store.shop_name);
        }
        const count = targets.length - same.length;
        compare.querySelector('.v2-summary').textContent = fmt('summary', {total:targets.length, count, same:same.length});
        table(b('.v2-grid'), [fields.shop_name,t.field,t.before,t.after], changes.map(({item,key,old,next}) =>
            [item.store.shop_name,labels[key] || fields[key],display(key,old),display(key,next)]));
        b('.v2-same').hidden = !same.length;
        b('.v2-same').open = false;
        b('.v2-same p').textContent = same.join(' / ');
        b('[data-apply]').textContent = fmt('apply', {count});
        b('[data-apply]').disabled = !count;
        b('.v2-grid').hidden = !count;
        showPreview(true);
    };
    b('[data-back]').onclick = () => { warning.hidden = true; showPreview(false); };
    b('[data-apply]').onclick = () => {
        const count = new Set(changes.map(change => change.item)).size;
        if (!batch.open || compare.hidden || !settings.can('batch') || !count || targets.length > 20) return;
        if (targets.some(item=>!rows.includes(item) || !settings.visible(item) || !item.checkbox.checked)) return;
        b('[data-apply]').disabled = true;
        changes.forEach(({item,key,next}) => {
            writeValue(item, key, next);
            if (key === 'domain_check_status' && next === 'not_checked') item.checkedAt = null;
        });
        batch.close();
        notify(fmt('done', {count}));
        refresh('batch');
    };
    const c = selector => check.querySelector(selector);
    const step = key => c('[data-step="' + key + '"]');
    const scopes = [...check.querySelectorAll('[name="check-scope"]')];
    const status = options.domain_check_status;
    const headers = [fields.shop_name,fields.domain,t.old,t.result,t.http,t.message,t.time];
    const results = new Map();
    const attempts = new Map();
    const domainOf = item => item.store.domain.trim().toLowerCase().replace(/\.$/, '');
    const dateTime = new Intl.DateTimeFormat('sv-SE', {timeZone:'Asia/Shanghai', dateStyle:'short', timeStyle:'medium'});
    let queue = [], timer = null, totalCount = 0, completed = 0;
    const rule = name => c('[data-rule="' + name + '"]').checked;
    function estimate() {
        const pool = scopes[0].checked ? selectedRows() : filtered();
        const skipStopped = rule('skip_stopped'), skipAbandoned = rule('skip_abandoned');
        const onlyNew = rule('only_new'), recent = rule('recent');
        const eligible = pool.filter(({store, checkedAt}) =>
            !(skipStopped && store.shop_status === 'stopped') &&
            !(skipAbandoned && store.shop_status === 'abandoned') &&
            !(onlyNew && store.domain_check_status !== 'not_checked') &&
            !(recent && checkedAt && Date.now() - checkedAt < 86400000));
        c('[data-estimate]').textContent = fmt('estimate', {
            count:eligible.length, domains:new Set(eligible.map(domainOf)).size, skip:pool.length - eligible.length,
        });
        step('start').disabled = !eligible.length;
        return eligible;
    }
    function phase(state) {
        const setup = state === 'setup';
        const running = state === 'running';
        c('h3').textContent = t[setup ? 'check' : state];
        c('[data-setup]').hidden = !setup;
        c('[data-report]').hidden = setup;
        c('[data-cancel-check]').hidden = !setup;
        c('header button').hidden = running;
        step('start').hidden = !setup;
        step('stop').hidden = !running;
        for (const name of ['finish','retry']) step(name).hidden = state !== 'results';
        step('download').hidden = state !== 'results' || !settings.can('export');
        c('[data-download-restricted]').hidden = state !== 'results' || settings.can('export');
    }
    root.querySelector('[data-operation="check"]').onclick = () => {
        if (!settings.can('check')) return;
        const selected = selectedRows().length;
        scopes.forEach((input, i) => {
            const count = i ? filtered().length : selected;
            input.disabled = !count;
            input.checked = !!count && (i ? !selected : !!selected);
            input.parentElement.querySelector('strong').textContent = total(count);
        });
        check.querySelectorAll('[data-rule]').forEach(box => { box.checked = box.defaultChecked; });
        results.clear();
        phase('setup');
        estimate();
        check.showModal();
        check.scrollTop = 0;
    };
    c('[data-setup]').addEventListener('change', estimate);
    function cells(result) {
        const {item, old, code, http, time} = result;
        return [item.store.shop_name,item.store.domain,status[old],status[code],http,t[code],time];
    }
    function drawResults() {
        const all = [...results.values()];
        const filter = c('[name="result-filter"]:checked').value;
        const shown = all.filter(row => filter === 'all' || (filter === 'changed' ? row.old !== row.code : filter === row.code));
        table(c('.v2-grid'), headers, shown.map(cells));
        c('.v2-grid').querySelectorAll('tbody tr').forEach((row, index) => {
            const badge = el('span', status[shown[index].code]);
            badge.className = 'flt-status';
            badge.dataset.status = tones[shown[index].code];
            row.cells[3].replaceChildren(badge);
        });
        c('[data-counts]').replaceChildren(...['normal','abnormal','review','failed'].map(code => {
            const badge = el('span', status[code] + ' ' + all.filter(row => row.code === code).length);
            badge.className = 'flt-status';
            badge.dataset.status = tones[code];
            return badge;
        }));
        c('progress').max = totalCount;
        c('progress').value = completed;
        c('[data-progress]').textContent = fmt('progress', {count:completed, total:totalCount});
        step('retry').disabled = !all.some(row => row.code === 'failed');
        step('download').disabled = !all.length || !settings.can('export');
    }
    c('[data-result-filters]').addEventListener('change', drawResults);

    function finish(stopped) {
        clearTimeout(timer);
        timer = null;
        queue = [];
        c('[data-current]').textContent = stopped ? t.stopped : '';
        phase('results');
        drawResults();
        if (completed) refresh('check');
    }
    // Simulated outcomes only. One timer tick per unique hostname, no network requests.
    function advance() {
        if (!queue.length) return finish(false);
        const [domain, items] = queue.shift();
        c('[data-current]').textContent = fmt('current', {domain});
        timer = setTimeout(() => {
            const attempt = attempts.get(domain) || 0;
            attempts.set(domain, attempt + 1);
            const code = ['normal','review','failed','normal','abnormal','normal'][(rows.indexOf(items[0]) + attempt) % 6];
            const http = {normal:'200',review:'403',failed:t.empty,abnormal:'404'}[code];
            const now = Date.now();
            for (const item of items) {
                const old = results.get(item)?.old ?? item.store.domain_check_status;
                results.set(item, {item,old,code,http,time:dateTime.format(now)});
                item.checkedAt = now;
                writeValue(item, 'domain_check_status', code);
                completed++;
            }
            drawResults();
            advance();
        }, 320);
    }
    function run(items) {
        if (!check.open || !settings.can('check') || !items.length || timer !== null ||
            items.some(item=>!settings.visible(item) || !rows.includes(item))) return;
        const grouped = new Map();
        for (const item of items) {
            const domain = domainOf(item);
            if (!grouped.has(domain)) grouped.set(domain, []);
            grouped.get(domain).push(item);
        }
        queue = [...grouped];
        totalCount = items.length;
        completed = 0;
        c('[name="result-filter"][value="all"]').checked = true;
        phase('running');
        check.scrollTop = 0;
        c('.v2-grid').scrollTop = 0;
        drawResults();
        advance();
    }
    check.addEventListener('cancel', event => { if (timer !== null) event.preventDefault(); });
    check.addEventListener('close', () => { if (timer !== null) finish(true); });
    step('start').onclick = () => run(estimate());
    step('stop').onclick = () => finish(true);
    step('retry').onclick = () => run([...results.values()].filter(row => row.code === 'failed').map(row => row.item));
    step('download').onclick = () => {
        if (!check.open || !settings.can('check') || !settings.can('export') || timer !== null) return;
        const visible = [...results.values()].filter(({item})=>settings.visible(item) && rows.includes(item));
        if (visible.length) window.StorePreviewWorkbook.download(t.file, headers, visible.map(cells));
    };
    step('finish').onclick = () => check.close();
    return {writeValue, display};
};
