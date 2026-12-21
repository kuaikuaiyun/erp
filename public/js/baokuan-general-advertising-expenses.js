(() => {
    'use strict';

    const records = document.getElementById('baokuan-ad-records');
    if (!records) return;

    const checkPage = records.querySelector('[data-baokuan-check-page]');
    const checkboxes = [...records.querySelectorAll('[data-baokuan-check-report]')];
    const selectedText = records.querySelector('[data-baokuan-selected-count]');
    const clearSelection = records.querySelector('[data-baokuan-clear-selection]');
    const storageKey = records.dataset.selectionPortal + ':advertising-expenses:selected:' + records.dataset.selectionUser;
    let selected = new Set();

    function restoreSelection() {
        try {
            const ids = JSON.parse(sessionStorage.getItem(storageKey) || '[]');
            selected = new Set(Array.isArray(ids) ? ids.filter(id => typeof id === 'string' && /^\d+$/.test(id)) : []);
        } catch {
            // Selection remains available for the current page if storage is unavailable.
        }
    }

    function updateSelection() {
        let onPage = 0;
        for (const input of checkboxes) {
            input.checked = selected.has(input.value);
            input.closest('tbody').classList.toggle('is-selected', input.checked);
            if (input.checked) onPage++;
        }
        checkPage.checked = checkboxes.length > 0 && onPage === checkboxes.length;
        checkPage.indeterminate = onPage > 0 && onPage < checkboxes.length;
        clearSelection.disabled = !selected.size;
        selectedText.textContent = selectedText.dataset.text.replace('__count__', String(selected.size));
    }

    function saveSelection() {
        try {
            sessionStorage.setItem(storageKey, JSON.stringify([...selected]));
        } catch {
            // The current document still has the selected IDs.
        }
        updateSelection();
    }

    records.addEventListener('change', (event) => {
        const input = event.target;
        if (input.matches('[data-baokuan-page-size]')) {
            input.form.requestSubmit();
        } else if (input === checkPage) {
            for (const checkbox of checkboxes) {
                if (input.checked) selected.add(checkbox.value);
                else selected.delete(checkbox.value);
            }
            saveSelection();
        } else if (input.matches('[data-baokuan-check-report]')) {
            if (input.checked) selected.add(input.value);
            else selected.delete(input.value);
            saveSelection();
        }
    });

    function resetSelection() {
        selected.clear();
        saveSelection();
    }

    clearSelection.addEventListener('click', resetSelection);
    document.querySelector('[data-baokuan-reset]')?.addEventListener('click', (event) => {
        if (event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) resetSelection();
    });
    records.addEventListener('submit', (event) => {
        if (!event.defaultPrevented && event.target.matches('[data-baokuan-delete]')) {
            const id = event.target.closest('tbody').querySelector('[data-baokuan-check-report]').value;
            if (selected.delete(id)) saveSelection();
        }
    });
    window.addEventListener('pageshow', () => {
        restoreSelection();
        updateSelection();
    });
    restoreSelection();
    updateSelection();
})();

(() => {
    'use strict';

    const picker = document.querySelector('[data-baokuan-submitters]');
    if (!picker) return;

    const summary = picker.querySelector('summary');
    const search = picker.querySelector('[data-baokuan-submitter-search]');
    const options = [...picker.querySelectorAll('[data-baokuan-submitter-option]')];
    const empty = picker.querySelector('[data-baokuan-submitter-empty]');
    const clear = picker.querySelector('[data-baokuan-submitter-clear]');

    function filterOptions() {
        const keyword = search.value.trim().toLocaleLowerCase();
        let visible = 0;
        for (const option of options) {
            option.hidden = !option.textContent.trim().toLocaleLowerCase().includes(keyword);
            if (!option.hidden) visible++;
        }
        empty.hidden = visible !== 0;
    }

    function updateSummary() {
        const selected = options.filter(option => option.querySelector('input').checked);
        const names = selected.map(option => option.querySelector('span').textContent.trim());
        const caption = names.length
            ? picker.dataset.selectedText.replace('__count__', String(names.length)).replace('__names__', () => names.join('、'))
            : picker.dataset.all;
        summary.textContent = caption;
        summary.title = caption;
        clear.disabled = !names.length;
    }

    search.addEventListener('input', filterOptions);
    picker.addEventListener('change', updateSummary);
    clear.addEventListener('click', () => {
        for (const option of options) option.querySelector('input').checked = false;
        search.value = '';
        filterOptions();
        updateSummary();
        search.focus();
    });
    picker.addEventListener('toggle', () => {
        if (picker.open) search.focus();
    });
    picker.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !picker.open) return;
        event.stopPropagation();
        picker.open = false;
        summary.focus();
    });
    document.addEventListener('click', (event) => {
        if (!picker.contains(event.target)) picker.open = false;
    });
    window.addEventListener('pageshow', () => {
        filterOptions();
        updateSummary();
    });
    updateSummary();
})();

