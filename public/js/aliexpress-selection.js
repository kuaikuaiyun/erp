(function () {
    'use strict';

    const root = document.querySelector('[data-aliexpress]');
    if (!root) return;

    async function copy(value) {
        if (navigator.clipboard && window.isSecureContext) {
            try {
                await navigator.clipboard.writeText(value);
                return;
            } catch (_) {
                // The fallback also works on local HTTP sites and denied clipboard permissions.
            }
        }

        const textarea = document.createElement('textarea');
        textarea.value = value;
        textarea.readOnly = true;
        textarea.style.cssText = 'position:fixed;left:-10000px;top:0';
        document.body.append(textarea);
        const focused = document.activeElement;
        try {
            textarea.select();
            if (!document.execCommand('copy')) throw new Error();
        } finally {
            textarea.remove();
            focused?.focus();
        }
    }

    const dialog = root.querySelector('[data-ae-dialog]');
    const title = dialog.querySelector('[data-ae-dialog-title]');
    const content = dialog.querySelector('[data-ae-dialog-content]');
    const status = dialog.querySelector('[data-ae-dialog-status]');
    const spinner = status.querySelector('[data-ae-dialog-spinner]');
    const message = status.querySelector('[data-ae-dialog-message]');
    const retry = status.querySelector('[data-ae-retry]');
    const closeButton = dialog.querySelector('header [data-ae-close]');
    const ajaxHeader = { 'X-Requested-With': 'XMLHttpRequest' };
    let opener;
    let pendingForm;
    let saving = false;
    let previousDetails;
    const configuration = root.classList.contains('ae-configuration');
    const notice = root.querySelector('[data-save-notice]');
    if (notice) {
        notice.querySelector('button').onclick = () => notice.remove();
        setTimeout(() => notice.remove(), 4000);
    }
    const previewToggle = root.querySelector('[data-preview-toggle]');
    previewToggle?.addEventListener('click', () => {
        const preview = document.getElementById(previewToggle.getAttribute('aria-controls'));
        preview.hidden = !preview.hidden;
        previewToggle.setAttribute('aria-expanded', String(!preview.hidden));
        previewToggle.textContent = preview.hidden ? '预览备注' : '收起备注';
    });

    function initializeCredentials(panel) {
        for (const group of panel.querySelectorAll('.ac-secret')) {
            const input = group.querySelector('input');
            const toggle = group.querySelector('[data-secret-toggle]');
            const copyButton = group.querySelector('[data-secret-copy]');
            const reveal = visible => {
                input.type = visible ? 'text' : 'password';
                toggle.textContent = visible ? '隐藏' : '显示';
                toggle.setAttribute('aria-pressed', String(visible));
            };
            toggle.onclick = () => reveal(input.type === 'password');
            group.addEventListener('focusout', event => {
                if (!group.contains(event.relatedTarget)) reveal(false);
            });
            copyButton.onclick = async () => {
                try {
                    if (input.value) await copy(input.value);
                    copyButton.textContent = input.value ? '已复制' : '暂无内容';
                } catch {
                    copyButton.textContent = '复制失败';
                }
                setTimeout(() => copyButton.textContent = '复制', 1800);
            };
        }
        const initial = new URLSearchParams(new FormData(panel)).toString();
        panel.hasChanges = () => new URLSearchParams(new FormData(panel)).toString() !== initial;
    }

    function showStatus(text = '', loading = false, retryUrl = '', panelType = 'editor') {
        message.textContent = text;
        spinner.hidden = !loading;
        if (retry) {
            retry.hidden = !retryUrl;
            retry.dataset.aeFormUrl = retryUrl;
            retry.dataset.aePanelType = panelType;
        }
        status.hidden = !text;
        content.setAttribute('aria-busy', String(loading));
    }

    function openDialog(label, trigger) {
        if (!dialog.open) {
            opener = trigger;
            title.textContent = label;
            dialog.showModal();
        }
    }

    function closeDialog(saved = false) {
        if (saving) return;
        if (!saved && content.firstElementChild?.hasChanges?.() && !window.confirm('修改尚未保存，确定放弃吗？')) return;
        pendingForm?.abort();
        pendingForm = null;
        showStatus();
        dialog.close();
        content.replaceChildren();
        previousDetails = null;
        if (opener?.isConnected) opener.focus();
        opener = null;
    }

    async function loadPanel(url, label, trigger, panelType = 'editor') {
        if (saving) return;
        pendingForm?.abort();
        const controller = new AbortController();
        const previousPanel = content.firstElementChild;
        pendingForm = controller;
        openDialog(label, trigger);
        if (previousPanel) previousPanel.inert = true;
        showStatus(dialog.dataset.loadingText, true);
        dialog.scrollTop = 0;

        try {
            const endpoint = new URL(url, location.href);
            if (endpoint.origin !== location.origin) throw new Error();
            const response = await fetch(endpoint, { headers: ajaxHeader, signal: controller.signal });
            if (!response.ok) throw new Error();
            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const panel = html.querySelector(panelType === 'orders' ? '[data-ae-related-orders]' : 'form[data-ae-editor]');
            if (controller.signal.aborted) return;
            if (!panel) throw new Error();

            title.textContent = panel.dataset.aeTitle;
            content.replaceChildren(panel);
            showStatus();
            if (panelType === 'orders') {
                panel.querySelector('[data-ae-orders-back]').hidden = !previousDetails;
                closeButton.focus({ preventScroll: true });
            } else {
                if (panel.querySelector('[data-ae-rows]')) initializeEditor(panel);
                if (panel.querySelector('[data-memo-stats]')) initializeMemo(panel);
                if (configuration) initializeCredentials(panel);
                (panel.elements.name || panel.querySelector('[autofocus]'))?.focus();
            }
        } catch (_) {
            if (!controller.signal.aborted) {
                showStatus(dialog.dataset.loadFailed, false, url, panelType);
                retry?.focus();
            }
        } finally {
            if (pendingForm === controller) {
                pendingForm = null;
                if (previousPanel) previousPanel.inert = false;
            }
        }
    }

    function showFormErrors(form, messages) {
        const box = form.querySelector('[data-ae-form-errors]');
        const list = document.createElement('ul');
        for (const text of messages) {
            const item = document.createElement('li');
            item.textContent = text;
            list.append(item);
        }
        box.replaceChildren(list);
        box.hidden = false;
        dialog.scrollTop = 0;
        box.focus({ preventScroll: true });
    }

    dialog.addEventListener('cancel', function (event) {
        event.preventDefault();
        closeDialog();
    });

    root.addEventListener('click', async function (event) {
        const deleteButton = event.target.closest('[data-ae-delete]');
        if (deleteButton) {
            if (window.confirm(deleteButton.dataset.aeDelete)) {
                deleteButton.disabled = true;
                deleteButton.form.requestSubmit();
            }
            return;
        }

        const close = event.target.closest('[data-ae-close]');
        if (close) {
            closeDialog();
            return;
        }

        const details = event.target.closest('[data-ae-details]');
        if (details) {
            const cell = details.closest('[data-ae-sku-cell]');
            const template = cell.querySelector('template[data-ae-details-template]');
            openDialog(cell.dataset.aeTitle, details);
            content.replaceChildren(template.content.cloneNode(true));
            showStatus();
            dialog.scrollTop = 0;
            return;
        }

        if (event.target.closest('[data-ae-orders-back]') && previousDetails) {
            const { panel, label, trigger, scrollTop } = previousDetails;
            previousDetails = null;
            content.replaceChildren(panel);
            title.textContent = label;
            dialog.scrollTop = scrollTop;
            trigger.focus({ preventScroll: true });
            return;
        }

        const orders = event.target.closest('[data-ae-orders-url]');
        if (orders) {
            event.preventDefault();
            const panel = content.querySelector('[data-ae-sku-details]');
            if (panel) {
                previousDetails = { panel, label: title.textContent, trigger: orders, scrollTop: dialog.scrollTop };
            }
            await loadPanel(orders.dataset.aeOrdersUrl, orders.dataset.aeTitle || title.textContent, orders, 'orders');
            return;
        }

        const formLink = event.target.closest('[data-ae-form-url]');
        if (formLink?.dataset.aeFormUrl) {
            await loadPanel(formLink.dataset.aeFormUrl, formLink.dataset.aeTitle, formLink, formLink.dataset.aePanelType);
            return;
        }

        const button = event.target.closest('[data-ae-copy]');
        if (!button) return;
        const feedback = button.closest('[data-ae-dialog-content]')?.querySelector('[data-ae-feedback]')
            || root.querySelector('[data-ae-feedback]');
        feedback.textContent = '';
        try {
            await copy(button.dataset.aeCopy);
            feedback.textContent = root.dataset.copied;
        } catch (_) {
            feedback.textContent = root.dataset.copyFailed;
        }
    });

    dialog.addEventListener('submit', async function (event) {
        const form = event.target;
        if (!form.matches('[data-ae-editor]')) return;
        event.preventDefault();
        if (saving || pendingForm) return;
        if (form.elements.supplier_url && !validateSupplierLink(form)) return;

        const data = new FormData(form);
        if (configuration) {
            form.querySelectorAll('[aria-invalid="true"]').forEach(field => field.removeAttribute('aria-invalid'));
            form.querySelectorAll('.ac-field-error').forEach(node => node.remove());
        }
        const submit = form.querySelector('[type=submit]');
        form.querySelector('[data-ae-form-errors]').hidden = true;
        saving = true;
        form.inert = true;
        closeButton.disabled = true;
        submit.classList.add('is-loading');
        let saved = false;
        let errors = [dialog.dataset.saveFailed];

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: data,
                headers: { ...ajaxHeader, Accept: 'application/json' }
            });
            const result = await response.json();
            saved = response.ok && result.saved === true;
            if (response.status === 422 && result.errors) {
                if (configuration) {
                    for (const [name, reasons] of Object.entries(result.errors)) {
                        const field = form.elements.namedItem(name);
                        if (!field || !Array.isArray(reasons)) continue;
                        field.setAttribute('aria-invalid', 'true');
                        const error = document.createElement('small');
                        error.className = 'ac-field-error';
                        error.textContent = reasons.join(' ');
                        (field.closest('.ac-secret, .ac-memo-heading') || field).after(error);
                    }
                }
                const validationErrors = Object.values(result.errors).flat().filter(text => typeof text === 'string');
                if (validationErrors.length) errors = validationErrors;
            }
        } catch (_) {
            // Report the failure in the current editor so the input is available for retry.
        } finally {
            saving = false;
            form.inert = false;
            closeButton.disabled = false;
            submit.classList.remove('is-loading');
        }

        if (saved) {
            closeDialog(true);
            window.location.reload();
        } else {
            showFormErrors(form, errors);
            if (configuration) form.querySelector('[aria-invalid="true"]')?.focus();
        }
    });

    function initializeMemo(form) {
        const {order_memo_enabled: toggle, order_memo_en: en, order_memo_zh: zh} = form.elements;
        const stats = form.querySelector('[data-memo-stats]');
        const preview = form.querySelector('[data-memo-live]');
        preview?.addEventListener('toggle', () => {
            if (preview.open) preview.scrollIntoView({block: 'nearest'});
        });
        const refresh = () => {
            const enabled = toggle.value === '1';
            en.required = zh.required = enabled;
            en.closest('label').hidden = zh.closest('label').hidden = !enabled;
            if (preview) preview.hidden = !enabled;
            const memo = enabled ? en.value.trim() + '\n\n' + zh.value.trim() : '';
            if (preview) preview.querySelector('.ac-preview').textContent = memo;
            if (!enabled) {
                stats.textContent = '下单时不发送备注，已填写的模板将保留。';
                return;
            }
            stats.textContent = stats.dataset.memoStats.replace(':chars', Array.from(memo).length)
                .replace(':bytes', new TextEncoder().encode(memo).length);
        };
        toggle.addEventListener('change', refresh);
        en.addEventListener('input', refresh);
        zh.addEventListener('input', refresh);
        refresh();
    }

    function validateSupplierLink(form) {
        const supplier = form.elements.supplier_url;
        const match = supplier.value.trim().match(/^https?:\/\/([^/?#]+)([^?#]*)/i);
        let error = '';
        if (!match || !/^(?:[a-z0-9-]+\.)*aliexpress\.(?:com|us|ru)$/i.test(match[1])) {
            error = form.dataset.linkDomainInvalid;
        } else if (!/^\/item\/[0-9]{1,32}\.html\/?$/.test(match[2])) {
            error = form.dataset.linkInvalid;
        }
        form.querySelector('[data-ae-link-error]').textContent = error;
        if (error) {
            form.querySelector('#ae-supplier-url').setAttribute('aria-invalid', 'true');
            form.querySelector('#ae-supplier-url').focus();
            return false;
        }
        form.querySelector('#ae-supplier-url').removeAttribute('aria-invalid');
        return true;
    }

    function renderVariantImage(cell, imageUrl, fallbackUrl, texts) {
        cell.classList.add('ae-variant-image');
        if (!imageUrl && !fallbackUrl) {
            cell.textContent = texts.no_image;
            return;
        }

        const image = document.createElement('img');
        image.loading = 'lazy';
        image.referrerPolicy = 'no-referrer';
        image.alt = imageUrl ? texts.variant_image : texts.product_image;
        image.addEventListener('error', function () {
            renderVariantImage(cell, null, imageUrl && imageUrl !== fallbackUrl ? fallbackUrl : null, texts);
        }, { once: true });
        cell.replaceChildren(image);
        if (!imageUrl) {
            const caption = document.createElement('small');
            caption.textContent = texts.product_image;
            cell.append(caption);
        }
        image.src = imageUrl || fallbackUrl;
    }

    const freightSelector = '[data-ae-estimated-fee="estimated_shipping_fee"]';
    const taxSelector = '[data-ae-estimated-fee="estimated_tax_fee"]';

    function setShippingPending(row, pending, reason = '') {
        row.querySelector('[data-shipping-pending]').value = pending ? '1' : '0';
        const warning = row.querySelector('[data-shipping-warning]');
        warning.hidden = !pending;
        warning.title = reason || '未获取到报价，暂按零运费计算税费';
    }

    function updateTax(row) {
        const price = row.dataset.taxPrice;
        const freight = row.querySelector(freightSelector).value.trim();
        const rate = row.closest('form').dataset.taxRate;
        const tax = row.querySelector(taxSelector);
        if (!price || !/^\d+(\.\d+)?$/.test(price)) return;
        if (!/^\d{1,14}(\.\d{0,4})?$/.test(freight)) {
            tax.value = '';
            return;
        }
        // Match the server's decimal HALF_UP calculation, including half-cent ties.
        const digits = Math.max(...[price, freight].map(value => value.split('.')[1]?.length || 0));
        const units = (value, scale) => {
            const [whole, fraction = ''] = value.split('.');
            return BigInt(whole + fraction.padEnd(scale, '0'));
        };
        const divisor = 10n ** BigInt(digits + 2);
        const cents = ((units(price, digits) + units(freight, digits)) * units(rate, 2) + divisor / 2n) / divisor;
        tax.value = String(cents / 100n) + '.' + String(cents % 100n).padStart(2, '0');
    }

    function initializeEditor(form) {
        const link = form.querySelector('#ae-supplier-url');
        const source = form.elements.supplier_url;
        link.addEventListener('input', function () {
            const value = link.value.trim();
            const match = value.match(/^https?:\/\/(?:[a-z0-9-]+\.)*aliexpress\.(?:com|us|ru)\/item\/([0-9]{1,32})\.html\/?(?=[?#]|$)/i);
            if (match) link.value = match[1];
            source.value = /^\d{1,32}$/.test(value)
                ? 'https://www.aliexpress.com/item/' + value + '.html'
                : value;
            source.dispatchEvent(new Event('input'));
        });
        const rows = form.querySelector('[data-ae-rows]');
        const template = form.querySelector('[data-ae-template]');
        const rowMessage = form.querySelector('[data-ae-row-status]');
        const add = form.querySelector('[data-ae-add]');
        let nextIndex = rows.querySelectorAll('[data-ae-row]').length;

        function renderPreview(row) {
            const preview = row.querySelector('[data-ae-preview]');
            if (!preview) return;
            const segments = Array.from(row.querySelectorAll('[data-ae-part]'), input => input.value.trim());
            preview.textContent = segments.every(Boolean) ? form.dataset.prefix + segments.join('-') : form.dataset.previewEmpty;
        }

        function updateRows() {
            const current = rows.querySelectorAll('[data-ae-row]');
            rows.querySelectorAll('[data-ae-remove]').forEach(button => { button.disabled = current.length === 1; });
            add.disabled = current.length >= 50;
            rowMessage.textContent = add.disabled ? form.dataset.maxRows : '';
        }

        function createRow() {
            const fragment = template.content.cloneNode(true);
            const row = fragment.querySelector('[data-ae-row]');
            const previousPinyin = Array.from(rows.querySelectorAll('[data-ae-part="pinyin"]')).find(input => input.value.trim());
            row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace('__index__', nextIndex); });
            if (previousPinyin) row.querySelector('[data-ae-part="pinyin"]').value = previousPinyin.value;
            nextIndex++;
            rows.insertBefore(fragment, template);
            return row;
        }

        initializeVariantPicker(form, createRow, updateRows, renderPreview);

        rows.addEventListener('change', function (event) {
            if (!event.target.matches(freightSelector)) return;
            const row = event.target.closest('[data-ae-row]');
            if (!event.target.value.trim() && row.querySelector('[data-shipping-pending]').value === '1') {
                event.target.value = '0.00';
                updateTax(row);
            }
        });

        rows.addEventListener('input', function (event) {
            const row = event.target.closest('[data-ae-row]');
            if (!row) return;
            if (event.target.matches(freightSelector)) {
                const amount = event.target.value.trim();
                if (/^\d+(\.\d+)?$/.test(amount)) setShippingPending(row, false);
                updateTax(row);
            }
            if (event.target.matches('[data-ae-supplier-sku]')) {
                row.dataset.taxPrice = '';
                setShippingPending(row, false);
                row.querySelector('[data-ae-supplier-attr]').value = '';
                row.querySelector('[data-ae-variant-product]').value = '';
                row.querySelectorAll('[data-ae-sku-detail]').forEach(input => { input.value = ''; });
                row.querySelectorAll('[data-ae-estimated-fee]').forEach(input => { input.value = ''; });
                row.querySelector('[data-ae-cost-currency]').textContent = 'USD';
            }
            renderPreview(row);
        });
        rows.addEventListener('click', function (event) {
            if (event.target.closest('[data-confirm-free]')) {
                const row = event.target.closest('[data-ae-row]');
                row.querySelector(freightSelector).value = '0.00';
                setShippingPending(row, false);
                updateTax(row);
                return;
            }
            const button = event.target.closest('[data-ae-remove]');
            if (!button) return;
            button.closest('[data-ae-row]').remove();
            updateRows();
            add.focus();
        });
        add.addEventListener('click', function () {
            const row = createRow();
            const pinyin = row.querySelector('[data-ae-part="pinyin"]');
            renderPreview(row);
            updateRows();
            (pinyin.value ? row.querySelector('[data-ae-part="attribute"]') : pinyin).focus();
        });
        rows.querySelectorAll('[data-ae-row]').forEach(renderPreview);
        updateRows();

        const lookup = form.querySelector('[data-ae-lookup]');
        const supplier = form.elements.supplier_url;
        const lookupStatus = form.querySelector('[data-ae-lookup-status]');
        const existing = form.querySelector('[data-ae-existing]');
        let activeLookup;

        supplier.addEventListener('input', function () {
            activeLookup?.abort();
            link.removeAttribute('aria-invalid');
            form.querySelector('[data-ae-link-error]').textContent = '';
            delete existing.dataset.aeFormUrl;
            existing.hidden = true;
            lookupStatus.textContent = '';
            lookup.disabled = false;
        });
        lookup.addEventListener('click', async function () {
            if (!validateSupplierLink(form)) return;
            activeLookup?.abort();
            const controller = new AbortController();
            activeLookup = controller;
            const url = new URL(form.dataset.lookupUrl, location.href);
            url.searchParams.set('supplier_url', supplier.value.trim());

            lookup.disabled = true;
            existing.hidden = true;
            lookupStatus.textContent = form.dataset.lookupChecking;

            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
                const result = await response.json();
                if (controller.signal.aborted) return;
                if (!response.ok) {
                    lookupStatus.textContent = result.errors?.supplier_url?.[0] || form.dataset.lookupFailed;
                } else if (!result.existing) {
                    lookupStatus.textContent = form.dataset.lookupClear.replace(':id', () => result.product_id);
                } else if (String(result.existing.id) === form.dataset.productId) {
                    lookupStatus.textContent = form.dataset.lookupCurrent;
                } else {
                    lookupStatus.textContent = form.dataset.lookupFound.replace(':name', () => result.existing.name);
                    existing.dataset.aeFormUrl = result.existing.edit_url;
                    existing.hidden = false;
                }
            } catch (_) {
                if (!controller.signal.aborted) lookupStatus.textContent = form.dataset.lookupFailed;
            } finally {
                if (activeLookup === controller) lookup.disabled = false;
            }
        });
    }

    function initializeVariantPicker(form, createRow, updateRows, renderPreview) {
        const picker = form.querySelector('[data-ae-variant-picker]');
        if (!picker) return;

        const texts = JSON.parse(form.dataset.variantTexts);
        const supplier = form.elements.supplier_url;
        const fetchButton = form.querySelector('[data-ae-fetch-variants]');
        const status = form.querySelector('[data-ae-variant-status]');
        const options = picker.querySelector('[data-ae-variant-options]');
        const selectAll = picker.querySelector('[data-ae-select-all-variants]');
        const add = picker.querySelector('[data-ae-add-variants]');
        const selectionCount = picker.querySelector('[data-ae-variant-count]');
        const actionStatus = picker.querySelector('[data-ae-variant-action-status]');
        let variants = [];
        let productId = '';
        let productImage = null;
        let activeRequest;

        function selected() {
            return Array.from(options.querySelectorAll('input:checked:not(:disabled)'), input => variants[Number(input.value)]);
        }

        function updateButtons() {
            const count = selected().length;
            const selectableCount = options.querySelectorAll('input:not(:disabled)').length;
            selectAll.disabled = selectableCount === 0;
            selectAll.checked = selectableCount > 0 && count === selectableCount;
            selectAll.indeterminate = count > 0 && count < selectableCount;
            add.disabled = !count;
            selectionCount.textContent = texts.selected_count.replace(':count', count);
        }

        function showActionStatus(message = '', warning = false) {
            actionStatus.textContent = message;
            actionStatus.classList.toggle('is-warning', warning);
        }

        function renderVariants(items) {
            options.replaceChildren(...items.map((variant, index) => {
                const row = document.createElement('tr');
                const checkbox = document.createElement('input');
                const label = variant.label || variant.sku_id || texts.missing_id;
                checkbox.type = 'checkbox';
                checkbox.value = String(index);
                checkbox.disabled = !variant.sku_id;
                checkbox.setAttribute('aria-label', texts.select.replace(':name', () => label));
                row.insertCell().append(checkbox);
                renderVariantImage(row.insertCell(), variant.image_url, productImage, texts);
                row.insertCell().textContent = variant.label;
                row.insertCell().textContent = variant.sku_id || texts.missing_id;
                row.insertCell().textContent = variant.price ?? texts.blank;
                row.insertCell().textContent = variant.currency || texts.blank;
                const freight = row.insertCell();
                freight.textContent = variant.estimated_shipping_fee ?? texts.blank;
                if (variant.shipping_error) {
                    const warning = document.createElement('small');
                    warning.className = 'ae-freight-warning';
                    warning.textContent = '待核实';
                    warning.title = variant.shipping_error;
                    freight.append(warning);
                }
                row.insertCell().textContent = variant.estimated_tax_fee ?? texts.blank;
                return row;
            }));
            picker.hidden = items.length === 0;
            updateButtons();
        }

        function reset() {
            variants = [];
            productId = '';
            productImage = null;
            renderVariants([]);
            showActionStatus();
        }

        function fillVariant(row, variant) {
            const costCurrency = row.querySelector('[data-ae-cost-currency]');
            const currency = variant.currency || 'USD';
            if (costCurrency.textContent.trim() !== currency) {
                row.querySelectorAll('[data-ae-estimated-fee]').forEach(input => { input.value = ''; });
            }
            costCurrency.textContent = currency;
            row.dataset.taxPrice = variant.price ?? '';
            const freight = row.querySelector(freightSelector);
            const tax = row.querySelector(taxSelector);
            const pending = row.querySelector('[data-shipping-pending]').value === '1';
            if (!freight.value.trim() || pending) {
                freight.value = variant.estimated_shipping_fee ?? '0.00';
                setShippingPending(row, !!variant.shipping_error, variant.shipping_error);
                if (pending || !tax.value.trim()) tax.value = variant.estimated_tax_fee ?? '';
            } else if (!tax.value.trim()) {
                updateTax(row);
            }
            row.querySelector('[data-ae-supplier-sku]').value = variant.sku_id;
            const attribute = row.querySelector('[data-ae-supplier-attr]');
            if (!attribute.value) attribute.value = variant.sku_attr;
            row.querySelector('[data-ae-variant-product]').value = productId;
            const details = {
                supplier_price: variant.price,
                supplier_original_price: variant.original_price,
                supplier_currency: variant.currency,
                supplier_image_url: variant.image_url,
                supplier_product_image_url: productImage,
            };
            row.querySelectorAll('[data-ae-sku-detail]').forEach(input => {
                input.value = details[input.dataset.aeSkuDetail] ?? '';
            });
        }

        let referenceProductId = form.dataset.supplierProductId;
        supplier.addEventListener('input', function () {
            const enteredProductId = supplier.value.trim().match(/^https?:\/\/(?:[a-z0-9-]+\.)*aliexpress\.(?:com|us|ru)\/item\/([0-9]{1,32})\.html\/?(?=[?#]|$)/i)?.[1];
            if (enteredProductId && enteredProductId !== referenceProductId) {
                if (referenceProductId) {
                    form.querySelectorAll('[data-ae-row]').forEach(row => {
                        row.dataset.taxPrice = '';
                        setShippingPending(row, false);
                    });
                    form.querySelectorAll('[data-ae-estimated-fee], [data-ae-sku-detail], [data-ae-variant-product]').forEach(input => { input.value = ''; });
                    form.querySelectorAll('[data-ae-cost-currency]').forEach(label => { label.textContent = 'USD'; });
                }
                referenceProductId = enteredProductId;
            }
            activeRequest?.abort();
            reset();
            status.textContent = '';
            fetchButton.disabled = false;
        });

        fetchButton.addEventListener('click', async function () {
            if (!validateSupplierLink(form)) return;
            activeRequest?.abort();
            const request = new AbortController();
            activeRequest = request;
            reset();
            fetchButton.disabled = true;
            status.textContent = texts.loading;
            const url = new URL(form.dataset.variantsUrl, location.href);
            url.searchParams.set('supplier_url', supplier.value.trim());

            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
                const data = await response.json();
                if (request.signal.aborted) return;
                if (!response.ok) {
                    status.textContent = data.errors?.supplier_url?.[0] || texts.unavailable;
                    return;
                }
                productId = data.product_id;
                productImage = data.product_image_url;
                variants = data.variants;
                renderVariants(variants);
                status.textContent = variants.length ? texts.loaded.replace(':count', variants.length) : texts.empty;
            } catch (_) {
                if (!request.signal.aborted) status.textContent = texts.unavailable;
            } finally {
                if (activeRequest === request) {
                    activeRequest = null;
                    fetchButton.disabled = false;
                }
            }
        });

        options.addEventListener('change', function () {
            showActionStatus();
            updateButtons();
        });
        selectAll.addEventListener('change', function () {
            options.querySelectorAll('input:not(:disabled)').forEach(input => { input.checked = selectAll.checked; });
            showActionStatus();
            updateButtons();
        });
        add.addEventListener('click', function () {
            const wanted = new Map(selected().map(variant => [variant.sku_id, variant]));
            const targetRows = Array.from(form.querySelectorAll('[data-ae-row]'));
            const skuOf = row => row.querySelector('[data-ae-supplier-sku]').value.trim();
            const refresh = targetRows.filter(row => wanted.has(skuOf(row)));
            const entered = new Set(refresh.map(skuOf));
            const pending = Array.from(wanted.values()).filter(variant => !entered.has(variant.sku_id));
            const blankRows = targetRows.filter(row => !row.querySelector('[data-ae-supplier-sku]').value.trim()
                && !row.querySelector('[data-ae-supplier-attr]').value.trim()
                && row.querySelector('[data-ae-part="pinyin"]')?.value === ''
                && row.querySelector('[data-ae-part="attribute"]')?.value === ''
                && row.querySelector('select').value === '1');
            const available = Math.max(0, 50 - targetRows.length + blankRows.length);
            if (pending.length > available) {
                showActionStatus(texts.batch_limit.replace(':count', pending.length).replace(':available', available), true);
                return;
            }
            refresh.forEach(row => fillVariant(row, wanted.get(skuOf(row))));
            for (const variant of pending) {
                const row = blankRows.shift() || createRow();
                const attribute = row.querySelector('[data-ae-part="attribute"]');
                const description = variant.label.replace(/[^\p{L}\p{N}._*\-]+/gu, '-').replace(/^[^\p{L}\p{N}]+/u, '');
                attribute.value = Array.from(description).slice(0, attribute.maxLength).join('').replace(/-+$/, '');
                fillVariant(row, variant);
                renderPreview(row);
            }
            if (refresh.length && pending.length) {
                showActionStatus(texts.added_and_refreshed.replace(':added', pending.length).replace(':refreshed', refresh.length));
            } else {
                showActionStatus(pending.length ? texts.added.replace(':count', pending.length) : texts.refreshed.replace(':count', refresh.length));
            }
            options.querySelectorAll('input:checked').forEach(input => { input.checked = false; });
            updateRows();
            updateButtons();
        });
    }

})();
