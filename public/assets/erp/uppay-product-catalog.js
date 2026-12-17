(function () {
    const dialog = document.querySelector('[data-catalog-dialog]');
    if (!dialog) return;

    const root = dialog.closest('[data-uppay-products]');
    const form = dialog.querySelector('form');
    const fields = form.querySelector('[data-catalog-fields]');
    const submit = form.querySelector('[type="submit"]');
    const batch = root.querySelector('[data-product-batch]');
    const clear = batch.querySelector('[data-clear-products]');
    const selected = new Set();
    let trigger;
    let action;
    let endpoint;
    let preview;
    let previewPage;
    let busy = false;
    let selectionScope;
    const parents = new Map(Array.from(root.querySelectorAll('#uppay-tag-options option'),
        option => [option.value.toLocaleLowerCase(), option.dataset.category]));

    function refreshSelection() {
        const boxes = Array.from(root.querySelectorAll('[data-pick-product]'));
        boxes.forEach(box => {
            box.checked = selected.has(box.value);
            box.closest('tr').dataset.selected = box.checked ? '1' : '0';
        });
        const check = root.querySelector('[data-pick-page]');
        if (check) {
            check.disabled = !boxes.length;
            check.checked = boxes.length > 0 && boxes.every(box => box.checked);
            check.indeterminate = !check.checked && boxes.some(box => box.checked);
        }
        batch.hidden = !check;
        clear.hidden = !selected.size;
        clear.textContent = clear.dataset.label.replace(':count', selected.size);
        batch.querySelector('[data-catalog-open="assign"]').disabled = !selected.size;
        batch.querySelector('[data-catalog-open="merge"]').disabled = selected.size < 2;
    }

    root.addEventListener('products-loading', () => { batch.hidden = true; });
    root.addEventListener('products-loaded', event => {
        if (!root.querySelector('[data-pick-page]') || selectionScope !== event.detail.scope) selected.clear();
        selectionScope = event.detail.scope;
        refreshSelection();
    });
    clear.addEventListener('click', () => {
        selected.clear();
        refreshSelection();
    });
    root.addEventListener('change', event => {
        const target = event.target;
        if (!target.matches('[data-pick-page], [data-pick-product]')) return;
        const boxes = target.matches('[data-pick-page]') ? root.querySelectorAll('[data-pick-product]') : [target];
        boxes.forEach(box => {
            if (target.checked) selected.add(box.value);
            else selected.delete(box.value);
        });
        refreshSelection();
    });

    async function post(data) {
        const headers = {'X-CSRF-TOKEN': root.dataset.token, Accept: 'application/json'};
        const multipart = data instanceof FormData;
        if (!multipart) headers['Content-Type'] = 'application/json';
        const response = await fetch(endpoint, {method: 'POST', headers, body: multipart ? data : JSON.stringify(data)});
        const result = await response.json();
        if (!response.ok) throw new Error(Object.values(result.errors || {})[0]?.[0] || dialog.dataset.error);
        return result;
    }

    function setBusy(value) {
        busy = value;
        dialog.setAttribute('aria-busy', String(value));
        form.querySelectorAll('[data-catalog-close]').forEach(button => { button.disabled = value; });
        fields.inert = value;
        submit.disabled = value;
    }

    function renderPreview(page) {
        previewPage = page;
        const size = 50;
        const pages = Math.ceil(preview.rows.length / size);
        const rows = preview.rows.slice((page - 1) * size, page * size).map(row => {
            const tr = document.createElement('tr');
            const previous = [row.previous_category, row.previous].filter(Boolean).join(' / ');
            for (const value of [row.line, row.code, previous || '—', row.category || '—', row.name, preview.labels[row.status]]) {
                const cell = tr.insertCell();
                cell.textContent = value;
            }
            tr.dataset.status = row.status;
            return tr;
        });
        fields.querySelector('[data-preview-rows]').replaceChildren(...rows);
        fields.querySelector('[data-preview-page]').textContent = page + ' / ' + pages;
        fields.querySelector('[data-preview-step="-1"]').disabled = page <= 1;
        fields.querySelector('[data-preview-step="1"]').disabled = page >= pages;
        fields.querySelector('.flt-table-scroll').scrollTop = 0;
    }

    function syncParent() {
        const category = form.elements.category_name;
        if (!category) return;
        const name = form.elements.tag_name.value.trim().toLocaleLowerCase();
        const known = parents.has(name);
        if (known || category.disabled) category.value = parents.get(name) || '';
        category.disabled = known || form.elements.tag_name.disabled;
        category.required = !category.disabled && name !== '';
    }

    function addParent() {
        form.elements.tag_name.closest('label').before(root.querySelector('[data-category-field]').content.cloneNode(true));
        syncParent();
    }

    async function open(button) {
        trigger = button;
        action = button.dataset.catalogOpen;
        const template = root.querySelector('[data-catalog-template="' + action + '"]');
        endpoint = template.dataset.url;
        preview = null;
        fields.replaceChildren(template.content.cloneNode(true));
        dialog.querySelector('h3').textContent = button.textContent.trim();
        submit.hidden = false;
        submit.textContent = action === 'import' ? dialog.dataset.previewLabel : dialog.dataset.confirmLabel;
        dialog.dataset.action = action;
        if (action === 'assign') addParent();
        if (action === 'export') {
            fields.querySelector('[value="selected"]').disabled = !selected.size;
            submit.textContent = button.textContent.trim();
        }
        dialog.showModal();
        if (action !== 'merge') return;
        if (selected.size > 200) {
            root.notifyProduct(dialog.dataset.mergeLimit, 'warning');
            submit.hidden = true;
            return;
        }
        setBusy(true);
        fields.textContent = dialog.dataset.loadingLabel;
        try {
            const result = await post({ids: Array.from(selected)});
            fields.innerHTML = result.html;
            addParent();
        } catch {
            fields.replaceChildren();
            root.notifyProduct(dialog.dataset.error, 'error');
            submit.hidden = true;
        } finally {
            setBusy(false);
        }
    }

    root.addEventListener('click', event => {
        const button = event.target.closest('[data-catalog-open]');
        if (button && !dialog.open) open(button);
        if (event.target.closest('[data-catalog-close]')) dialog.close();
        const step = event.target.closest('[data-preview-step]');
        if (step) renderPreview(previewPage + Number(step.dataset.previewStep));
    });
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    dialog.addEventListener('close', () => {
        fields.replaceChildren();
        preview = null;
        trigger?.focus();
    });
    fields.addEventListener('input', event => {
        if (event.target.name === 'tag_name') syncParent();
    });
    fields.addEventListener('change', event => {
        const input = event.target;
        if (input.name === 'tag_id') {
            form.elements.tag_name.value = input.value ? input.selectedOptions[0].textContent : '';
            form.elements.category_id.value = input.selectedOptions[0].dataset.parent || '';
        }
        if (input.name === 'category_id' && action === 'category') {
            form.elements.tag_name.value = input.value ? input.selectedOptions[0].textContent : '';
            form.elements.is_service.checked = input.selectedOptions[0].dataset.service === '1';
        }
        if (input.matches('[data-clear-tag]')) {
            form.elements.tag_name.disabled = input.checked;
            syncParent();
        }
        if (input.name === 'main') {
            form.elements.title.value = input.dataset.title;
        }
        if (action === 'import') {
            preview = null;
            fields.querySelector('[data-tag-preview]').replaceChildren();
            submit.textContent = dialog.dataset.previewLabel;
            submit.disabled = false;
        }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || submit.hidden) return;
        const data = new FormData(form);
        const ids = Array.from(selected);
        setBusy(true);
        try {
            if (action === 'export') {
                const scope = data.get('scope');
                await root.downloadProducts(scope, scope === 'selected' ? ids : []);
                dialog.close();
                return;
            }
            let result;
            if (action === 'import') {
                if (!preview) {
                    preview = await post(data);
                    fields.querySelector('[data-tag-preview]').innerHTML = preview.html;
                    renderPreview(1);
                    submit.textContent = dialog.dataset.confirmLabel;
                    return;
                }
                data.set('version', preview.version);
                result = await post(data);
            } else {
                const body = Object.fromEntries(data);
                if (action === 'undo') {
                    body.product = trigger.dataset.id;
                    body.event = trigger.dataset.event;
                    body.revision = trigger.dataset.revision;
                }
                if (action === 'merge' || action === 'assign') {
                    body.ids = ids;
                    if (!body.clear) body.category_name = form.elements.category_name.value;
                }
                if (action === 'assign' && !body.tag_name) body.tag_name = '';
                result = await post(body);
            }
            root.reloadWithNotice(result);
        } catch (failure) {
            root.notifyProduct(failure instanceof TypeError || failure instanceof SyntaxError ? dialog.dataset.error : failure.message, 'error');
        } finally {
            setBusy(false);
            if (preview && !preview.ready) submit.disabled = true;
        }
    });
})();