(() => {
    'use strict';

    const editor = document.querySelector('.baokuan-ad-editor');
    const $ = window.jQuery;
    if (!editor || !$?.fn.modal) return;

    const modal = editor.closest('.baokuan-ad-modal');
    const $modal = $(modal);
    const openLink = document.querySelector('[data-baokuan-open-editor]');
    const focusTarget = openLink || document.querySelector('#baokuan-ad-records .flt-toolbar-actions a');
    const $childModals = $('#fashion-image-modal, #misc-fee-help-modal');

    openLink?.addEventListener('click', (event) => {
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        $modal.modal('show');
    });

    $modal.on('hidden.bs.modal', () => focusTarget?.focus());

    $childModals.on('show.bs.modal', function () {
        if (!$modal.hasClass('in')) return;

        const $child = $(this);
        const parentPadding = document.body.style.paddingRight;
        const previousFocus = document.activeElement;
        $child.addClass('baokuan-ad-child-modal');
        // Bootstrap appends the second backdrop after emitting show.bs.modal.
        queueMicrotask(() => $child.data('bs.modal')?.$backdrop?.addClass('baokuan-ad-child-backdrop'));
        $child.one('hidden.bs.modal', () => {
            $child.removeClass('baokuan-ad-child-modal');
            if (!$modal.hasClass('in')) return;

            document.body.classList.add('modal-open');
            document.body.style.paddingRight = parentPadding;
            $modal.data('bs.modal').enforceFocus();
            if (modal.contains(previousFocus)) previousFocus.focus();
        });
    });

    if (modal.dataset.autoOpen === '1') $modal.modal('show');

    const toolbar = editor.querySelector('.baokuan-ad-toolbar');
    const rows = editor.querySelector('#advertising-rows');
    const table = rows.closest('table');
    const labels = JSON.parse(modal.dataset.accountLabels);
    const identityFields = [
        ['agency', '.js-agency'],
        ['media', '.js-media'],
        ['account_number', '.field-number'],
        ['account_name', '.field-account'],
        ['store', '.js-applovin-store select'],
        ['timezone', '.js-ad-timezone select'],
    ];
    const expenseFields = [
        ['consumption', '.js-book-spend'],
        ['coefficient', '.js-settlement-coefficient'],
        ['actual', '.js-actual-spend'],
        ['misc_fee', '.field-misc-rmb'],
        ['screenshot', '.fashion-image-open'],
        ['remark', 'textarea'],
        ['remove', '[data-remove-row]'],
    ];
    const managed = new Set();
    let labelId = 0;

    function layoutAccount(row) {
        if (!row.hasAttribute('data-store-ready') || row.classList.contains('baokuan-ad-account-row')) return;

        const cell = row.insertCell();
        cell.colSpan = table.tHead.rows[0].cells.length;
        cell.className = 'baokuan-ad-account-cell';
        const card = document.createElement('div');
        card.className = 'baokuan-ad-entry';
        cell.append(card);

        for (const [group, fields] of [['identity', identityFields], ['expenses', expenseFields]]) {
            const line = document.createElement('div');
            line.className = 'baokuan-ad-entry-' + group;
            card.append(line);

            for (const [key, selector] of fields) {
                const control = row.querySelector(selector);
                if (!control) continue;

                const source = control.closest('td');
                const field = document.createElement('div');
                const heading = document.createElement('div');
                const label = document.createElement('span');
                const contents = document.createElement('div');
                field.className = 'baokuan-ad-entry-field';
                field.dataset.field = key;
                heading.className = 'baokuan-ad-entry-label';
                label.textContent = labels[key];
                label.id = 'baokuan-ad-field-' + (++labelId);
                heading.append(label);
                field.append(heading, contents);
                line.append(field);
                control.setAttribute('aria-labelledby', label.id);

                if (key === 'store') contents.className = 'js-applovin-store';
                if (key === 'timezone') contents.className = 'js-ad-timezone';
                if (key === 'screenshot') contents.className = 'fashion-image-cell';
                if (key === 'consumption') {
                    const hint = document.createElement('span');
                    hint.className = 'fashion-spend-tip';
                    hint.textContent = labels.gross_hint;
                    heading.append(hint);
                }
                if (key === 'misc_fee') {
                    const help = table.tHead.querySelector('[data-target="#misc-fee-help-modal"]')?.cloneNode(true);
                    if (help) {
                        help.textContent = '?';
                        help.className = 'baokuan-ad-misc-help';
                        help.removeAttribute('style');
                        help.title = labels.misc_help;
                        help.setAttribute('aria-label', labels.misc_help);
                        heading.append(help);
                    }
                }

                contents.append(...source.childNodes);
                source.remove();
            }
        }
        row.classList.add('baokuan-ad-account-row');
    }

    function enhance(select) {
        if (managed.has(select)) return;

        const fieldLabel = select.closest('.baokuan-ad-entry-field')?.querySelector('.baokuan-ad-entry-label > span');
        if (fieldLabel) select.setAttribute('aria-labelledby', fieldLabel.id);
        if (!$.fn.select2) return;

        const $select = $(select);
        $select.select2({
            width: '100%',
            dropdownParent: $modal,
            dropdownCssClass: 'baokuan-ad-select-options',
            minimumResultsForSearch: select.matches('.js-media') ? Infinity : 0,
            language: { noResults: () => toolbar.dataset.noOptions },
        });

        const control = select.nextElementSibling.querySelector('.select2-selection');
        if (fieldLabel) {
            control.setAttribute('aria-labelledby', [fieldLabel.id, control.getAttribute('aria-labelledby')].filter(Boolean).join(' '));
        } else if (select.labels?.[0]) {
            control.setAttribute('aria-label', select.labels[0].textContent.trim());
        }
        $select.on('select2:open.baokuanAds', () => {
            const search = modal.querySelector('.baokuan-ad-select-options .select2-search__field');
            if (search) {
                search.placeholder = toolbar.dataset.searchLabel;
                search.setAttribute('aria-label', toolbar.dataset.searchLabel);
            }
        });
        $select.on('select2:select.baokuanAds', () => {
            // The shared form listens for native changes to update dependent fields.
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
        select.addEventListener('invalid', () => {
            control.setAttribute('aria-invalid', 'true');
        });
        select.addEventListener('change', () => control.removeAttribute('aria-invalid'));
        managed.add(select);
    }

    function updateScreenshot(cell) {
        const open = cell.querySelector('.fashion-image-open');
        const summary = cell.querySelector('.fashion-image-summary');
        if (!open.classList.contains('baokuan-ad-shot-open')) {
            const upload = document.createElement('span');
            const icon = document.createElement('i');
            upload.className = 'baokuan-ad-shot-upload';
            icon.className = 'fa fa-picture-o';
            icon.setAttribute('aria-hidden', 'true');
            upload.append(icon, document.createTextNode(modal.dataset.shotUpload));
            open.replaceChildren(upload, summary);
            open.classList.add('baokuan-ad-shot-open');
            open.removeAttribute('aria-labelledby');

            let remove = cell.querySelector('.fashion-image-remove');
            if (!remove) {
                remove = document.createElement('button');
                remove.type = 'button';
                cell.append(remove);
            }
            remove.className = 'fashion-image-remove baokuan-ad-shot-remove';
            remove.textContent = '×';
            remove.title = modal.dataset.shotRemove;
            remove.setAttribute('aria-label', modal.dataset.shotRemove);
        }

        const image = summary.querySelector('img');
        const label = image ? modal.dataset.shotPreview : modal.dataset.shotUpload;
        open.setAttribute('aria-label', label);
        open.title = label;
        if (image) image.alt = '';
    }

    function refresh() {
        Array.from(rows.rows).forEach(layoutAccount);
        rows.querySelectorAll('.fashion-image-cell').forEach(updateScreenshot);
        for (const select of managed) {
            if (!editor.contains(select)) {
                $(select).off('.baokuanAds').select2('destroy');
                managed.delete(select);
            }
        }
        editor.querySelectorAll('#fashion-operator, .js-agency, .js-media, .js-applovin-store select, .js-ad-timezone select').forEach(enhance);
    }

    refresh();
    table.classList.add('baokuan-ad-accounts-ready');
    table.setAttribute('role', 'presentation');
    new MutationObserver(refresh).observe(rows, { childList: true, subtree: true });
    $modal.on('hide.bs.modal', () => {
        for (const select of managed) $(select).select2('close');
    });
})();

(() => {
    'use strict';

    const form = document.getElementById('fashion-report-form');
    if (!form || typeof window.fetch !== 'function' || typeof window.FormData !== 'function') return;

    let submitting = false;
    let errorBox = null;
    const submitButtons = [...form.querySelectorAll('button[type="submit"], input[type="submit"]')];
    const submitButtonState = submitButtons.map(button => ({
        button,
        disabled: button.disabled,
        html: button.innerHTML,
    }));

    function getErrorBox() {
        if (errorBox) return errorBox;

        errorBox = document.createElement('div');
        errorBox.className = 'alert alert-danger baokuan-ad-submit-error';
        errorBox.hidden = true;
        errorBox.setAttribute('role', 'alert');
        const body = form.querySelector('.baokuan-ad-modal-body') || form;
        body.prepend(errorBox);

        return errorBox;
    }

    function showError(message) {
        const box = getErrorBox();
        box.textContent = message;
        box.hidden = false;
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function clearError() {
        const box = getErrorBox();
        box.hidden = true;
        box.textContent = '';
    }

    function loadImage(file) {
        return new Promise((resolve, reject) => {
            const url = URL.createObjectURL(file);
            const image = new Image();
            image.onload = () => {
                URL.revokeObjectURL(url);
                resolve(image);
            };
            image.onerror = () => {
                URL.revokeObjectURL(url);
                reject(new Error('image_decode_failed'));
            };
            image.src = url;
        });
    }

    function canvasBlob(canvas, type, quality) {
        return new Promise(resolve => canvas.toBlob(resolve, type, quality));
    }

    async function compressScreenshot(file) {
        if (!file || !file.type.startsWith('image/') || file.size <= 350 * 1024) return file;

        try {
            const image = await loadImage(file);
            const maxSide = 1800;
            const ratio = Math.min(1, maxSide / Math.max(image.naturalWidth, image.naturalHeight));
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(image.naturalWidth * ratio));
            canvas.height = Math.max(1, Math.round(image.naturalHeight * ratio));
            const context = canvas.getContext('2d', { alpha: false });
            context.fillStyle = '#fff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.drawImage(image, 0, 0, canvas.width, canvas.height);

            let blob = await canvasBlob(canvas, 'image/webp', 0.82);
            let extension = 'webp';
            if (!blob) {
                blob = await canvasBlob(canvas, 'image/jpeg', 0.82);
                extension = 'jpg';
            }
            if (!blob || blob.size >= file.size) return file;

            const base = file.name.replace(/\.[^.]+$/, '') || 'advertising-screenshot';
            return new File([blob], base + '.' + extension, { type: blob.type, lastModified: file.lastModified });
        } catch {
            return file;
        }
    }

    async function buildPayload() {
        form.setAttribute('data-compress-shots', '');
        let payload;
        try {
            payload = new FormData(form);
        } finally {
            form.removeAttribute('data-compress-shots');
        }
        const fileInputs = [...form.querySelectorAll('input[type="file"][name$="[screenshot]"]')];

        await Promise.all(fileInputs.map(async input => {
            const file = input.files?.[0];
            if (!file) return;
            const compressed = await compressScreenshot(file);
            payload.set(input.name, compressed, compressed.name);
        }));

        window.packAdvertisingScreenshots(form, payload);
        return payload;
    }

    function responseMessage(body, fallback) {
        if (body?.errors && typeof body.errors === 'object') {
            const messages = Object.values(body.errors).flat().filter(Boolean);
            if (messages.length) return messages.join('；');
        }

        return body?.message || fallback;
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submitting || !form.reportValidity()) return;

        submitting = true;
        clearError();
        submitButtons.forEach(button => {
            button.disabled = true;
            if (button.tagName === 'BUTTON') button.innerHTML = '<i class="fa fa-spinner fa-spin"></i> 正在提交…';
        });

        try {
            const payload = await buildPayload();
            const response = await fetch(form.action, {
                method: 'POST',
                body: payload,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const body = await response.json().catch(() => null);
            if (!response.ok) {
                throw new Error(responseMessage(body, '提交失败，请检查填写内容后重试。'));
            }

            window.location.assign(body?.redirect || window.location.href.split('?')[0]);
        } catch (error) {
            showError(error instanceof TypeError
                ? '提交连接中断，数据尚未确认保存。页面已为你保留填写内容，请稍后重试。'
                : (error.message || '提交失败，请稍后重试。'));
            submitting = false;
            submitButtonState.forEach(({ button, disabled, html }) => {
                button.disabled = disabled;
                if (button.tagName === 'BUTTON') button.innerHTML = html;
            });
        }
    });
})();
