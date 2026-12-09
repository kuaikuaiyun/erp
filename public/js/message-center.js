(function () {
    const root = document.querySelector('[data-message-center]');
    if (!root || root.dataset.initialized) return;
    root.dataset.initialized = '1';
    const find = selector => root.querySelector(selector);
    const text = JSON.parse(find('[data-mc-text]').textContent);
    const format = (key, values) => text[key].replace(/:([a-z]+)/g, (_, name) => values[name]);
    const panel = find('.erp-message-panel');
    const toggle = find('[data-mc-toggle]');
    const badge = find('[data-mc-badge]');
    const list = find('[data-mc-items]');
    const editor = find('[data-mc-editor]');
    const historyDialog = find('[data-mc-history]');
    const historyBody = find('[data-mc-history-body]');
    const popup = find('[data-mc-popup]');
    const imageDialog = find('[data-mc-image-dialog]');
    const fullImage = find('[data-mc-full-image]');
    const form = editor.querySelector('form');
    const create = find('[data-mc-compose]');
    const search = find('[data-mc-search]');
    const people = find('[data-mc-people]');
    const submit = form.querySelector('[type=submit]');
    const selected = new Set();
    const pickedImages = [];
    let departments = [];
    let tab = 'unread';
    let revision = 0;
    let queue = [];
    let current = 0;
    let dismissed = false;
    let sending = false;
    let acknowledging = false;
    let toastTimer;
    let historyRequest;
    let historyUrl;

    function node(tag, value) {
        const el = document.createElement(tag);
        if (value !== undefined) el.textContent = value;
        return el;
    }

    async function request(url, data) {
        const options = {
            credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' },
            signal: AbortSignal.timeout(data instanceof FormData ? 120000 : 20000),
        };
        if (data !== undefined) {
            options.method = 'POST';
            options.headers['X-CSRF-TOKEN'] = root.dataset.csrf;
            if (data instanceof FormData) {
                options.body = data;
            } else {
                options.headers['Content-Type'] = 'application/json';
                options.body = JSON.stringify(data);
            }
        }
        const response = await fetch(url, options);
        const payload = await response.json().catch(() => null);
        if (!response.ok || !payload) throw new Error(Object.values(payload?.errors || {})[0]?.[0] || text.error);
        return payload;
    }

    function setPanel(open) {
        if (open) root.style.setProperty('--erp-message-bell-bottom', toggle.getBoundingClientRect().bottom + 'px');
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
    }

    function paintList(items) {
        list.replaceChildren();
        if (!items.length) {
            list.append(node('p', text.empty));
            return;
        }
        items.forEach(item => {
            const link = node('a');
            link.href = item.url;
            link.append(node('strong', item.title), node('small', [item.sender, item.date].filter(Boolean).join(' · ')));
            list.append(link);
        });
    }

    function thumbnail(url, name) {
        const link = node('a');
        link.className = 'erp-message-thumbnail';
        link.href = url;
        link.target = '_blank';
        link.rel = 'noopener';
        link.dataset.mcImageLink = '';
        link.setAttribute('aria-label', format('open_image', { name }));
        const image = node('img');
        image.src = url;
        image.alt = name;
        image.loading = 'lazy';
        link.append(image);
        return link;
    }

    document.addEventListener('click', event => {
        const link = event.target.closest('a[data-mc-image-link]');
        if (!link) return;
        event.preventDefault();
        fullImage.hidden = false;
        find('[data-mc-image-load-error]').hidden = true;
        fullImage.alt = link.querySelector('img').alt;
        fullImage.src = link.href;
        if (!imageDialog.open) imageDialog.showModal();
    });
    find('[data-mc-image-close]').addEventListener('click', () => imageDialog.close());
    imageDialog.addEventListener('close', () => fullImage.removeAttribute('src'));
    fullImage.addEventListener('error', () => {
        fullImage.hidden = true;
        find('[data-mc-image-load-error]').hidden = false;
    });

    function showPopup() {
        if (!queue.length || dismissed || document.hidden || editor.open) return;
        if (!popup.open && document.querySelector('dialog[open], .modal.in, .modal.show')) return;
        const item = queue[current];
        find('[data-mc-title]').textContent = item.title;
        find('[data-mc-meta]').textContent = [item.sender, item.date].filter(Boolean).join(' · ');
        find('[data-mc-content]').textContent = item.content || '';
        const images = find('[data-mc-popup-images]');
        if (images.dataset.messageId !== String(item.id)) {
            images.dataset.messageId = String(item.id);
            images.replaceChildren(...(item.images || []).map(image => thumbnail(image.url, image.name)));
        }
        find('[data-mc-position]').textContent = format('popup_position', { current: current + 1, total: queue.length });
        find('[data-mc-prev]').disabled = acknowledging || current === 0;
        find('[data-mc-next]').disabled = acknowledging || current === queue.length - 1;
        find('[data-mc-ack]').disabled = acknowledging;
        if (!popup.open) popup.showModal();
    }

    async function refresh() {
        const sequence = ++revision;
        try {
            const result = await request(root.dataset.feed + '?tab=' + encodeURIComponent(tab));
            if (sequence !== revision) return;
            badge.hidden = result.unread === 0;
            badge.textContent = result.unread > 99 ? '99+' : result.unread;
            toggle.setAttribute('aria-label', result.unread ? format('unread_count', { count: result.unread }) : text.open);
            create.hidden = !result.canSend;
            paintList(result.items);
            if (acknowledging) return;
            const selectedId = queue[current]?.id;
            queue = result.popups;
            const index = queue.findIndex(item => item.id === selectedId);
            current = index >= 0 ? index : 0;
            if (!queue.length && popup.open) popup.close();
            showPopup();
        } catch (_) {
            if (sequence === revision && !panel.hidden) list.replaceChildren(node('p', text.error));
        }
    }

    function dismiss() {
        dismissed = true;
        popup.close();
    }

    function move(step) {
        current += step;
        find('[data-mc-popup-error]').hidden = true;
        showPopup();
    }

    find('[data-mc-dismiss]').addEventListener('click', dismiss);
    popup.addEventListener('cancel', event => { event.preventDefault(); dismiss(); });
    find('[data-mc-prev]').addEventListener('click', () => move(-1));
    find('[data-mc-next]').addEventListener('click', () => move(1));
    find('[data-mc-ack]').addEventListener('click', async () => {
        if (acknowledging || !queue.length) return;
        const item = queue[current];
        const error = find('[data-mc-popup-error]');
        error.hidden = true;
        acknowledging = true;
        showPopup();
        try {
            await request(item.readUrl, item.messageIds ? { message_ids: item.messageIds } : {});
            queue = queue.filter(notice => notice.id !== item.id);
            current = Math.max(0, Math.min(current, queue.length - 1));
            if (!queue.length && popup.open) popup.close();
        } catch (failure) {
            error.textContent = failure.message;
            error.hidden = false;
        } finally {
            acknowledging = false;
            showPopup();
            refresh();
        }
    });

    toggle.addEventListener('click', event => {
        event.preventDefault();
        event.stopPropagation();
        const open = panel.hidden;
        setPanel(open);
        if (open) refresh();
    });
    function isHistoryUrl(url) {
        const center = new URL(root.dataset.center, location.href);
        return url.origin === center.origin && url.pathname === center.pathname;
    }

    function updateHistory(fragment, previousFilters) {
        const oldResults = historyBody.querySelector('[data-mc-history-results]');
        const nextResults = fragment.querySelector('[data-mc-history-results]');
        if (!oldResults || !nextResults) {
            historyBody.replaceChildren(fragment);
            historyBody.scrollTop = 0;
            return;
        }

        const oldTabs = historyBody.querySelectorAll('[data-mc-history-tabs] a');
        const nextTabs = fragment.querySelectorAll('[data-mc-history-tabs] a');
        oldTabs.forEach((link, index) => {
            const next = nextTabs[index];
            link.setAttribute('href', next.getAttribute('href'));
            link.className = next.className;
            if (next.hasAttribute('aria-current')) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });

        const form = historyBody.querySelector('[data-mc-history-filters]');
        const incoming = fragment.querySelector('[data-mc-history-filters]');
        const nextSource = incoming.elements.source;
        const source = form.elements.source;
        const sourceValue = source.value === previousFilters.source ? nextSource.value : source.value;
        source.replaceChildren(...nextSource.options);
        source.value = [...source.options].some(option => option.value === sourceValue) ? sourceValue : '';
        if (form.elements.keyword.value === previousFilters.keyword) form.elements.keyword.value = incoming.elements.keyword.value;
        form.elements.tab.value = incoming.elements.tab.value;
        form.elements.per_page.value = incoming.elements.per_page.value;
        form.querySelector('[data-mc-history-reset]').setAttribute('href', incoming.querySelector('[data-mc-history-reset]').getAttribute('href'));
        oldResults.replaceWith(nextResults);
    }

    async function loadHistory(url) {
        historyRequest?.abort();
        const controller = new AbortController();
        historyRequest = controller;
        setPanel(false);
        if (!historyDialog.open) historyDialog.showModal();
        historyBody.setAttribute('aria-busy', 'true');
        historyBody.querySelector('[data-mc-history-error]')?.remove();
        const filters = historyBody.querySelector('[data-mc-history-filters]');
        const previousFilters = { source: filters?.elements.source.value, keyword: filters?.elements.keyword.value };
        const loading = node('p', text.loading);
        loading.className = 'erp-message-history-loading';
        loading.role = 'status';
        const timer = setTimeout(() => {
            if (historyRequest === controller && !controller.signal.aborted) {
                (historyBody.querySelector('[data-mc-history-results]') || historyBody).append(loading);
            }
        }, historyBody.firstElementChild ? 180 : 0);
        try {
            const response = await fetch(url, {
                credentials: 'same-origin', cache: 'no-store',
                headers: { 'X-Message-Center': 'dialog' }, signal: controller.signal,
            });
            if (!response.ok) throw new Error(text.error);
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const fragment = page.querySelector('[data-mc-history-fragment]');
            if (!fragment) throw new Error(text.error);
            if (historyRequest === controller && historyDialog.open) {
                loading.remove();
                updateHistory(fragment, previousFilters);
                historyUrl = url;
            }
        } catch (_) {
            if (!controller.signal.aborted && historyDialog.open) {
                const retry = node('button', text.retry);
                retry.type = 'button';
                retry.className = 'flt-btn';
                retry.addEventListener('click', () => loadHistory(url));
                const alert = node('div');
                alert.className = 'erp-message-history-error';
                alert.dataset.mcHistoryError = '';
                alert.role = 'alert';
                alert.append(node('span', text.error), retry);
                (historyBody.querySelector('[data-mc-history-results]') || historyBody).append(alert);
            }
        } finally {
            clearTimeout(timer);
            loading.remove();
            if (historyRequest === controller) historyBody.setAttribute('aria-busy', 'false');
        }
    }

    function navigateHistory(event) {
        const link = event.target.closest('a[href]');
        if (!link || link.target === '_blank') return;
        const url = new URL(link.href);
        if (!isHistoryUrl(url)) return;
        event.preventDefault();
        event.stopPropagation();
        loadHistory(url);
    }

    panel.addEventListener('click', navigateHistory);
    historyBody.addEventListener('click', navigateHistory);
    historyBody.addEventListener('submit', async event => {
        const historyForm = event.target;
        event.preventDefault();
        const fields = new FormData(historyForm);
        if (historyForm.method === 'get') {
            const url = new URL(historyForm.action);
            url.search = new URLSearchParams(fields);
            loadHistory(url);
            return;
        }
        const button = historyForm.querySelector('[type="submit"]');
        const detailUrl = historyUrl;
        const detailRequest = historyRequest;
        if (button.disabled) return;
        if (historyForm.dataset.mcConfirm && !window.confirm(historyForm.dataset.mcConfirm)) return;
        button.disabled = true;
        historyForm.querySelector('[role="alert"]')?.remove();
        try {
            fields.delete('_token');
            await request(historyForm.action, Object.fromEntries(fields));
            refresh();
            if (historyDialog.open && historyRequest === detailRequest) loadHistory(detailUrl);
        } catch (error) {
            if (historyForm.isConnected) {
                const alert = node('p', error.message);
                alert.role = 'alert';
                historyForm.append(alert);
            }
        } finally {
            button.disabled = false;
        }
    });
    find('[data-mc-history-close]').addEventListener('click', () => historyDialog.close());
    historyDialog.addEventListener('close', () => {
        historyRequest?.abort();
        historyBody.replaceChildren();
        toggle.focus();
    });
    root.querySelectorAll('[data-mc-tab]').forEach(button => button.addEventListener('click', () => {
        tab = button.dataset.mcTab;
        root.querySelectorAll('[data-mc-tab]').forEach(other => other.setAttribute('aria-pressed', String(other === button)));
        find('[data-mc-all]').href = root.dataset.center + '?tab=' + encodeURIComponent(tab);
        list.replaceChildren(node('p', text.loading));
        refresh();
    }));
    document.addEventListener('click', event => { if (!root.contains(event.target)) setPanel(false); });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !panel.hidden) { setPanel(false); toggle.focus(); }
    });

    function updateSelection() {
        find('[data-mc-selected]').textContent = format('selected', { count: selected.size });
        submit.disabled = sending || !selected.size;
        find('[data-mc-send-label]').textContent = sending ? text.sending : text.send;
        find('[data-mc-send-spinner]').hidden = !sending;
        const chips = find('[data-mc-chips]');
        const members = new Map(departments.flatMap(group => group.members.map(person => [String(person.id), person])));
        chips.replaceChildren(...[...selected].map(id => {
            const name = members.get(id)?.name || members.get(id)?.username || id;
            const chip = node('li');
            const remove = node('button', '×');
            remove.type = 'button';
            remove.setAttribute('aria-label', format('remove_person', { name }));
            remove.addEventListener('click', () => {
                selected.delete(id);
                syncSelection();
                chips.querySelector('button')?.focus();
                if (!selected.size) search.focus();
            });
            chip.append(node('span', name), remove);
            return chip;
        }));
    }

    function syncSelection() {
        people.querySelectorAll('input[type=checkbox]').forEach(input => { input.checked = selected.has(input.value); });
        updateSelection();
    }

    function renderPeople() {
        const keyword = search.value.trim().toLocaleLowerCase();
        const available = new Set(departments.map(group => group.id));
        const byParent = new Map();
        departments.forEach(group => {
            const parent = available.has(group.parent) ? group.parent : null;
            if (!byParent.has(parent)) byParent.set(parent, []);
            byParent.get(parent).push(group);
        });
        const render = (group, ancestors) => {
            if (ancestors.has(group.id)) return null;
            const branch = new Set([...ancestors, group.id]);
            const childGroups = (byParent.get(group.id) || []).map(child => render(child, branch)).filter(Boolean);
            const matching = group.members.filter(person => [person.name, person.username].join(' ').toLocaleLowerCase().includes(keyword));
            if (!matching.length && !childGroups.length) return null;
            const section = node('details');
            section.open = Boolean(keyword);
            const summary = node('summary');
            const icon = node('i');
            icon.className = 'fa fa-folder-o';
            icon.setAttribute('aria-hidden', 'true');
            summary.append(icon, node('span', group.name));
            section.append(summary);
            matching.forEach(person => {
                const label = node('label');
                const checkbox = node('input');
                const id = String(person.id);
                checkbox.type = 'checkbox';
                checkbox.value = id;
                checkbox.checked = selected.has(id);
                const identity = node('span');
                identity.className = 'erp-message-person';
                identity.append(node('strong', person.name || person.username));
                if (person.name && person.username) identity.append(node('small', person.username));
                label.append(checkbox, identity);
                section.append(label);
            });
            section.append(...childGroups);
            return section;
        };
        const groups = (byParent.get(null) || []).map(group => render(group, new Set())).filter(Boolean);
        people.replaceChildren(...(groups.length ? groups : [node('p', text.no_people)]));
    }

    search.addEventListener('input', renderPeople);
    people.addEventListener('change', event => {
        const checkbox = event.target;
        if (!checkbox.matches('input[type=checkbox]')) return;
        if (checkbox.checked) selected.add(checkbox.value);
        else selected.delete(checkbox.value);
        syncSelection();
    });
    create.addEventListener('click', async () => {
        setPanel(false);
        find('[data-mc-error]').hidden = true;
        updateSelection();
        people.replaceChildren(node('p', text.loading));
        editor.showModal();
        try {
            departments = await request(root.dataset.recipients);
            renderPeople();
            updateSelection();
        } catch (failure) {
            people.replaceChildren(node('p', failure.message));
        }
    });
    root.querySelectorAll('[data-mc-cancel]').forEach(button => button.addEventListener('click', () => { if (!sending) editor.close(); }));
    editor.addEventListener('cancel', event => { if (sending) event.preventDefault(); });
    editor.addEventListener('close', showPopup);

    const fileInput = find('[data-mc-files]');
    const filePicker = find('[data-mc-image-pick]');
    const pickedList = find('[data-mc-picked-images]');
    const imageError = find('[data-mc-image-error]');

    function renderPickedImages() {
        pickedList.replaceChildren(...pickedImages.map((entry, index) => {
            const item = node('li');
            const remove = node('button', '×');
            remove.type = 'button';
            remove.className = 'erp-message-image-remove';
            remove.setAttribute('aria-label', format('remove_image', { name: entry.file.name }));
            remove.addEventListener('click', () => {
                URL.revokeObjectURL(entry.url);
                pickedImages.splice(index, 1);
                imageError.hidden = true;
                renderPickedImages();
                filePicker.focus();
            });
            item.append(thumbnail(entry.url, entry.file.name), remove);
            return item;
        }));
    }

    function addImages(files) {
        if (sending) return;
        let error = '';
        for (const file of files) {
            if (!/^image\/(jpeg|png|webp)$/.test(file.type) && (file.type || !/\.(jpe?g|png|webp)$/i.test(file.name))) {
                error = text.image_type;
            } else if (file.size > 5 * 1024 * 1024) {
                error = text.image_size;
            } else if (pickedImages.length === 6) {
                error = text.image_limit;
                break;
            } else {
                pickedImages.push({ file, url: URL.createObjectURL(file) });
            }
        }
        imageError.textContent = error;
        imageError.hidden = !error;
        renderPickedImages();
    }

    filePicker.addEventListener('click', () => { if (!sending) fileInput.click(); });
    fileInput.addEventListener('change', () => {
        addImages(fileInput.files);
        fileInput.value = '';
    });
    filePicker.addEventListener('dragover', event => {
        event.preventDefault();
        if (!sending) filePicker.classList.add('is-dragging');
    });
    filePicker.addEventListener('dragleave', () => filePicker.classList.remove('is-dragging'));
    filePicker.addEventListener('drop', event => {
        event.preventDefault();
        filePicker.classList.remove('is-dragging');
        addImages(event.dataTransfer.files);
    });
    editor.addEventListener('paste', event => {
        const images = [...(event.clipboardData?.files || [])].filter(file => file.type.startsWith('image/'));
        if (!images.length || sending) return;
        event.preventDefault();
        addImages(images);
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (sending || !selected.size) return;
        const fields = new FormData(form);
        const error = find('[data-mc-error]');
        error.hidden = true;
        if (!String(fields.get('content') || '').trim() && !pickedImages.length) {
            error.textContent = text.content_or_images;
            error.hidden = false;
            form.elements.content.focus();
            return;
        }
        selected.forEach(id => fields.append('recipient_ids[]', id));
        pickedImages.forEach(({ file }) => fields.append('images[]', file));
        sending = true;
        updateSelection();
        try {
            const result = await request(root.dataset.send, fields);
            form.reset();
            selected.clear();
            pickedImages.splice(0).forEach(({ url }) => URL.revokeObjectURL(url));
            imageError.hidden = true;
            renderPickedImages();
            editor.close();
            const feedback = find('[data-mc-feedback]');
            feedback.textContent = result.message;
            feedback.hidden = false;
            clearTimeout(toastTimer);
            toastTimer = setTimeout(() => { feedback.hidden = true; }, 5000);
            refresh();
        } catch (failure) {
            error.textContent = failure.message;
            error.hidden = false;
        } finally {
            sending = false;
            updateSelection();
        }
    });

    function enterPage() {
        dismissed = false;
        current = 0;
        refresh();
    }
    if (window.jQuery) window.jQuery(document).on('pjax:end.messageCenter', enterPage);
    window.addEventListener('pageshow', event => { if (event.persisted) enterPage(); });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    document.addEventListener('erp:message-read', refresh);
    setInterval(() => { if (!document.hidden) refresh(); }, 60000);
    refresh();
})();
