(() => {
    'use strict';

    const root = document.querySelector('[data-ae-library]');
    if (!root) return;

    const pageCheck = root.querySelector('[data-check-page]');
    const rows = Array.from(root.querySelectorAll('[data-product-id]'));
    const clear = root.querySelector('[data-clear-selection]');
    const countText = count => root.dataset.selectedText.replace('__COUNT__', String(count));
    const storageKey = 'operation.aliexpress.selection.' + root.dataset.userId;
    const selected = new Set();

    function showRows(group, expanded) {
        const toggle = group.querySelector('[data-toggle-rows]');
        group.querySelector('.ae-group-grid').hidden = !expanded;
        toggle.setAttribute('aria-expanded', String(expanded));
        toggle.textContent = expanded ? toggle.dataset.collapse : toggle.dataset.expand;
    }

    function updateChecks(master, boxes) {
        const count = boxes.filter(box => box.checked).length;
        master.checked = count > 0 && count === boxes.length;
        master.indeterminate = count > 0 && count < boxes.length;
        boxes.forEach(box => box.closest('tr,[data-group]').dataset.selected = box.checked ? '1' : '0');
        return count;
    }

    function renderSelection() {
        rows.forEach(box => box.checked = selected.has(box.dataset.productId));
        updateChecks(pageCheck, rows);
        root.querySelector('[data-selected-count]').textContent = countText(selected.size);
        clear.disabled = selected.size === 0;
    }

    function restoreSelection() {
        try {
            const ids = JSON.parse(sessionStorage.getItem(storageKey) || '[]');
            selected.clear();
            ids.forEach(id => selected.add(id));
        } catch {
            // In restricted browser sessions keep the current page usable.
        }
        renderSelection();
    }

    function saveSelection() {
        try {
            if (selected.size) sessionStorage.setItem(storageKey, JSON.stringify([...selected]));
            else sessionStorage.removeItem(storageKey);
        } catch {
            // Storage can be blocked by the browser.
        }
        renderSelection();
    }

    function clearSelection() {
        selected.clear();
        saveSelection();
    }

    root.addEventListener('change', event => {
        const input = event.target;
        if (input.matches('[data-page-size]')) input.form.requestSubmit();
        if (input.matches('[data-all-variants],[data-variant]')) updateVariants(input);
        if (!input.matches('[data-check-page],[data-product-id]')) return;
        (input === pageCheck ? rows : [input]).forEach(box => {
            if (input.checked) selected.add(box.dataset.productId);
            else selected.delete(box.dataset.productId);
        });
        saveSelection();
    });
    clear.addEventListener('click', clearSelection);
    root.querySelector('[data-reset]').addEventListener('click', clearSelection);
    window.addEventListener('pageshow', restoreSelection);
    restoreSelection();

    const dialog = root.querySelector('[data-dialog]');
    const content = dialog.querySelector('[data-content]');
    const loading = dialog.querySelector('[data-loading-state]');
    const error = dialog.querySelector('[data-error]');
    const viewer = root.querySelector('[data-viewer]');
    const viewerImage = viewer.querySelector('img');
    let pending;
    let dialogUrl;

    function updateVariants(input) {
        const master = content.querySelector('[data-all-variants]');
        if (!master) return;
        const boxes = Array.from(content.querySelectorAll('[data-variant]'));
        if (input === master) boxes.forEach(box => box.checked = master.checked);
        const count = updateChecks(master, boxes);
        content.querySelector('[data-variant-count]').textContent = countText(count);
        content.querySelectorAll('[data-copy-material],[data-copy-variants]').forEach(button => {
            button.disabled = !count;
        });
    }

    function publisher(panel, signal) {
        const t = JSON.parse(panel.dataset.i18n);
        const one = selector => panel.querySelector(selector);
        const all = selector => Array.from(panel.querySelectorAll(selector));
        const workspace = one('[data-workspace]');
        const scroll = one('[data-scroll]');
        const refresh = one('[data-refresh]');
        const notice = one('[data-notice]');
        const exit = one('[data-exit]');
        const closeLabel = exit.textContent;
        const steps = dialog.querySelectorAll('[data-steps] li');
        let jobs = [];
        let busy = false;
        let ticket;
        let editorPosition = 0;
        let allowedImages = new Set();
        const manualPrices = new WeakMap();
        const currency = () => one('[data-currency]').value.toUpperCase();

        function rememberPrice(input) {
            if (!manualPrices.has(input)) manualPrices.set(input, new Map());
            manualPrices.get(input).set(currency(), input.value);
            input.parentElement.querySelector('[data-restore-price]').hidden = false;
        }

        // Integer cents and hundredths of a percentage point, rounding half up at each division.
        function formulaPrices(total, share, discount) {
            if (!total || total === '0.00') return null;
            const divide = (amount, rate) => (amount * 10000n + rate / 2n) / rate;
            const money = cents => String(cents / 100n) + '.' + String(cents % 100n).padStart(2, '0');
            const subscription = divide(BigInt(total.replace('.', '')), share);
            const original = divide(subscription, 10000n - discount);
            return {
                subscription: money(subscription), original: money(original),
                prefill: original <= 9999999999n ? money(original) : '',
            };
        }

        function updatePrices() {
            const unit = currency();
            const share = one('[data-cost-share]');
            const discount = one('[data-discount]');
            const valid = share.validity.valid && discount.validity.valid;
            one('[data-rate-error]').hidden = valid;
            const points = field => BigInt(Math.round(field.valueAsNumber * 100));
            const costs = new Map();
            one('[data-price-currency]').textContent = unit;
            all('[data-calc]').forEach(row => {
                const {total, calc} = row.dataset;
                const prices = valid ? formulaPrices(total, points(share), points(discount)) : null;
                const matches = row.dataset.unit === unit;
                const suggested = matches && prices?.prefill ? prices.prefill : '';
                costs.set(calc, suggested);
                row.querySelector('[data-share-label]').textContent = valid ? share.valueAsNumber : '—';
                row.querySelector('[data-discount-label]').textContent = valid ? discount.valueAsNumber : '—';
                row.querySelectorAll('[data-subscription]').forEach(el => el.textContent = prices?.subscription ?? '—');
                row.querySelector('[data-original-price]').textContent = prices?.original ?? '—';
                row.querySelector('[data-suggested]').hidden = !suggested;
                row.querySelector('[data-suggested-value]').textContent = suggested ? suggested + ' ' + unit : '';
                row.querySelector('[data-mismatch]').hidden = matches || !prices?.prefill;
                row.querySelector('[data-unpriced]').hidden = !valid || !!prices?.prefill;
            });
            all('[data-price]').forEach(input => {
                const manual = manualPrices.get(input)?.get(unit);
                input.value = manual ?? costs.get(input.dataset.priceId) ?? '';
                input.parentElement.querySelector('[data-restore-price]').hidden = manual === undefined;
            });
        }

        function updateCurrency() {
            updatePrices();
            one('[data-batch]').value = '';
        }
        class PublishError extends Error {}

        function message(value, isError = false) {
            notice.textContent = value;
            notice.hidden = !value;
            notice.classList.toggle('ae-warning', isError);
        }

        function stage(index) {
            steps.forEach((step, i) => {
                step.classList.toggle('is-done', i < index);
                if (i === index) step.setAttribute('aria-current', 'step');
                else step.removeAttribute('aria-current');
            });
            ['editor', 'confirm', 'outcome'].forEach((name, i) => {
                const pane = one('[data-' + name + ']');
                if (pane) pane.hidden = i !== index;
            });
            one('[data-material]').hidden = one('[data-source]').hidden = index !== 0;
            one('[data-review-open]').hidden = one('[data-sell-count]').hidden = index !== 0 || !one('[data-form]');
            one('[data-back]').hidden = one('[data-submit]').hidden = index !== 1;
            one('[data-again]').hidden = one('[data-finish-count]').hidden = true;
            exit.textContent = [closeLabel, t.cancel, t.done][index];
            message('');
            scroll.scrollTop = index === 0 ? editorPosition : 0;
        }

        async function post(url, body, html = false) {
            const response = await fetch(url, {
                method: 'POST', cache: 'no-store', signal,
                headers: {'X-CSRF-TOKEN': panel.dataset.csrf, 'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json'},
                body: JSON.stringify(body),
            });
            if (response.redirected || response.status === 403 || response.status === 419) throw new PublishError(t.denied);
            if (response.status === 404) throw new PublishError(dialog.dataset.missing);
            if (response.status === 422) throw new PublishError((await response.json()).message);
            if (!response.ok) throw new PublishError(t.failed);
            return html ? response.text() : response.json();
        }

        function syncGallery() {
            const chosen = all('[data-photo]:checked');
            one('[data-photo-count]').textContent = t.photo_count.replace(':count', chosen.length);
            all('[data-tile]').forEach(tile => {
                tile.querySelector('[data-cover]').hidden = tile.querySelector('[data-photo]') !== chosen[0];
                tile.querySelector('[data-left]').disabled = !tile.previousElementSibling;
                tile.querySelector('[data-right]').disabled = !tile.nextElementSibling;
            });
        }

        function synchronize() {
            const stores = all('[data-store]:checked');
            one('[data-shop-count]').textContent = t.selected.replace(':count', stores.length);
            if (!one('[data-form]')) return;
            const usable = all('[data-sell]:enabled');
            const count = updateChecks(one('[data-every]'), usable);
            one('[data-every]').disabled = !usable.length;
            usable.forEach(box => box.closest('tr').querySelectorAll('[type=number]').forEach(field => field.disabled = !box.checked));
            one('[data-sell-count]').textContent = t.rows.replace(':count', count);
            one('[data-price-currency]').textContent = one('[data-currency]').value.toUpperCase();
            syncGallery();
        }

        function node(tag, className, text) {
            const el = document.createElement(tag);
            if (className) el.className = className;
            if (text !== undefined) el.textContent = text;
            return el;
        }

        function image(src) {
            const img = new Image();
            img.alt = '';
            img.loading = 'lazy';
            img.referrerPolicy = 'no-referrer';
            img.src = src;
            return img;
        }

        function photo(src) {
            const button = node('button', 'ae-photo');
            button.type = 'button';
            button.dataset.zoom = '';
            button.setAttribute('aria-label', t.zoom);
            button.append(image(src));
            return button;
        }

        function parseDescription(html) {
            const template = document.createElement('template');
            template.innerHTML = html;
            return template.content;
        }

        // Reconstruct the unsaved preview without attaching any user-supplied node or attribute.
        function previewDescription(show) {
            const field = one('[data-description]');
            one('[data-html-edit]').setAttribute('aria-pressed', String(!show));
            one('[data-html-preview]').setAttribute('aria-pressed', String(show));
            one('[data-html-output]').hidden = !show;
            field.hidden = show;
            if (!show) return;
            const safe = new Set('p br h2 h3 h4 ul ol li b strong em i div table thead tbody tr th td'.split(' '));
            const discard = new Set('script style iframe object embed form svg video noscript template a'.split(' '));
            const output = one('[data-local-preview]');
            output.replaceChildren();
            function append(parent, source, depth) {
                if (depth > 80) return;
                for (const child of source.childNodes) {
                    if (child.nodeType === Node.TEXT_NODE) {
                        parent.append(child.textContent);
                    } else if (child.nodeType === Node.ELEMENT_NODE) {
                        const tag = child.localName;
                        if (discard.has(tag)) continue;
                        if (tag === 'img') {
                            const src = child.getAttribute('src');
                            if (allowedImages.has(src)) parent.append(image(src));
                            continue;
                        }
                        const target = safe.has(tag) ? node(tag) : parent;
                        if (target !== parent) parent.append(target);
                        append(target, child, depth + 1);
                    }
                }
            }
            append(output, parseDescription(field.value), 0);
            if (!output.textContent.trim() && !output.querySelector('img')) output.textContent = t.empty_description;
        }

        async function preview() {
            if (busy) return;
            busy = refresh.disabled = true;
            editorPosition = 0;
            workspace.replaceChildren();
            stage(0);
            message(t.loading);
            try {
                const html = await post(panel.dataset.preview, {}, true);
                if (signal.aborted) return;
                const template = document.createElement('template');
                template.innerHTML = html;
                if (!template.content.firstElementChild?.matches('[data-editor]')) throw new Error(t.failed);
                workspace.replaceChildren(template.content);
                const field = one('[data-description]');
                if (field) {
                    const original = parseDescription(field.defaultValue);
                    allowedImages = new Set(Array.from(original.querySelectorAll('img[src]'), img => img.getAttribute('src')));
                    field.addEventListener('invalid', () => previewDescription(false));
                }
                synchronize();
                if (field) updateCurrency();
                stage(0);
            } catch (error) {
                if (!signal.aborted) message(error instanceof PublishError ? error.message : t.failed, true);
            } finally {
                busy = refresh.disabled = false;
            }
        }

        function storeLabel(job) {
            const label = node('div', 'ae-shop-label');
            const name = node('div');
            name.append(node('strong', '', job.name));
            if (job.domain && job.domain !== job.name) name.append(node('small', '', job.domain));
            const icon = node('i', 'ae-shop-icon fa fa-shopping-bag');
            icon.setAttribute('aria-hidden', 'true');
            label.append(icon, name);
            return label;
        }

        function reviewRow(row) {
            const tr = node('tr');
            const picture = tr.insertCell();
            if (row.image) picture.append(photo(row.image));
            else picture.textContent = '—';
            const sku = node('div', 'ae-sku-line');
            const button = node('button', 'flt-row-action');
            button.type = 'button';
            button.dataset.copy = row.sku;
            button.setAttribute('aria-label', t.copy_sku + ' ' + row.sku);
            button.title = t.copy_sku;
            button.append(node('i', 'fa fa-copy'));
            sku.append(node('span', 'ae-code', row.sku), button);
            tr.insertCell().append(sku);
            const columns = one('.ae-review-table').tHead.rows[0].cells;
            const price = tr.insertCell();
            price.dataset.caption = columns[2].textContent;
            price.textContent = Number(row.price).toFixed(2);
            const quantity = tr.insertCell();
            quantity.dataset.caption = columns[3].textContent;
            quantity.textContent = row.quantity;
            return tr;
        }

        function renderGallery(images) {
            const main = one('[data-main-image]');
            const thumbs = one('[data-final-images]');
            const extra = one('[data-extra-images]');
            const more = one('[data-more-images]');
            main.hidden = !images.length;
            main.replaceChildren(...(images.length ? [photo(images[0])] : []));
            thumbs.replaceChildren(...images.slice(1, 7).map(photo));
            extra.replaceChildren(...images.slice(7).map(photo));
            extra.hidden = true;
            more.hidden = images.length <= 7;
            more.textContent = '+' + extra.childElementCount;
            more.setAttribute('aria-expanded', 'false');
            more.setAttribute('aria-label', t.show_images);
        }

        function confirmPanel(stores, data, mode, currency, variants) {
            ticket = data.ticket;
            editorPosition = scroll.scrollTop;
            const active = mode === 'ACTIVE';
            for (const badge of all('.ae-mode')) {
                badge.textContent = t[mode];
                badge.classList.toggle('is-live', active);
            }
            one('[data-submit]').textContent = ticket ? (active ? t.live_submit : t.draft_submit) : t.resume;
            one('[data-final-currency]').textContent = one('[data-final-unit]').textContent = currency;
            one('[data-final-shops]').textContent = t.selected.replace(':count', stores.length);
            one('[data-final-count]').textContent = t.rows.replace(':count', variants.length);
            one('[data-row-total]').textContent = variants.length;
            one('[data-shop-total]').textContent = stores.length;
            one('[data-final-title]').textContent = data.title;
            renderGallery(data.images || []);
            const description = one('[data-final-description]');
            description.open = false;
            description.hidden = !ticket;
            one('[data-recovery]').hidden = !!ticket;
            // Only the server's sanitized output is used for the actual confirmation.
            const finalBody = one('[data-final-body]');
            finalBody.replaceChildren();
            if (ticket) {
                const clean = parseDescription(data.description);
                clean.querySelectorAll('img').forEach(img => {
                    img.loading = 'lazy';
                    img.referrerPolicy = 'no-referrer';
                });
                finalBody.append(clean);
            }
            one('[data-final-skus]').replaceChildren(...variants.map(reviewRow));
            jobs = stores.map(store => ({
                id: Number(store.value), name: store.dataset.name, domain: store.dataset.domain, mode,
                line: node('div', 'ae-result-line'), resume: data.resume,
            }));
            one('[data-final-stores]').replaceChildren(...jobs.map(storeLabel));
            stage(1);
        }

        function renderJob(job) {
            const result = job.result;
            const state = result?.status || 'waiting';
            job.line.dataset.state = state;
            const status = node('div', 'ae-job-status');
            status.append(node('strong', 'ae-status', t[state + '_label']));
            if (result?.message && state !== 'sending') status.append(node('span', '', result.message));
            const action = node('div', 'ae-job-link');
            if (result?.url) {
                const link = node('a', '', t.admin);
                link.href = result.url;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                action.append(link);
            } else {
                action.textContent = '—';
            }
            job.line.replaceChildren(storeLabel(job), status, action);
        }

        function progress(finished = false) {
            const total = jobs.length;
            const ok = jobs.filter(job => job.result?.status === 'success').length;
            const failed = jobs.filter(job => ['failed', 'duplicate'].includes(job.result?.status)).length;
            const completed = ok + failed;
            const percent = Math.round(completed / total * 100);
            const complete = ok === total;
            const outcome = one('[data-outcome]');
            outcome.dataset.state = !finished ? 'working' : complete ? 'success' : 'attention';
            one('[data-progress-title]').textContent = !finished ? t.running
                : complete ? (jobs[0].mode === 'ACTIVE' ? t.all_live : t.all_saved) : ok ? t.attention : t.none_done;
            one('[data-progress-summary]').textContent = t.processed.replace(':completed', completed).replace(':total', total);
            one('[data-progress]').value = percent;
            one('[data-percentage]').textContent = percent + '%';
            one('[data-total]').textContent = total;
            one('[data-succeeded]').textContent = ok;
            one('[data-running]').textContent = total - completed;
            one('[data-failed]').textContent = failed;
            if (finished) {
                one('[data-again]').hidden = !jobs.some(job => ['failed', 'pending'].includes(job.result?.status));
                const count = one('[data-finish-count]');
                count.hidden = false;
                count.textContent = t.progress.replace(':total', total).replace(':ok', ok).replace(':failed', total - ok);
            }
        }

        panel.addEventListener('submit', async event => {
            event.preventDefault();
            if (busy) return;
            const stores = all('[data-store]:checked');
            const gallery = all('[data-photo]:checked').map(input => Number(input.value));
            const boxes = all('[data-sell]:checked:enabled');
            if (!stores.length || stores.length > 6) return message(t.limit, true);
            if (!gallery.length || !boxes.length) return message(t.choose, true);
            const variants = boxes.map(box => ({
                id: Number(box.value), price: box.closest('tr').querySelector('[data-price]').value,
                quantity: Number(box.closest('tr').querySelector('[data-quantity]').value),
            }));
            const data = {
                token: event.target.dataset.token, stores: stores.map(box => Number(box.value)), variants, gallery,
                title: one('[data-title]').value, description: one('[data-description]').value,
                currency: one('[data-currency]').value.toUpperCase(), status: one('[data-mode]').value,
            };
            busy = refresh.disabled = workspace.inert = true;
            one('[data-review-open]').disabled = true;
            message(t.checking);
            try {
                const review = await post(panel.dataset.review, data);
                if (!signal.aborted) confirmPanel(stores, review, data.status, data.currency,
                    variants.map((row, i) => ({
                        ...row, sku: boxes[i].dataset.sku,
                        image: boxes[i].dataset.image || review.images[0],
                    })));
            } catch (error) {
                if (!signal.aborted) message(error instanceof PublishError ? error.message : t.failed, true);
            } finally {
                busy = refresh.disabled = workspace.inert = false;
                one('[data-review-open]').disabled = false;
            }
        });

        async function submit() {
            if (busy) return;
            busy = refresh.disabled = true;
            dialog.dataset.publishing = '1';
            dialog.querySelectorAll('[data-close]').forEach(button => button.disabled = true);
            const queue = jobs.filter(job => !['success', 'duplicate'].includes(job.result?.status));
            queue.forEach(job => job.result = null);
            jobs.forEach(renderJob);
            one('[data-results]').replaceChildren(...jobs.map(job => job.line));
            stage(2);
            progress();
            try {
                for (const job of queue) {
                    if (signal.aborted) break;
                    job.result = {status: 'sending'};
                    renderJob(job);
                    job.line.scrollIntoView({block: 'nearest'});
                    try {
                        for (let attempt = 0; attempt < 31 && !signal.aborted; attempt++) {
                            const payload = job.resume ? {resume: job.resume} : {ticket};
                            job.result = await post(panel.dataset.shopify, {store: job.id, ...payload});
                            job.resume = job.result.resume;
                            renderJob(job);
                            if (job.result.status !== 'pending' || !job.resume) break;
                            if (attempt === 30) {
                                job.result.message = t.pending;
                                renderJob(job);
                                break;
                            }
                            await new Promise(resolve => setTimeout(resolve, 2000));
                        }
                    } catch (error) {
                        job.result = {status: 'failed', message: error instanceof PublishError ? error.message : t.failed, url: job.result?.url};
                        renderJob(job);
                    }
                    progress();
                }
                progress(true);
                scroll.scrollTop = 0;
            } finally {
                delete dialog.dataset.publishing;
                dialog.querySelectorAll('[data-close]').forEach(button => button.disabled = false);
                busy = refresh.disabled = false;
            }
        }

        panel.addEventListener('input', event => {
            if (event.target.matches('[data-currency]')) updateCurrency();
            if (event.target.matches('[data-cost-share],[data-discount]')) updatePrices();
            if (event.target.matches('[data-price]')) rememberPrice(event.target);
            if (!event.target.matches('[data-store-filter]')) return;
            const term = event.target.value.toLowerCase().trim();
            const rows = all('[data-store-row]');
            rows.forEach(row => {
                const {name, domain} = row.querySelector('[data-store]').dataset;
                row.hidden = !(name + ' ' + domain).toLowerCase().includes(term);
            });
            one('[data-no-matches]').hidden = !rows.length || rows.some(row => !row.hidden);
        });
        panel.addEventListener('change', event => {
            if (!event.target.closest('[data-editor]')) return;
            if (event.target.matches('[data-calc-picker]')) {
                all('[data-calc]').forEach(row => row.hidden = row.dataset.calc !== event.target.value);
                return;
            }
            if (event.target.matches('[data-every]')) {
                all('[data-sell]:enabled').forEach(box => box.checked = event.target.checked);
            }
            if (event.target.matches('[data-store]') && all('[data-store]:checked').length > 6) {
                event.target.checked = false;
                message(t.limit, true);
            } else {
                message('');
            }
            synchronize();
        });
        panel.addEventListener('click', event => {
            const button = event.target.closest('button');
            if (!button || busy || button.disabled) return;
            if (button === refresh) preview();
            if (button.matches('[data-html-edit],[data-html-preview]')) previewDescription(button.matches('[data-html-preview]'));
            if (button.matches('[data-more-images]')) {
                const extra = one('[data-extra-images]');
                extra.hidden = !extra.hidden;
                button.setAttribute('aria-expanded', String(!extra.hidden));
                button.setAttribute('aria-label', extra.hidden ? t.show_images : t.hide_images);
                button.textContent = extra.hidden ? '+' + extra.childElementCount : t.hide_images;
            }
            if (button.matches('[data-restore]')) {
                all('[data-title],[data-description]').forEach(field => field.value = field.defaultValue);
                previewDescription(one('[data-description]').hidden);
            }
            if (button.matches('[data-restore-price]')) {
                const input = button.parentElement.querySelector('[data-price]');
                manualPrices.get(input)?.delete(currency());
                updatePrices();
            }
            if (button.matches('[data-apply]')) {
                const field = one('[data-batch]');
                if (field.value && field.reportValidity()) {
                    all('[data-price]:enabled').forEach(input => {
                        input.value = field.value;
                        rememberPrice(input);
                    });
                } else if (!field.value) field.focus();
            }
            if (button.matches('[data-left],[data-right]')) {
                const tile = button.closest('[data-tile]');
                if (button.matches('[data-left]')) tile.previousElementSibling?.before(tile);
                else tile.nextElementSibling?.after(tile);
                syncGallery();
            }
            if (button.matches('[data-back]')) stage(0);
            if (button.matches('[data-resume]')) {
                const result = JSON.parse(button.dataset.resume);
                confirmPanel([button.closest('[data-store-row]').querySelector('[data-store]')],
                    result, result.target, result.currency, result.variants);
            }
            if (button.matches('[data-submit],[data-again]')) submit();
        });
        preview();
    }


    async function loadDialog() {
        pending?.abort();
        const request = new AbortController();
        pending = request;
        content.replaceChildren();
        loading.hidden = false;
        error.hidden = true;
        if (!dialog.open) dialog.showModal();
        try {
            const response = await fetch(dialogUrl, {
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                cache: 'no-store',
                signal: request.signal,
            });
            if (!response.ok || response.redirected) throw new Error(String(response.status));
            const template = document.createElement('template');
            template.innerHTML = await response.text();
            const product = template.content.firstElementChild;
            if (!product?.matches('[data-product-dialog]')) throw new Error();
            if (request.signal.aborted) return;
            content.replaceChildren(product);
            updateVariants();
            const panel = product.querySelector('[data-publisher]');
            if (panel) publisher(panel, request.signal);
            dialog.scrollTop = 0;
        } catch (failure) {
            if (request.signal.aborted) return;
            error.querySelector('p').textContent = failure.message === '404' ? dialog.dataset.missing : dialog.dataset.failure;
            error.hidden = false;
        } finally {
            if (!request.signal.aborted) loading.hidden = true;
        }
    }

    dialog.addEventListener('cancel', event => {
        if (dialog.dataset.publishing) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        pending?.abort();
        content.replaceChildren();
        dialog.querySelector('.ae-feedback').hidden = true;
    });
    viewer.addEventListener('close', () => viewerImage.removeAttribute('src'));
    [dialog, viewer].forEach(modal => {
        modal.addEventListener('click', event => {
            if (event.target !== modal || modal.dataset.publishing) return;
            const bounds = modal.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right ||
                event.clientY < bounds.top || event.clientY > bounds.bottom) modal.close();
        });
    });

    function missingImage(img) {
        if (img.dataset.fallback) {
            img.src = img.dataset.fallback;
            delete img.dataset.fallback;
            return;
        }
        const photo = img.closest('[data-zoom]');
        if (photo) photo.replaceWith(root.querySelector('[data-image-missing]').content.cloneNode(true));
    }
    root.addEventListener('error', event => {
        if (event.target.matches('.ae-photo img')) missingImage(event.target);
    }, true);
    root.querySelectorAll('.ae-photo img').forEach(img => {
        if (img.complete && !img.naturalWidth) missingImage(img);
    });

    function legacyCopy(text, host) {
        const field = document.createElement('textarea');
        const previous = document.activeElement;
        field.value = text;
        field.className = 'flt-sr-only';
        field.readOnly = true;
        host.append(field);
        try {
            field.select();
            return document.execCommand('copy');
        } finally {
            field.remove();
            previous?.focus({preventScroll: true});
        }
    }

    let feedbackTimer;
    async function copy(text) {
        const host = dialog.open ? dialog : root;
        let copied = false;
        try {
            await navigator.clipboard.writeText(text);
            copied = true;
        } catch {
            try { copied = legacyCopy(text, host); } catch { copied = false; }
        }
        clearTimeout(feedbackTimer);
        root.querySelectorAll('.ae-feedback').forEach(item => item.hidden = true);
        const feedback = host.querySelector(':scope > .ae-feedback');
        feedback.textContent = copied ? root.dataset.copied : root.dataset.copyFailed;
        feedback.classList.toggle('ae-failure', !copied);
        feedback.hidden = false;
        feedbackTimer = setTimeout(() => feedback.hidden = true, copied ? 1800 : 4000);
    }

    root.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button || button.disabled) return;
        if (button.hasAttribute('data-toggle-rows')) {
            const group = button.closest('[data-group]');
            const expanding = button.getAttribute('aria-expanded') !== 'true';
            showRows(group, expanding);
            if (!expanding) button.scrollIntoView({block: 'nearest'});
        } else if (button.hasAttribute('data-copy-group')) {
            const skus = button.closest('[data-group]').querySelectorAll('.ae-code[data-copy]');
            copy(Array.from(skus, sku => sku.dataset.copy).join('\n'));
        } else if (button.hasAttribute('data-close')) {
            button.closest('dialog').close();
        } else if (button.dataset.dialogUrl) {
            dialogUrl = button.dataset.dialogUrl;
            dialog.querySelector('h3').textContent = button.dataset.title;
            loadDialog();
        } else if (button.hasAttribute('data-retry')) {
            loadDialog();
        } else if (button.hasAttribute('data-zoom')) {
            const img = button.querySelector('img');
            viewerImage.src = img.src;
            viewerImage.alt = img.alt;
            viewer.showModal();
        } else if (button.hasAttribute('data-copy')) {
            copy(button.dataset.copy);
        } else if (button.matches('[data-copy-material],[data-copy-variants]')) {
            const boxes = Array.from(content.querySelectorAll('[data-variant]:checked'));
            if (!boxes.length) return;
            const heading = button.dataset.copyMaterial;
            const lines = boxes.map(box => heading ? box.dataset.line : box.value);
            if (heading) lines.unshift(heading);
            copy(lines.join('\n'));
        }
    });
})();
