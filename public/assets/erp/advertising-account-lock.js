(function () {
    'use strict';

    function refresh(field) {
        if (!window.jQuery || field.tagName !== 'SELECT') return;
        window.jQuery(field).trigger('change.select2');
        if (window.jQuery.fn.selectpicker) window.jQuery(field).selectpicker('refresh');
    }

    function lock(field, locked, hint) {
        if (field.tagName === 'SELECT') field.disabled = locked;
        else field.readOnly = locked;
        field.title = locked ? hint : '';
        refresh(field);
    }

    function key(value) {
        return String(value || '').trim().toLowerCase().replace(/藍/g, '蓝');
    }

    function choose(field, value, id) {
        if (field.tagName !== 'SELECT') {
            field.value = value;
            return true;
        }
        const options = Array.from(field.options);
        const option = id
            ? options.find(item => item.value === String(id) && key(item.dataset.media) === key(value))
            : options.find(item => item.value === value) || options.find(item => key(item.value) === key(value));
        field.value = option ? option.value : '';
        return Boolean(option && option.value);
    }

    // Keep the numeric separators in sync with AdvertisingAccountDirectory::key.
    function numberKey(number) {
        const digits = number.replace(/[\s\-‐‑–—−－]+/gu, '');
        return /^[0-9]+$/.test(digits) ? digits : '';
    }

    window.advertisingStoreOptions = function (stores, selected) {
        return '<option value="">请选择绑定店铺域名</option>' + stores.map(store => {
            const label = store.domain + (store.shop_name ? '（' + store.shop_name + '）' : '')
                + ' · ' + (store.project || '未设置项目');
            const option = new Option(label, store.id, String(store.id) === String(selected || ''));
            option.dataset.projectError = store.project_error || '';
            return option.outerHTML;
        }).join('');
    };

    const storeSelector = 'select[name$="[assistant_domain_store_id]"]';

    function checkStore(select) {
        if (!select) return true;
        const option = select.options[select.selectedIndex];
        const error = option && option.dataset.projectError || '';
        const cell = select.closest('.js-applovin-store, td');
        let warning = cell.querySelector('.ad-store-project-warning');
        if (error && !warning) {
            warning = document.createElement('div');
            warning.className = 'ad-store-project-warning text-danger';
            warning.setAttribute('role', 'alert');
            warning.style.cssText = 'font-size:12px;white-space:normal;overflow-wrap:anywhere;margin-top:5px';
            cell.appendChild(warning);
        }
        if (error) {
            if (warning.textContent !== error) warning.textContent = error;
            select.setAttribute('aria-invalid', 'true');
        } else {
            if (warning) warning.remove();
            select.removeAttribute('aria-invalid');
        }
        select.setCustomValidity(error);
        return !error;
    }

    window.bindAdvertisingAccounts = function (body, accounts, messages, hooks) {
        if (!body) return;
        const selector = 'input[name$="[account_number]"]';
        const variants = new Map();
        Object.keys(accounts).forEach(number => {
            const digits = numberKey(number);
            if (digits) variants.set(digits, variants.has(digits) ? false : number);
        });

        function sync(input) {
            const row = input.closest('tr');
            if (!row || row.closest('fieldset[disabled]')) return;
            input.placeholder = messages.number_hint;
            const name = row.querySelector('[name$="[account_name]"]');
            const entered = input.value.trim();
            const number = Object.prototype.hasOwnProperty.call(accounts, entered)
                ? entered : variants.get(numberKey(entered));
            const saved = number ? accounts[number] : null;
            const previous = row.dataset.matchedAdvertisingAccount;
            const agency = row.querySelector('.ad-agency-name, [name$="[agency]"]');
            const media = row.querySelector('.ad-media, [name$="[media]"], [name$="[media_source]"]');
            const timezone = row.querySelector('select[name$="[timezone]"]');
            if (!agency || !media || !name || !timezone) return;

            if (saved) row.dataset.matchedAdvertisingAccount = number;
            else delete row.dataset.matchedAdvertisingAccount;
            const changed = previous && previous !== number;
            const store = row.querySelector('select[name$="[assistant_domain_store_id]"]');
            if (changed && store && row.dataset.autoBoundStore === store.value) {
                store.value = '';
                refresh(store);
                delete row.dataset.autoBoundStore;
            }
            const validAgency = choose(agency, saved ? saved.agency : '');
            if (hooks) hooks.fillMedia(row, agency.value);
            const validMedia = choose(media, saved ? saved.media : '', saved && media.matches('.ad-media') ? saved.agency_id : null);
            name.value = saved ? saved.account_name : '';
            if (!saved || changed || saved.timezone) timezone.value = saved ? saved.timezone : '';
            if (hooks) {
                hooks.recalculate(row);
                const bound = saved && key(saved.media) === 'applovin' && hooks.boundStore(row);
                if (bound && store && Array.from(store.options).some(option => option.value === String(bound))) {
                    store.value = String(bound);
                    row.dataset.autoBoundStore = store.value;
                    refresh(store);
                }
            }
            checkStore(store);
            const hint = saved ? messages.locked : messages.number_hint;
            [agency, media, name].forEach(field => {
                if (field.tagName === 'SELECT') {
                    const placeholder = field.querySelector('option[value=""]');
                    if (placeholder) placeholder.textContent = messages.name_hint;
                } else {
                    field.placeholder = messages.name_hint;
                }
                lock(field, true, hint);
            });
            lock(timezone, !saved || Boolean(saved.timezone), hint);
            if (saved && !saved.timezone) timezone.title = messages.missing_timezone;
            input.removeAttribute('pattern');
            let error = '';
            if (number === false) error = messages.ambiguous;
            else if (entered && !saved) error = messages.unknown;
            else if (saved && (!validAgency || !validMedia)) error = messages.invalid;
            input.setCustomValidity(error);
            input.title = error || messages.number_hint;
        }

        function handle(event) {
            if (event.target.matches(selector)) sync(event.target);
        }
        // Select2 triggers a jQuery change; ordinary selects dispatch a native change.
        if (window.jQuery) {
            window.jQuery(body).on('change', storeSelector, function () { checkStore(this); });
        } else {
            body.addEventListener('change', event => {
                if (event.target.matches(storeSelector)) checkStore(event.target);
            });
        }
        body.addEventListener('invalid', event => {
            const select = event.target;
            if (select.matches(storeSelector) && !checkStore(select)) {
                event.preventDefault();
                select.closest('.js-applovin-store, td').scrollIntoView({block: 'center'});
            }
        }, true);
        const form = body.closest('form');
        if (form) form.addEventListener('submit', event => {
            const invalid = Array.from(body.querySelectorAll(storeSelector))
                .find(select => !select.matches(':disabled') && !checkStore(select));
            if (invalid) {
                event.preventDefault();
                event.stopImmediatePropagation();
                invalid.closest('.js-applovin-store, td').scrollIntoView({block: 'center'});
            }
        }, true);
        body.addEventListener('input', handle);
        body.addEventListener('change', handle);
        body.querySelectorAll(selector).forEach(sync);
        new MutationObserver(records => {
            for (const record of records) {
                for (const node of record.addedNodes) {
                    if (node.nodeType !== 1) continue;
                    if (node.matches(storeSelector)) checkStore(node);
                    node.querySelectorAll(selector).forEach(sync);
                }
            }
        }).observe(body, {childList: true, subtree: true});
    };
})();
