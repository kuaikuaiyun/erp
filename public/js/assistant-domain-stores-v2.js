(() => {
    'use strict';

    const root = document.querySelector('.store-v2');
    if (!root) return;
    const text = JSON.parse(root.dataset.text);
    const format = (key, values) => text[key].replace(/:(\w+)/g, (_, name) => values[name]);

    function notify(message, error = false) {
        window.ErpAdminNotifier.notify({type: error ? 'error' : 'success', message});

        // A native modal makes notifications outside it inert behind the backdrop.
        const dialog = root.querySelector('dialog[open]');
        const stack = document.getElementById('erp-admin-notifications');
        if (!stack) return;
        const host = dialog || document.body;
        if (stack.parentNode !== host) host.appendChild(stack);
    }
    root.addEventListener('close', event => {
        const stack = document.getElementById('erp-admin-notifications');
        if (stack?.parentNode === event.target && !event.target.open) document.body.appendChild(stack);
    }, true);

    const form = root.querySelector('form');
    const more = form.querySelector('#store-v2-more');
    const toggle = form.querySelector('.store-v2-toggle');
    const fields = Array.from(form.querySelectorAll('[data-filter]'));
    const ranges = [...form.querySelectorAll('[data-range-key]')].map(box => ({
        key: box.dataset.rangeKey, from: box.firstElementChild, to: box.lastElementChild,
    }));
    const pageSize = root.querySelector('[data-size]');
    const previous = root.querySelector('[data-prev]');
    const next = root.querySelector('[data-next]');
    const selectPage = root.querySelector('[data-select-page]');
    const clearSelection = root.querySelector('[data-clear-selection]');
    const selection = root.querySelector('[data-selection]');
    // One tbody keeps a store and its note together during filtering and paging.
    const rows = Array.from(root.querySelectorAll('tbody[data-store]'), group => ({
        group,
        checkbox: group.querySelector('[data-select-store]'),
        store: JSON.parse(group.dataset.store),
    }));
    // Keep an unbound row even when every simulation record is deleted.
    const rowTemplate = rows[0].group.cloneNode(true);
    const listTable = rows[0].group.parentElement;
    function insertStores(items) {
        const fragment = document.createDocumentFragment();
        for (const item of items) {
            item.checkbox.addEventListener('change',updateSelection);
            fragment.append(item.group);
        }
        rows.unshift(...items);
        listTable.tHead.after(fragment);
        page = 1;
        refresh();
        const matched = new Set(matches);
        return items.filter(item=>matched.has(item)).length;
    }
    let visible = [];
    let matches = rows;
    let page = 1;

    // Keep the original select as the source of truth for the shared pickers.
    window.ErpAssistantFilterMultiselect.initialize(form, {dynamic: true});
    form.querySelectorAll('select[data-filter-multiselect]').forEach(select => {
        const picker = select.nextElementSibling;
        const summary = picker.querySelector('summary');
        if (select.dataset.searchable === '0') {
            picker.querySelector('input[type="search"]').hidden = true;
            picker.querySelector('.flt-picker-actions').hidden = true;
        }
        summary.setAttribute('aria-labelledby', 'label-' + select.id + ' ' + summary.id);
    });

    function hasValue(field) {
        return field.value.trim() !== '';
    }

    function updateToggle() {
        const count = fields.filter(field => more.contains(field) && hasValue(field)).length +
            ranges.filter(({from,to}) => from.value || to.value).length;
        const label = more.hidden ? text.more : text.less;
        toggle.querySelector('span').textContent = count ? label + format('active', {count}) : label;
        toggle.setAttribute('aria-expanded', String(!more.hidden));
        toggle.querySelector('i').className = more.hidden ? 'fa fa-angle-down' : 'fa fa-angle-up';
    }

    function updateSelection() {
        const count = visible.filter(item => item.checkbox.checked).length;
        root.querySelectorAll('[data-operation]:not([data-operation="check"])').forEach(button => {
            button.disabled = !count;
        });
        settings.updateButtons();
        selectPage.disabled = visible.length === 0;
        selectPage.checked = count > 0 && count === visible.length;
        selectPage.indeterminate = count > 0 && count < visible.length;
        selection.textContent = count ? format('selected', {count}) : '';
        clearSelection.hidden = count === 0;
    }

    function selectVisible(checked) {
        visible.forEach(item => { item.checkbox.checked = checked; });
        updateSelection();
    }

    rows.forEach(item => item.checkbox.addEventListener('change', updateSelection));
    selectPage.addEventListener('change', () => selectVisible(selectPage.checked));
    clearSelection.addEventListener('click', () => selectVisible(false));

    function renderPage() {
        const size = Number(pageSize.value);
        const pages = Math.max(1, Math.ceil(matches.length / size));
        page = Math.min(pages, Math.max(1, page));
        const start = (page - 1) * size;
        visible = matches.slice(start, start + size);
        rows.forEach(item => {
            item.checkbox.checked = false;
            item.group.hidden = true;
        });
        updateSelection();
        visible.forEach((item, index) => {
            item.group.hidden = false;
            item.group.classList.toggle('is-striped', index % 2 === 1);
            // Include clipped values after a column resize without replacing copy/history tooltips.
            for (const cell of item.group.querySelectorAll('[data-column],.store-v2-note-content span:last-child')) {
                if (cell.querySelector('.v2-cell-tools')) continue;
                cell.title = cell.textContent.trim();
            }
        });
        root.querySelector('.store-v2-total').textContent = format('total', {count: matches.length});
        root.querySelector('.store-v2-empty').hidden = matches.length > 0;
        root.querySelector('[data-range]').textContent = matches.length
            ? format('range', {start: start + 1, end: start + visible.length}) : text.no_rows;
        root.querySelector('[data-page]').textContent = format('page', {page, pages});
        previous.disabled = page === 1;
        next.disabled = page === pages;
        root.querySelector('.flt-table-scroll').scrollTop = 0;
    }

    let activeTests = [];
    let records;
    const keywordFields = ['shop_name','domain','email','team','project','user_name','owner','erp',
        'credit_card','wallet','paypal','other_payment','shop_login_url','payment_card','last_operator','remark'];
    function filterTest(field) {
        const key = field.name;
        const value = field.value.trim().toLowerCase();
        if (key === 'keyword') {
            const terms = [...new Set(value.split(/[,，]/).map(term => term.trim()).filter(Boolean))];
            return item => {
                const values = keywordFields.map(name => item.store[name]).flat().concat(records.historicalValues(item));
                return !terms.length || values.some(v => {
                    const normalized = String(v ?? '').toLowerCase();
                    return terms.some(term => normalized.includes(term));
                });
            };
        }
        if (key === 'domain_renewal_status') {
            return item => value === 'exempt' ? !!item.exemption : item.due;
        }
        if (field.tagName !== 'SELECT') {
            return item => (item.store[key] ?? '').toLowerCase().includes(value);
        }
        const selected = new Set([...field.selectedOptions].map(option => option.value));
        return item => {
            if (key === 'access') return item.access.some(name => selected.has(name));
            const raw = key === 'region' ? item.history.at(-1).region : item.store[key];
            const values = [raw].flat().filter(Boolean);
            return values.length ? values.some(v => selected.has(v)) : selected.has('__unmatched__');
        };
    }
    function applyFilters() {
        records.renderRenewals();
        matches = rows.filter(item => settings.visible(item) && activeTests.every(test => test(item)));
        renderPage();
    }
    function refresh(action) {
        if (action) records.audit(action);
        for (const field of fields.filter(field => ['team','erp','project','site_builder','credit_card','wallet','paypal','other_payment'].includes(field.name))) {
            const known = new Set([...field.options].map(option => option.value));
            for (const value of new Set(rows.flatMap(item => item.store[field.name]))) {
                if (value && !known.has(value)) field.add(new Option(value, value));
            }
        }
        applyFilters();
    }

    function query() {
        const tests = fields.filter(hasValue).map(filterTest);
        for (const range of ranges) {
            const {key} = range, from = range.from.value, to = range.to.value;
            if (!from && !to) continue;
            if (from && to && from > to) {
                more.hidden = false;
                updateToggle();
                range.to.focus();
                notify(form.dataset.invalidRange, true);
                return;
            }
            tests.push(({store}) => {
                const date = store[key]?.slice(0,10);
                return date && (!from || date >= from) && (!to || date <= to);
            });
        }
        activeTests = tests;
        page = 1;
        applyFilters();
    }

    toggle.addEventListener('click', () => {
        more.hidden = !more.hidden;
        updateToggle();
    });
    more.addEventListener('input', updateToggle);
    more.addEventListener('change', updateToggle);
    form.addEventListener('submit', event => {
        event.preventDefault();
        form.querySelectorAll('details[open]').forEach(picker => { picker.open = false; });
        query();
    });
    form.addEventListener('reset', () => {
        // Native reset restores option.selected after this event, without emitting change.
        window.setTimeout(() => {
            form.querySelectorAll('details').forEach(picker => { picker.open = false; });
            form.querySelectorAll('select[data-filter-multiselect]').forEach(select => {
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });
            updateToggle();
            query();
        }, 0);
    });
    pageSize.addEventListener('change', () => { page = 1; renderPage(); });
    previous.addEventListener('click', () => { page--; renderPage(); });
    next.addEventListener('click', () => { page++; renderPage(); });
    const create = root.querySelector('[data-store-dialog="create"]');
    const entry = create.querySelector('form').elements;
    const groups = JSON.parse(create.dataset.groups);
    const importDialog = root.querySelector('[data-store-dialog="import"]');
    const exportDialog = root.querySelector('[data-store-dialog="export"]');
    const selectedRows = () => visible.filter(item => item.checkbox.checked && settings.visible(item));
    const owner = entry.owner_user;
    const department = entry.owner_operation_department;

    // The shared picker snapshots options at initialization. Keep all sample owners
    // mounted and disable those outside the current department.
    const accounts = JSON.parse(create.dataset.accounts);
    const settings = window.initializeStoreSettings({
        root, rows, create, groups, refresh, notify,
        restart() {
            page = 1;
            activeTests = [];
            form.reset();
            refresh();
        },
    });
    const selects = [...create.querySelectorAll('[data-entry-picker]')];
    selects.forEach(select => { select.dataset.filterMultiselect = ''; });
    const removeDialog = root.querySelector('.v2-remove-dialog');
    const erpEditor = create.querySelector('[data-erp-editor]');
    const erpName = erpEditor.querySelector('input');
    const addErp = create.querySelector('[data-add-erp]');
    const saveErp = erpEditor.querySelector('[data-save-erp]');
    const erpTags = addErp.parentElement;
    const normalized = value => value.trim().toLowerCase();

    function bindAdd(input, button, options, add) {
        const validate = () => {
            const key = normalized(input.value);
            button.disabled = !key || options().some(item => normalized(item.value) === key);
        };
        input.addEventListener('input', validate);
        input.addEventListener('keydown', event => {
            if (event.key !== 'Enter' || event.isComposing) return;
            event.preventDefault();
            button.click();
        });
        button.addEventListener('click', () => {
            if (!settings.can('quick')) return;
            validate();
            if (button.disabled) return;
            add(input.value.trim());
            input.value = '';
            button.disabled = true;
        });
        validate();
    }

    removeDialog.querySelector('[data-cancel-remove]').addEventListener('click', () => removeDialog.close());
    function removable(label, value, remove) {
        const wrapper = document.createElement('div');
        wrapper.className = 'v2-quick-item';
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'v2-quick-remove';
        button.textContent = '×';
        button.setAttribute('aria-label', format('quick_remove', {value}));
        button.addEventListener('click', event => {
            event.stopPropagation();
            if (!settings.can('quick')) return;
            removeDialog.querySelector('p').textContent = format('quick_confirm', {value});
            removeDialog.querySelector('[data-confirm-remove]').onclick = () => {
                removeDialog.close();
                if (settings.can('quick')) remove();
            };
            removeDialog.showModal();
        });
        wrapper.append(label, button);
        return wrapper;
    }

    function closeErpEditor() {
        erpEditor.hidden = true;
        erpName.value = '';
        saveErp.disabled = true;
        addErp.hidden = false;
    }
    addErp.addEventListener('click', () => {
        if (!settings.can('quick')) return;
        erpEditor.hidden = false;
        addErp.hidden = true;
        erpName.focus();
    });
    erpEditor.querySelector('[data-cancel-erp]').addEventListener('click', closeErpEditor);
    bindAdd(erpName, saveErp, () => [...erpTags.querySelectorAll('input')], value => {
        const label = erpTags.querySelector('label').cloneNode(true);
        const checkbox = label.querySelector('input');
        checkbox.value = value;
        checkbox.checked = true;
        label.querySelector('span').textContent = value;
        const tag = removable(label, value, () => tag.remove());
        addErp.before(tag);
        closeErpEditor();
        checkbox.focus();
    });

    function quickSearch(select, search, picker) {
        const row = document.createElement('div');
        row.className = 'v2-quick-row';
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'flt-btn flt-primary';
        button.textContent = text.quick_add;
        search.maxLength = 100;
        search.placeholder = format('quick_search', {field: select.dataset.quickLabel});
        search.setAttribute('aria-label', search.placeholder);
        search.before(row);
        row.append(search, button);
        picker.addEventListener('toggle', () => { if (!picker.open) button.disabled = true; });
        bindAdd(search, button, () => [...select.options], value => {
            const option = new Option(value, value, false, true);
            option.dataset.custom = 'true';
            select.add(option);
            picker.open = false;
            syncPicker(select);
            picker.querySelector('summary').focus({preventScroll: true});
        });
    }

    window.ErpAssistantFilterMultiselect.initialize(create, {
        dynamic: true,
        renderOption(select, option, label) {
            if (!option.dataset.custom) return label;
            return removable(label, option.value, () => {
                if (option.selected) select.selectedIndex = 0;
                option.remove();
                syncPicker(select);
            });
        },
    });

    function syncPicker(select) {
        const picker = select.nextElementSibling;
        picker.inert = select.disabled;
        picker.querySelector('summary').setAttribute('aria-disabled', String(select.disabled));
        picker.querySelector('input[type="search"]').value = '';
        select.dispatchEvent(new Event('change'));
    }

    function positionPanel(picker) {
        const rect = picker.getBoundingClientRect();
        const dialog = picker.closest('dialog');
        const above = rect.top - dialog.querySelector('header').getBoundingClientRect().bottom - 10;
        const below = dialog.querySelector('footer').getBoundingClientRect().top - rect.bottom - 10;
        const panel = picker.querySelector('.flt-picker-panel');
        const up = below < 325 && above > below;
        picker.classList.toggle('opens-up', up);
        picker.classList.add('is-positioned');
        panel.style.maxHeight = Math.max(0, up ? above : below) + 'px';
    }

    function reposition() {
        const picker = root.querySelector('dialog[open] .flt-picker[open]');
        if (picker) positionPanel(picker);
    }
    create.addEventListener('scroll', reposition);
    root.querySelector('[data-batch]').addEventListener('scroll', reposition);
    window.addEventListener('resize', reposition);
    root.addEventListener('keydown', event => {
        const picker = root.querySelector('dialog[open] .flt-picker[open]');
        if (!picker) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            picker.open = false;
            picker.querySelector('summary').focus({preventScroll: true});
        }
        if (event.key === 'Enter' && event.target.type === 'search') event.preventDefault();
    });

    selects.forEach(select => {
        const picker = select.nextElementSibling;
        const summary = picker.querySelector('summary');
        const search = picker.querySelector('input[type="search"]');
        const error = document.getElementById('error-' + select.id);
        summary.setAttribute('aria-labelledby', 'label-' + select.id + ' ' + summary.id);
        summary.setAttribute('aria-describedby', error.id);
        if (select.hasAttribute('data-quick-label')) quickSearch(select, search, picker);
        search.hidden = select.dataset.searchable === '0';
        picker.querySelector('.flt-picker-actions').hidden = search.hidden;
        picker.addEventListener('toggle', () => {
            if (!picker.open) {
                picker.classList.remove('is-positioned');
                search.value = '';
                return;
            }
            positionPanel(picker);
        });
        select.addEventListener('change', () => {
            error.hidden = true;
            summary.removeAttribute('aria-invalid');
        });
    });

    // Hidden selects cannot receive native validation focus.
    const createForm = create.querySelector('form');
    createForm.noValidate = true;
    function updateOwner() {
        const code = department.value;
        const manual = code === 'reserve' || code === 'brush';
        entry.region.disabled = !manual;
        owner.disabled = !code || code === 'reserve';
        owner.required = !owner.disabled;
        create.querySelector('[data-entry="owner_user"] b').hidden = !owner.required;
        owner.selectedIndex = 0;
        for (const option of owner.options) {
            option.disabled = !!option.value && option.dataset.department !== code;
        }
        syncPicker(owner);
        entry.region.selectedIndex = 0;
        updateTeam();
    }

    function updateTeam() {
        const account = settings.account(owner.value);
        entry.team.value = account?.team || '';
        if (entry.region.disabled) entry.region.value = account?.region || '';
        syncPicker(entry.region);
    }

    function updateApp() {
        const system = entry.site_builder.value.trim().toLowerCase();
        const fieldsBySystem = {
            shopify: ['store_prefix', 'tongtu_prefix', 'shopify_client_id', 'shopify_client_secret'],
            xshoppy: ['api_key', 'password'],
            shopline: ['token'], shopyy: ['token'], nbc: ['token'],
        };
        const section = create.querySelector('[data-section="account"]');
        const keys = Object.hasOwn(fieldsBySystem, system) ? fieldsBySystem[system] : [];
        section.hidden = !keys.length;
        section.querySelectorAll('[data-entry]').forEach(field => {
            field.hidden = !keys.includes(field.dataset.entry);
            if (field.hidden) field.querySelector('input').value = '';
        });
    }

    department.addEventListener('change', updateOwner);
    owner.addEventListener('change', updateTeam);
    entry.site_builder.addEventListener('change', updateApp);
    function enableColumnResize() {
        const table = root.querySelector('.flt-table-scroll table');
        const headers = [...table.tHead.rows[0].cells];
        let defaults, widths;
        function freeze() {
            if (widths) return;
            defaults = headers.map(th=>th.getBoundingClientRect().width);
            widths = defaults.slice();
            headers.forEach((th,i)=>th.style.width = widths[i]+'px');
            table.classList.add('v2-sized');
        }
        function resize(th,width) {
            const min = Math.max(90,th.firstElementChild.offsetWidth + 30);
            const next = Math.max(min,Math.min(960,width));
            widths[th.cellIndex] = next;
            th.style.width = next+'px';
            table.style.width = widths.reduce((sum,w)=>sum+w,0)+'px';
            th.lastElementChild.setAttribute('aria-valuenow',Math.round(next));
        }
        for (const th of headers.filter(cell=>cell.dataset.resizeLabel)) {
            const name = document.createElement('span');
            name.textContent = th.textContent;
            const grip = document.createElement('span');
            grip.className = 'v2-resize';
            grip.title = th.dataset.resizeLabel;
            grip.tabIndex = 0;
            grip.setAttribute('role','separator');
            grip.setAttribute('aria-orientation','vertical');
            grip.setAttribute('aria-label',grip.title);
            grip.setAttribute('aria-valuemax','960');
            th.replaceChildren(name,grip);
            grip.onfocus = ()=>grip.setAttribute('aria-valuenow',th.offsetWidth);
            grip.onpointerdown = event=>{
                if (event.button !== 0 || !event.isPrimary) return;
                event.preventDefault();
                grip.setPointerCapture(event.pointerId);
                const start = event.clientX, width = th.getBoundingClientRect().width;
                grip.onpointermove = move=>{
                    if (move.pointerId !== event.pointerId) return;
                    freeze();
                    resize(th,width+move.clientX-start);
                };
                grip.onlostpointercapture = ()=>{ grip.onpointermove = null; };
            };
            grip.ondblclick = ()=>{ if (defaults) resize(th,defaults[th.cellIndex]); };
            grip.onkeydown = event=>{
                if (!['ArrowLeft','ArrowRight','Home'].includes(event.key)) return;
                event.preventDefault();
                freeze();
                resize(th,event.key === 'Home' ? defaults[th.cellIndex]
                    : widths[th.cellIndex]+(event.key === 'ArrowLeft' ? -12 : 12));
            };
        }
    }
    enableColumnResize();

    function downloadSamples(dialog, items, name) {
        const labels = JSON.parse(dialog.dataset.fields);
        const keys = Object.keys(labels);
        const data = items.map(({group, store}) => {
            const values = Object.fromEntries(Array.from(group.querySelectorAll('[data-column]'),
                cell => [cell.dataset.column, cell.textContent.trim()]));
            return keys.map(key => {
                if (['remark','access','domain_expires_at','shop_login_url','user_name','plan_expires_at','store_prefix','tongtu_prefix'].includes(key)) return store[key];
                if (store[key] === '' || (Array.isArray(store[key]) && !store[key].length)) return '';
                return values[key] ?? '';
            });
        });
        window.StorePreviewWorkbook.download(name, Object.values(labels), data);
    }

    function prepareExport() {
        const selected = selectedRows().length;
        exportDialog.querySelectorAll('[name="scope"]').forEach(input => {
            const count = input.value === 'selected' ? selected : matches.length;
            input.disabled = count === 0;
            input.checked = count > 0 && input.value === (selected ? 'selected' : 'filtered');
            input.parentElement.querySelector('strong').textContent = format('total', {count});
        });
        exportDialog.querySelector('[data-empty-export]').hidden = matches.length > 0;
        exportDialog.querySelector('[type="submit"]').disabled = !matches.length;
    }

    root.querySelectorAll('[data-open-store-dialog]').forEach(button => {
        const dialog = root.querySelector('[data-store-dialog="' + button.dataset.openStoreDialog + '"]');
        const editor = dialog.querySelector('form');
        button.addEventListener('click', () => {
            if (!settings.can(button.dataset.openStoreDialog)) return;
            if (dialog === create) {
                records.prepareCreate();
                selects.forEach(syncPicker);
                const now = new Date(Date.now() + 8 * 3600000);
                entry.owner_effective_at.max = now.toISOString().slice(0, 16);
                records.startEntry();
            } else if (dialog === exportDialog) {
                prepareExport();
            }
            dialog.showModal();
            dialog.scrollTop = 0;
        });
        dialog.querySelectorAll('[data-dismiss-preview]').forEach(close => {
            close.addEventListener('click', () => dialog === create ? records.requestClose() : dialog.close());
        });
        dialog.addEventListener('close', () => {
            editor.querySelectorAll('details[open]').forEach(picker => { picker.open = false; });
            editor.reset();
            if (dialog === create) closeErpEditor();
        });
        editor.addEventListener('submit', event => {
            event.preventDefault();
            if (dialog === create) {
                records.submitEntry();
                return;
            }
            if (dialog === exportDialog) {
                if (!dialog.open || !settings.can('export')) return;
                const items = editor.elements.scope.value === 'selected' ? selectedRows() : matches.filter(settings.visible);
                if (items.length) downloadSamples(dialog, items, dialog.dataset.exportName);
                dialog.close();
            } else {
                importer.commit();
            }
        });
    });

    const operations = window.initializeStoreOperations({
        notify, purchase: email => records.purchase(email),
        root, create, rows, settings, selectedRows, filtered: () => matches, refresh,
        total: count => format('total', {count}),
        resetEditor() {
            create.querySelector('form').reset();
            closeErpEditor();
            selects.forEach(syncPicker);
        },
    });
    const assignment = window.StoreAssignmentPreview.initialize({
        root, rows, selectedRows, create, groups, accounts, settings, refresh, notify, positionPanel, reposition, syncPicker,
        formatCount: count => root.querySelector('[data-assignment]').dataset.count.replace(':count', count),
    });
    records = window.initializeStoreRecords({
        root, rows, create, settings, selectedRows, refresh, notify, operations, assignment, syncPicker, selects, rowTemplate, insertStores, groups,
    });
    const importer = window.initializeStoreImport({dialog:importDialog,create,rows,settings,records,assignment,notify});
    more.hidden = true;
    updateToggle();
    refresh();
})();
