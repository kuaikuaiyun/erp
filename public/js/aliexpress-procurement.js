(() => {
    const syncSelection = (list, changed) => {
        const all = list.querySelector('[data-ae-procurement-check-all]');
        const count = list.querySelector('[data-ae-procurement-count]');
        const rows = Array.from(list.querySelectorAll('[data-ae-procurement-check]'));

        if (changed === all) {
            rows.forEach((row) => { row.checked = all.checked; });
        }

        const selected = rows.filter((row) => row.checked).length;
        rows.forEach((row) => { row.closest('tr').dataset.selected = row.checked ? '1' : '0'; });
        all.checked = rows.length > 0 && selected === rows.length;
        all.indeterminate = selected > 0 && selected < rows.length;
        if (count) {
            count.textContent = count.dataset.aeProcurementCount.replace('{count}', selected);
        }
    };

    const list = document.getElementById('ae-procurement-list');
    if (!list) return;

    list.addEventListener('change', (event) => {
        if (event.target.matches('[data-ae-procurement-check], [data-ae-procurement-check-all]')) {
            syncSelection(list, event.target);
        }
    });
    window.addEventListener('pageshow', () => syncSelection(list));
    syncSelection(list);

    let refreshingStatuses = false;
    const refreshStatuses = async () => {
        if (document.hidden || !list.isConnected || refreshingStatuses) return;
        const cells = [...list.querySelectorAll('[data-order-status-id]')];
        if (!cells.length) return;

        const url = new URL(list.dataset.statusUrl, window.location.origin);
        url.searchParams.set('include_fees', '1');
        cells.forEach((cell) => url.searchParams.append('ids[]', cell.dataset.orderStatusId));
        refreshingStatuses = true;
        try {
            const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: AbortSignal.timeout(10000)});
            if (!response.ok || response.redirected) return;
            const statuses = await response.json();
            for (const cell of cells) {
                const html = statuses[cell.dataset.orderStatusId];
                if (typeof html === 'string' && cell.innerHTML.trim() !== html.trim()) {
                    cell.innerHTML = html;
                }
                const fees = statuses.fees?.[cell.dataset.orderStatusId];
                const feeCell = cell.closest('tr').querySelector('[data-order-fees]');
                if (feeCell && typeof fees === 'string' && feeCell.innerHTML.trim() !== fees.trim()) {
                    feeCell.innerHTML = fees;
                }
            }
        } catch {
            // A later refresh can recover from a temporary connection failure.
        } finally {
            refreshingStatuses = false;
        }
    };
    window.setInterval(refreshStatuses, 20000);
    document.addEventListener('visibilitychange', refreshStatuses);

    const dialog = document.getElementById('ae-purchase-dialog');
    if (!dialog) return;
    const title = dialog.querySelector('#ae-purchase-title');
    const message = dialog.querySelector('[data-purchase-message]');
    const addressProblems = dialog.querySelector('[data-address-problems]');
    const problemList = addressProblems.querySelector('ul');
    const details = dialog.querySelector('[data-purchase-details]');
    const result = dialog.querySelector('[data-purchase-result]');
    const orderIds = result.querySelector('[data-result-order-ids]');
    const copyOrderIds = result.querySelector('[data-copy-order-ids]');
    const copyFeedback = result.querySelector('[data-copy-feedback]');
    const form = dialog.querySelector('[data-purchase-form]');
    const addressRows = [...dialog.querySelectorAll('[data-address-field]')];
    const localCountry = dialog.querySelector('[data-local-country]');
    const submit = form.querySelector('[type=submit]');
    const submitLabel = submit.textContent;
    const close = form.querySelector('[data-purchase-close]');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    let active;

    const showMessage = (text, error = false) => {
        message.textContent = text;
        message.classList.toggle('is-error', error);
    };

    const post = async (url, payload = {}, submitting = false) => {
        const controller = new AbortController();
        const timer = window.setTimeout(() => controller.abort(), submitting ? 40000 : 15000);
        try {
            let response;
            let data;
            try {
                response = await fetch(url, {
                    method: 'POST', credentials: 'same-origin', signal: controller.signal,
                    headers: {Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf},
                    body: JSON.stringify(payload),
                });
                data = await response.json().catch(() => null);
            } catch {
                // The caller handles both HTTP errors and browser-side connection failures.
            }
            if (controller.signal.aborted) {
                throw new Error(submitting ? dialog.dataset.submitTimeout : dialog.dataset.previewTimeout);
            }
            if (response && (response.redirected || [401, 419].includes(response.status))) {
                throw new Error(dialog.dataset.sessionExpired);
            }
            if (!response?.ok || !data) {
                const fields = response?.status === 422 ? data?.errors : null;
                const reasons = Object.values(fields ?? {}).flat().filter((reason) => typeof reason === 'string' && reason.trim());
                const reason = reasons.length ? [...new Set(reasons)].join(' ') : (response?.status === 422 ? data?.message : null);
                const error = new Error(reason || (submitting ? dialog.dataset.submitUnknown : dialog.dataset.error));
                error.fields = fields;
                throw error;
            }
            return data;
        } finally {
            window.clearTimeout(timer);
        }
    };

    const showAddressProblems = () => {
        form.elements.province.required = form.elements.country.value.trim().toUpperCase() === 'US';
        problemList.replaceChildren();
        for (const row of addressRows) {
            const key = row.dataset.addressField;
            const input = row.querySelector('input');
            const problem = input.required && !input.value.trim()
                ? row.dataset.missingMessage : (!input.validity.valid ? row.dataset.invalidMessage : active.problems[key]);
            const note = row.querySelector('[data-address-field-note]');
            row.dataset.problem = problem ? '1' : '0';
            input.setAttribute('aria-invalid', problem ? 'true' : 'false');
            note.textContent = problem ?? '';
            note.hidden = !problem;
            if (problem) {
                const entry = document.createElement('li');
                entry.textContent = problem;
                problemList.append(entry);
            }
        }
        addressProblems.hidden = problemList.childElementCount === 0;
    };

    const addressInput = () => {
        const address = Object.fromEntries(addressRows.map((row) => {
            const input = row.querySelector('input');
            return [input.name, input.value.trim()];
        }));
        if (address.address === active.street.display) {
            address.address = active.street.primary;
            address.address2 = active.street.supplement;
        }
        return address;
    };

    list.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-preview-url]');
        if (!button || dialog.open) return;
        const current = {url: button.dataset.purchaseUrl, problems: {}};
        active = current;
        form.reset();
        title.textContent = dialog.dataset.confirmTitle;
        result.hidden = true;
        orderIds.textContent = '';
        copyFeedback.textContent = '';
        for (const row of addressRows) row.querySelector('input').disabled = false;
        details.hidden = true;
        addressProblems.hidden = true;
        close.disabled = false;
        submit.hidden = false;
        submit.disabled = true;
        showMessage(dialog.dataset.previewMessage);
        dialog.showModal();

        try {
            const data = await post(button.dataset.previewUrl);
            if (active !== current || !dialog.open) return;
            dialog.querySelectorAll('[data-purchase-field]').forEach((field) => {
                field.textContent = data[field.dataset.purchaseField] || field.dataset.empty || dialog.dataset.blank;
            });
            for (const row of addressRows) {
                const input = row.querySelector('input');
                input.value = data.address[input.name] ?? '';
            }
            const primary = data.address.address ?? '';
            const supplement = data.address.address2 ?? '';
            current.street = {primary, supplement, display: [primary, supplement].filter(Boolean).join(', ')};
            form.elements.address.value = current.street.display;
            form.elements.mobile_no.value = [data.address.phone_country, data.address.mobile_no].filter(Boolean).join(' ');
            localCountry.hidden = !data.country_name;
            current.problems = data.address_problems ?? {};
            current.confirmation = data.confirmation;
            showMessage(data.notice ?? '', Boolean(data.notice));
            details.hidden = false;
            showAddressProblems();
            submit.disabled = !current.confirmation;
        } catch (error) {
            if (active === current && dialog.open) showMessage(error.message || dialog.dataset.error, true);
        }
    });

    form.addEventListener('input', (event) => {
        const row = event.target.closest('[data-address-field]');
        if (!active?.street || !row) return;
        const key = row.dataset.addressField;
        delete active.problems[key];
        if (key === 'country_code') {
            for (const field of ['province', 'zip', 'mobile_no']) delete active.problems[field];
        }
        if (key === 'address' && !active.street.primary && event.target.value.trim() === active.street.display) {
            active.problems[key] = row.dataset.missingMessage;
        }
        showAddressProblems();
    });

    close.addEventListener('click', () => dialog.close());
    copyOrderIds.addEventListener('click', async () => {
        const current = active;
        const value = orderIds.textContent;
        copyFeedback.textContent = '';
        if (navigator.clipboard && window.isSecureContext) {
            try {
                await navigator.clipboard.writeText(value);
                if (active === current) copyFeedback.textContent = dialog.dataset.copied;
                return;
            } catch {
                // Try the fallback when clipboard access is denied.
            }
        }
        if (active !== current) return;

        const textarea = document.createElement('textarea');
        textarea.value = value;
        textarea.readOnly = true;
        textarea.style.cssText = 'position: fixed; inset: 0 auto auto 0; opacity: 0; pointer-events: none;';
        dialog.append(textarea);
        try {
            textarea.select();
            copyFeedback.textContent = document.execCommand('copy') ? dialog.dataset.copied : dialog.dataset.copyFailed;
        } catch {
            copyFeedback.textContent = dialog.dataset.copyFailed;
        } finally {
            textarea.remove();
            copyOrderIds.focus();
        }
    });
    dialog.addEventListener('cancel', (event) => { if (active?.busy) event.preventDefault(); });
    dialog.addEventListener('close', () => {
        if (active?.submitted) window.location.reload();
        active = null;
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!active?.confirmation || active.busy) return;
        const current = active;
        const invalid = addressRows.find((row) => row.dataset.problem === '1' || !row.querySelector('input').validity.valid);
        if (invalid) {
            showMessage(dialog.dataset.addressError, true);
            invalid.querySelector('input').focus();
            return;
        }

        const payload = {address: addressInput(), confirmation: current.confirmation};
        current.busy = true;
        current.submitted = true;
        submit.disabled = close.disabled = true;
        form.setAttribute('aria-busy', 'true');
        submit.classList.add('is-loading');
        submit.textContent = dialog.dataset.submitting;
        for (const row of addressRows) row.querySelector('input').disabled = true;
        showMessage(dialog.dataset.submitting);

        try {
            const data = await post(current.url, payload, true);
            if (!Array.isArray(data.orders) || data.orders.length === 0) {
                throw new Error(dialog.dataset.submitUnknown);
            }
            title.textContent = dialog.dataset.successTitle;
            orderIds.textContent = data.orders.join('、');
            details.hidden = true;
            addressProblems.hidden = true;
            result.hidden = false;
            submit.hidden = true;
            showMessage('');
        } catch (error) {
            showMessage(error.message || dialog.dataset.submitUnknown, true);
            const problems = Object.entries(error.fields ?? {}).filter(([field]) => field.startsWith('address.'));
            if (problems.length) {
                current.problems = Object.fromEntries(problems.map(([field, messages]) => [field.slice(8), messages[0]]));
                current.submitted = false;
                for (const row of addressRows) row.querySelector('input').disabled = false;
                showAddressProblems();
            }
        } finally {
            if (current.submitted) current.confirmation = null;
            current.busy = false;
            form.removeAttribute('aria-busy');
            submit.classList.remove('is-loading');
            submit.textContent = submitLabel;
            close.disabled = false;
            submit.disabled = !current.confirmation;
            if (!result.hidden) close.focus();
        }
    });
})();
