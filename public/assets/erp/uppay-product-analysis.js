(function () {
    const root = document.querySelector('[data-uppay-products]');
    if (!root) return;

    const imageDialog = root.querySelector('[data-product-image-dialog]');
    const largeImage = imageDialog.querySelector('[data-product-image-large]');
    let imageTrigger;
    root.addEventListener('click', event => {
        const button = event.target.closest('[data-product-image-preview]');
        if (!button) return;
        const thumbnail = button.querySelector('img');
        const source = thumbnail.getAttribute('src');
        if (!source) return;
        imageTrigger = button;
        largeImage.alt = thumbnail.alt;
        largeImage.src = source;
        imageDialog.showModal();
    });
    imageDialog.addEventListener('click', event => {
        if (event.target === imageDialog || event.target.closest('[data-product-image-close]')) imageDialog.close();
    });
    imageDialog.addEventListener('close', () => {
        if (imageDialog.open) return;
        largeImage.removeAttribute('src');
        imageTrigger?.focus();
    });

    const noticeKey = 'uppay.product-analysis.import-result';
    root.notifyProduct = (message, type = 'success') => {
        window.ErpAdminNotifier.notify({type, message});
        // A native modal makes notifications outside it inert behind the backdrop.
        const modal = root.querySelector('dialog[open]');
        const stack = document.getElementById('erp-admin-notifications');
        if (modal && stack && !modal.contains(stack)) {
            modal.appendChild(stack);
            modal.addEventListener('close', () => document.body.appendChild(stack), {once: true});
        }
    };
    root.reloadWithNotice = ({message, type = 'success'}) => {
        sessionStorage.setItem(noticeKey, JSON.stringify({message, type}));
        window.location.reload();
    };
    const notice = sessionStorage.getItem(noticeKey);
    if (notice) {
        sessionStorage.removeItem(noticeKey);
        let saved;
        try { saved = JSON.parse(notice); } catch { /* Older messages were plain text. */ }
        root.notifyProduct(saved?.message ?? notice, saved?.type);
    }

    const dialog = root.querySelector('[data-product-import-dialog]');
    if (!dialog) return;

    const form = dialog.querySelector('[data-product-import-form]');
    const numbers = form.elements.numbers;
    const previewButton = form.querySelector('[data-product-preview]');
    const confirmButton = form.querySelector('[data-product-import-confirm]');
    const closeButton = form.querySelector('[data-product-import-close]');
    const lines = form.querySelector('[data-product-import-preview]');
    const duplicates = form.querySelector('[data-product-import-duplicates]');
    let busy = false;

    function selectedOrders() {
        return Object.fromEntries(Array.from(lines.querySelectorAll('select'))
            .filter(select => select.value)
            .map(select => [select.dataset.line, select.value]));
    }

    function updateConfirm() {
        confirmButton.disabled = busy || Object.keys(selectedOrders()).length === 0;
    }

    function clearPreview() {
        lines.replaceChildren();
        lines.hidden = true;
        duplicates.hidden = true;
        updateConfirm();
    }

    function showPreview(data) {
        data.lines.forEach((line, index) => {
            const row = document.createElement('li');
            const label = document.createElement('label');
            label.textContent = line.number;
            row.append(label);
            const available = line.matches.filter(order => !order.registered);
            if (!available.length) {
                const status = document.createElement('span');
                status.textContent = line.matches.length ? dialog.dataset.registered : dialog.dataset.notFound;
                row.append(status);
            } else {
                const select = document.createElement('select');
                select.id = 'uppay-product-order-' + index;
                select.dataset.line = index;
                label.htmlFor = select.id;
                select.add(new Option(dialog.dataset.choose, ''));
                line.matches.forEach(order => {
                    const details = [order.store, order.domain !== order.store ? order.domain : '', order.platform, order.paid_at]
                        .filter(Boolean);
                    details.push(order.registered ? dialog.dataset.registered : dialog.dataset.ready);
                    const option = new Option(details.join(' · '), order.id);
                    option.disabled = order.registered;
                    select.add(option);
                });
                if (line.matches.length === 1) select.value = available[0].id;
                row.append(select);
            }
            lines.append(row);
        });
        lines.hidden = false;
        duplicates.textContent = dialog.dataset.duplicates.replace(':count', data.duplicates);
        duplicates.hidden = data.duplicates === 0;
    }

    async function submit(url, data, onSuccess, button) {
        if (busy) return;
        busy = true;
        numbers.readOnly = true;
        previewButton.disabled = closeButton.disabled = true;
        lines.querySelectorAll('select').forEach(select => { select.disabled = true; });
        button.classList.add('is-loading');
        updateConfirm();
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
                body: JSON.stringify(data),
            });
            const payload = await response.json();
            if (!response.ok) {
                root.notifyProduct(Object.values(payload.errors || {})[0]?.[0] || dialog.dataset.failure, 'error');
                return;
            }
            onSuccess(payload);
        } catch {
            root.notifyProduct(dialog.dataset.failure, 'error');
        } finally {
            busy = false;
            numbers.readOnly = false;
            previewButton.disabled = closeButton.disabled = false;
            lines.querySelectorAll('select').forEach(select => { select.disabled = false; });
            button.classList.remove('is-loading');
            updateConfirm();
        }
    }

    root.querySelector('[data-product-import-open]').addEventListener('click', () => dialog.showModal());
    closeButton.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    numbers.addEventListener('input', clearPreview);
    lines.addEventListener('change', updateConfirm);
    form.addEventListener('submit', event => {
        event.preventDefault();
        clearPreview();
        submit(dialog.dataset.previewUrl, { numbers: numbers.value }, showPreview, previewButton);
    });
    confirmButton.addEventListener('click', () => {
        submit(dialog.dataset.importUrl, { numbers: numbers.value, orders: selectedOrders() }, root.reloadWithNotice, confirmButton);
    });
})();
