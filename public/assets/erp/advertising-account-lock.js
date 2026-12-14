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

    window.bindAdvertisingAccounts = function (body, accounts, messages, hooks) {
        if (!body) return;
        const selector = 'input[name$="[account_number]"]';
        function sync(input) {
            const row = input.closest('tr');
            if (!row || row.closest('fieldset[disabled]')) return;
            input.placeholder = messages.number_hint;
            const name = row.querySelector('[name$="[account_name]"]');
            if (name) name.placeholder = messages.name_hint;
            const number = input.value.trim();
            const saved = number && Object.prototype.hasOwnProperty.call(accounts, number) ? accounts[number] : null;
            const previous = row.dataset.matchedAdvertisingAccount;
            if (!saved && !previous) return;
            const agency = row.querySelector('.ad-agency-name, [name$="[agency]"]');
            const media = row.querySelector('.ad-media, [name$="[media]"], [name$="[media_source]"]');
            const timezone = row.querySelector('select[name$="[timezone]"]');
            if (!agency || !media || !name || !timezone) return;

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
            [agency, media, name].forEach(field => lock(field, Boolean(saved), messages.locked));
            if (!saved && media.matches('.js-media')) media.disabled = true;
            lock(timezone, Boolean(saved && saved.timezone), messages.locked);
            if (saved && !saved.timezone) timezone.title = messages.missing_timezone;
            if (saved) input.removeAttribute('pattern');
            else input.pattern = '[0-9]+(-[0-9]+)*';
            input.setCustomValidity(saved && (!validAgency || !validMedia) ? messages.invalid : '');
            if (saved) row.dataset.matchedAdvertisingAccount = number;
            else delete row.dataset.matchedAdvertisingAccount;
        }

        function handle(event) {
            if (event.target.matches(selector)) sync(event.target);
        }
        body.addEventListener('input', handle);
        body.addEventListener('change', handle);
        body.querySelectorAll(selector).forEach(sync);
        new MutationObserver(records => {
            for (const record of records) {
                for (const node of record.addedNodes) {
                    if (node.nodeType === 1) node.querySelectorAll(selector).forEach(sync);
                }
            }
        }).observe(body, {childList: true});
    };
})();
