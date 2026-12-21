(function () {
    'use strict';

    function syncAvailability(select) {
        const picker = select.nextElementSibling;
        picker.inert = select.disabled;
        picker.querySelector('summary').setAttribute('aria-disabled', String(select.disabled));
        if (select.disabled) picker.open = false;
    }

    function position(picker) {
        const bounds = picker.closest('.modal-body')?.getBoundingClientRect();
        const footer = picker.closest('form').querySelector('.assistant-form-actions').getBoundingClientRect();
        const rect = picker.getBoundingClientRect();
        const above = rect.top - Math.max(0, bounds?.top || 0) - 10;
        const below = Math.min(innerHeight, bounds?.bottom ?? innerHeight, footer.top) - rect.bottom - 10;
        const up = below < 325 && above > below;
        picker.classList.toggle('opens-up', up);
        picker.classList.add('is-positioned');
        picker.querySelector('.flt-picker-panel').style.maxHeight = Math.max(150, up ? above : below) + 'px';
    }

    function trackOperations(form) {
        const time = form.querySelector('#owner_effective_at');
        if (!time) return;
        // A long-open editor must allow a handover that just occurred.
        const openedAt = Date.now();
        const openedLimit = Date.parse(time.max + '+08:00');
        const syncLimit = () => {
            if (Number.isFinite(openedLimit)) {
                time.max = new Date(openedLimit + Date.now() - openedAt + 8 * 3600000).toISOString().slice(0, 19);
            }
        };
        time.addEventListener('focus', syncLimit);
        time.addEventListener('input', syncLimit);
        const department = form.querySelector('#operation_department_id');
        const region = form.querySelector('#store-region');
        const summary = form.querySelector('[data-operation-changes]');
        const fields = ['shop_name', 'domain', 'project', 'operation_department_id', 'owner_user_id', 'team', 'store-region']
            .map(id => form.querySelector('#' + id)).filter(Boolean);
        const initial = fields.map(field => field.value.trim());
        function update() {
            const option = department?.selectedOptions[0];
            const manual = option ? option.hasAttribute('data-manual-region') && option.value !== '' : region.dataset.brush === '1';
            region.required = manual;
            form.querySelector('[data-required-region]').hidden = !manual;
            if (!time.hasAttribute('data-stored-owner-effective-at')) return;
            const changes = fields.filter((field, i) => field.value.trim() !== initial[i]);
            const changed = !!changes.length;
            if (changed && time.readOnly) time.value = '';
            if (!changed) time.value = time.dataset.storedOwnerEffectiveAt;
            time.readOnly = !changed;
            time.required = changed;
            form.querySelector('[data-owner-time-required]').hidden = !changed;
            summary.hidden = !changed;
            summary.querySelector('span').textContent = changes.map(field =>
                field.closest('.form-group').querySelector('label').textContent.replace('*', '').trim()).join(' / ');
        }
        const schedule = event => {
            if (fields.includes(event.target)) queueMicrotask(update);
        };
        form.addEventListener('input', schedule, true);
        form.addEventListener('change', schedule, true);
        update();
    }

    function initialize(form) {
        if (form.dataset.storePickersReady) return;
        const config = JSON.parse(form.querySelector('[data-store-picker-config]').textContent);
        const text = config.translations;
        const modal = form.closest('.modal-content');
        window.jQuery(form).find('.store-help').tooltip({
            placement: 'auto top', trigger: 'hover focus', container: modal || 'body',
            viewport: {selector: modal || 'body', padding: 10},
        });
        const reveal = form.querySelector('[data-secret-toggle]');
        const secret = form.querySelector('#shopify_client_secret');
        function showSecret(visible) {
            secret.type = visible ? 'text' : 'password';
            reveal.setAttribute('aria-pressed', String(visible));
            reveal.firstElementChild.className = visible ? 'fa fa-eye-slash' : 'fa fa-eye';
        }
        reveal.addEventListener('click', () => showSecret(secret.type === 'password'));
        form.querySelector('#site_builder').addEventListener('change', () => showSecret(false));
        const fields = form.querySelectorAll('select[data-store-picker]');
        const canAdd = select => config.canManage && select.hasAttribute('data-store-quick');
        let pending = false;

        async function saveOption(select, value, remove) {
            if (pending || !canAdd(select)) return;
            const field = select.dataset.storeQuick;
            const picker = select.nextElementSibling;
            const search = picker.querySelector('input[type="search"]');
            const submit = form.querySelector('[data-modal-submit]');
            const error = picker.parentElement.querySelector('[data-picker-error]');
            const fallback = remove ? text.deleteFailed : text.failed;
            pending = true;
            submit.disabled = true;
            picker.setAttribute('aria-busy', 'true');
            error.hidden = true;
            try {
                const response = await fetch(remove ? config.deleteUrl : config.url, {
                    method: remove ? 'DELETE' : 'POST',
                    headers: {Accept: 'application/json', 'X-CSRF-TOKEN': form.elements._token.value},
                    body: new URLSearchParams({field, value}),
                });
                const result = await response.json();
                if (!form.isConnected) return;
                if (!response.ok || result.option?.field !== field || !result.option.value) {
                    error.textContent = result.errors?.value?.[0] || fallback;
                    error.hidden = false;
                    return;
                }
                const saved = result.option.value;
                let option = Array.from(select.options).find(item => item.value === saved);
                if (remove) {
                    // Removing a shared preset must not clear an already assigned store value.
                    if (option.selected) option.removeAttribute('data-removable');
                    else option.remove();
                } else {
                    if (!option) {
                        option = new Option(saved, saved);
                        select.add(option);
                    }
                    option.dataset.removable = '';
                    option.selected = true;
                }
                search.value = '';
                search.dispatchEvent(new Event('input'));
                select.dispatchEvent(new Event('change', {bubbles: !remove}));
                if (!remove && !select.multiple) {
                    picker.open = false;
                    picker.querySelector('summary').focus({preventScroll: true});
                }
            } catch {
                error.textContent = fallback;
                error.hidden = false;
            } finally {
                pending = false;
                submit.disabled = false;
                picker.removeAttribute('aria-busy');
            }
        }

        function renderOption(select, option, label) {
            // Only the backing select belongs in the store form and its validation.
            label.querySelector('input').removeAttribute('name');
            // Keep the empty option serializable for clearing, without offering it as a choice.
            if (option.value === '') return document.createDocumentFragment();
            if (!canAdd(select) || !option.hasAttribute('data-removable')) return label;
            const wrapper = document.createElement('div');
            wrapper.className = 'assistant-picker-item';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'assistant-picker-remove';
            button.title = text.delete;
            button.setAttribute('aria-label', text.delete + ' ' + option.text);
            button.textContent = '×';
            button.addEventListener('click', () => {
                if (!pending && window.confirm(text.confirmDelete.replace(':value', () => option.text))) {
                    saveOption(select, option.value, true);
                }
            });
            wrapper.append(label, button);
            return wrapper;
        }

        function addEditor(select, search) {
            const row = document.createElement('div');
            row.className = 'assistant-picker-add';
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-primary';
            button.textContent = text.add;
            button.disabled = true;
            search.maxLength = 100;
            search.before(row);
            row.append(search, button);
            const error = document.createElement('span');
            error.dataset.pickerError = '';
            error.className = 'help-block text-danger';
            error.setAttribute('role', 'alert');
            error.hidden = true;
            select.nextElementSibling.after(error);
            search.addEventListener('input', () => {
                const value = search.value.trim().toLocaleLowerCase();
                error.hidden = true;
                button.disabled = !value || Array.from(select.options).some(option =>
                    [option.value, option.text].some(item => item.trim().toLocaleLowerCase() === value));
            });
            button.addEventListener('click', () => saveOption(select, search.value.trim(), false));
        }

        fields.forEach(select => {
            const name = select.labels[0].textContent.replace('*', '').trim();
            Object.assign(select.dataset, {
                filterMultiselect: '', noResults: text.empty, clearText: text.clear,
                selectAllText: text.selectAll, selectedText: text.selected,
                searchPlaceholder: (canAdd(select) ? text.quickSearch : text.search).replace(':field', name),
            });
        });
        window.ErpAssistantFilterMultiselect.initialize(form, {dynamic: true, renderOption});
        fields.forEach(select => {
            const picker = select.nextElementSibling;
            const search = picker.querySelector('input[type="search"]');
            const summary = picker.querySelector('summary');
            const label = select.labels[0];
            if (select.multiple) {
                const showNames = () => { summary.textContent = summary.title; };
                select.addEventListener('change', showNames);
                showNames();
            }
            label.id = select.id + '-picker-label';
            summary.setAttribute('aria-labelledby', label.id + ' ' + summary.id);
            label.addEventListener('click', event => {
                event.preventDefault();
                if (!select.disabled) summary.click();
            });
            syncAvailability(select);
            if (canAdd(select)) addEditor(select, search);
            picker.addEventListener('toggle', () => {
                if (picker.open) position(picker);
                else {
                    picker.classList.remove('is-positioned');
                    search.value = '';
                    search.dispatchEvent(new Event('input'));
                }
            });
            picker.addEventListener('keydown', event => {
                if (event.key === 'Escape' && picker.open) {
                    event.preventDefault();
                    event.stopPropagation();
                    picker.open = false;
                    summary.focus({preventScroll: true});
                } else if (event.key === 'Enter' && event.target === search && !event.isComposing) {
                    event.preventDefault();
                    const add = picker.querySelector('.assistant-picker-add button');
                    if (add && !add.disabled) add.click();
                }
            });
        });
        form.addEventListener('submit', event => {
            if (!pending) return;
            event.preventDefault();
            event.stopImmediatePropagation();
        }, true);
        trackOperations(form);
        form.dataset.storePickersReady = '1';
    }

    // The existing document handler has already rebuilt the owner options and calculated the region.
    window.addEventListener('change', event => {
        if (!event.target.matches('[data-owner-operation-department], [data-owner-user]')) return;
        const form = event.target.closest('form[data-store-pickers-ready]');
        if (!form) return;
        form.querySelectorAll('[data-owner-user], [data-store-region]').forEach(select => {
            syncAvailability(select);
            if (select !== event.target) select.dispatchEvent(new Event('change'));
        });
    });
    window.addEventListener('resize', () => {
        document.querySelectorAll('.assistant-editor-grid .flt-picker[open]').forEach(position);
    });
    window.ErpAssistantStorePickers = {initialize};
    document.querySelectorAll('.assistant-domain-store-form:not([data-modal-form])').forEach(initialize);
})();
