(() => {
    'use strict';

    const dialog = document.querySelector('[data-work-orders-base]');
    const trigger = document.querySelector('[data-work-orders-open]');
    if (!dialog || !trigger) return;

    const find = selector => dialog.querySelector(selector);
    const strings = JSON.parse(find('[data-wo-text]').textContent);
    const base = dialog.dataset.workOrdersBase;
    const badge = trigger.querySelector('[data-wo-badge]');
    const list = find('[data-wo-list]');
    const detail = find('[data-wo-detail]');
    const notice = find('[data-wo-notice]');
    const previous = find('[data-wo-prev]');
    const next = find('[data-wo-next]');
    const dateFormat = new Intl.DateTimeFormat(document.documentElement.lang || 'zh-CN', {
        timeZone: 'Asia/Shanghai', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit',
    });
    let selected = null;
    let page = 1;
    let pages = 1;
    let keyword = '';
    let items = [];
    let current = null;
    let mode = 'detail';
    let listVersion = 0;
    let detailVersion = 0;
    const historyPageSize = 20;
    let historyLimit = historyPageSize;
    let mutating = false;
    let dirty = false;

    function element(tag, className, message) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (message !== undefined) node.textContent = message;
        return node;
    }

    function button(text, perform, primary = false) {
        const node = element('button', 'erp-wo-button' + (primary ? ' erp-wo-primary' : ''), text);
        node.type = 'button';
        node.addEventListener('click', perform);
        return node;
    }

    function format(key, values) {
        return strings[key].replace(/:([a-z]+)/g, (match, name) => values[name] ?? match);
    }

    function date(value) {
        if (value === null || value === undefined) return '';
        const parsed = new Date(value);
        return Number.isNaN(parsed.getTime()) ? '' : dateFormat.format(parsed);
    }

    function say(message, error = false) {
        notice.textContent = message || '';
        notice.hidden = !message;
        notice.classList.toggle('is-error', error);
    }

    async function request(path, options = {}) {
        const headers = { Accept: 'application/json' };
        if (options.method === 'POST') {
            headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]')?.content || '';
        }
        let response;
        try {
            response = await fetch(base + path, {
                ...options, headers, credentials: 'same-origin', cache: 'no-store', signal: AbortSignal.timeout(20000),
            });
        } catch (_) {
            throw new Error(strings.errors.connection);
        }
        const data = await response.json().catch(() => null);
        if (!response.ok || !data) {
            const field = Object.values(data?.errors || {})[0]?.[0];
            throw new Error(field || data?.message || strings.errors.internal);
        }
        return data;
    }

    async function refreshBadge() {
        try {
            const { count } = await request('/badge');
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.hidden = count === 0;
            trigger.setAttribute('aria-label', count ? trigger.title + ' · ' + format('badge', { count }) : trigger.title);
        } catch (_) {
            // A background refresh leaves the last observed count visible.
        }
    }

    function status(ticket) {
        const key = ticket.status || ticket.deliveryState;
        const chip = element('span', 'erp-wo-status', strings.statuses[key] || strings.delivery_states[key] || '');
        chip.dataset.status = key || '';
        chip.hidden = !chip.textContent;
        return chip;
    }

    function classification(ticket) {
        const tags = element('div', 'erp-wo-classification');
        if (strings.priorities[ticket.priority]) {
            const chip = element('span', 'erp-wo-status', strings.fields.priority + ' · ' + strings.priorities[ticket.priority]);
            chip.dataset.priority = ticket.priority;
            tags.append(chip);
        }
        if (strings.ticket_types[ticket.ticketType]) {
            tags.append(element('span', 'erp-wo-status', strings.ticket_types[ticket.ticketType]));
        }
        tags.hidden = !tags.childElementCount;
        return tags;
    }

    function drawList() {
        list.replaceChildren();
        if (!items.length) list.append(element('p', 'erp-wo-empty', strings.empty));
        for (const ticket of items) {
            const row = element('button', 'erp-wo-row');
            row.type = 'button';
            row.setAttribute('aria-pressed', String(ticket.id === selected && mode === 'detail'));
            row.append(element('strong', '', ticket.title), status(ticket));
            const requester = ticket.requesterName ? strings.requester + ' ' + ticket.requesterName : null;
            row.append(element('small', '', [requester, ticket.number, date(ticket.requestedAt)].filter(Boolean).join(' · ')));
            row.append(classification(ticket));
            row.addEventListener('click', () => select(ticket.id));
            list.append(row);
        }
        previous.disabled = page <= 1;
        next.disabled = page >= pages;
        find('[data-wo-page]').textContent = format('page', { page, pages });
    }

    async function loadList(refresh = false, quiet = false) {
        const reading = ++listVersion;
        try {
            const query = new URLSearchParams({ page, keyword, refresh: refresh ? '1' : '0' });
            const data = await request('?' + query);
            if (reading !== listVersion) return;
            if (page > data.pages) {
                page = data.pages;
                return loadList(refresh, quiet);
            }
            items = data.items;
            pages = data.pages;
            drawList();
            if (data.unavailable) say(strings.list_unavailable, true);
            if (!selected && mode === 'detail' && items.length) select(items[0].id);
        } catch (error) {
            if (reading === listVersion && !quiet) say(error.message, true);
        }
    }

    function canSwitch() {
        return !mutating && (!dirty || window.confirm(strings.discard));
    }

    function select(id) {
        if (!canSwitch()) return;
        selected = id;
        mode = 'detail';
        current = null;
        historyLimit = historyPageSize;
        dirty = false;
        drawList();
        detail.replaceChildren(element('p', 'erp-wo-empty', strings.loading));
        detail.scrollTop = 0;
        loadDetail();
    }

    function duration(minutes) {
        const days = Math.floor(minutes / 1440);
        const hours = Math.floor(minutes % 1440 / 60);
        const rest = minutes % 60;
        return [
            days && format('days', { count: days }),
            hours && format('hours', { count: hours }),
            (rest || !minutes) && format('minutes', { count: rest }),
        ].filter(Boolean).join(' ');
    }

    function renderDetail() {
        if (!current) {
            detail.replaceChildren(element('p', 'erp-wo-empty', strings.start));
            return;
        }
        const { ticket, deliveries } = current;
        const card = element('article', 'erp-wo-card erp-wo-summary');
        const heading = element('div', 'erp-wo-summary-heading');
        heading.append(element('h3', '', ticket.title), status(ticket));
        const meta = element('div', 'erp-wo-meta');
        if (ticket.number) meta.append(element('span', '', ticket.number));
        meta.append(element('span', '', date(ticket.requestedAt)));
        const parties = element('p', 'erp-wo-meta');
        parties.append(element('span', '', strings.requester + ' · ' + ticket.requesterName));
        if (ticket.estimatedMinutes != null) {
            parties.append(element('strong', 'erp-wo-estimate', strings.estimate + ' · ' + duration(ticket.estimatedMinutes)));
        }
        if (ticket.dueAt) parties.append(element('span', '', strings.due + ' · ' + date(ticket.dueAt)));
        card.append(heading, meta, parties, classification(ticket), element('p', 'erp-wo-copy', ticket.description));
        const blocks = [card];
        for (const delivery of deliveries) {
            const deliveryCard = element('div', 'erp-wo-card erp-wo-delivery');
            deliveryCard.append(element('strong', '', strings.delivery_kind[delivery.kind]));
            const state = element('span', 'erp-wo-status', strings.delivery_states[delivery.state]);
            state.dataset.status = delivery.state;
            deliveryCard.append(state);
            if (delivery.error) deliveryCard.append(element('span', 'erp-wo-meta', delivery.error));
            if (delivery.canRetry) deliveryCard.append(button(strings.retry, () => retry(delivery.id)));
            blocks.push(deliveryCard);
        }
        const toolbar = element('div', 'erp-wo-timeline-heading');
        toolbar.append(element('h4', '', strings.timeline));
        if (current.canReview) {
            const actions = element('div', 'erp-wo-form-actions');
            actions.append(button(strings.return, () => review('returned')), button(strings.approve, () => review('approved'), true));
            toolbar.append(actions);
        }
        blocks.push(toolbar);
        if (current.items.length) {
            const timeline = element('ol', 'erp-wo-timeline');
            for (const item of current.items.slice(0, historyLimit)) timeline.append(historyItem(item));
            blocks.push(timeline);
        } else {
            blocks.push(element('p', 'erp-wo-empty', current.error || strings.history_empty));
        }
        if (current.items.length > historyLimit) {
            blocks.push(button(strings.load_more, () => {
                historyLimit += historyPageSize;
                renderDetail();
            }));
        }
        detail.replaceChildren(...blocks);
    }

    function historyItem(item) {
        const card = element('li', 'erp-wo-card');
        card.append(element('h4', '', strings.events[item.kind] || strings.timeline));
        const meta = [item.actorName, date(item.occurredAt)];
        if (item.estimatedMinutes != null) meta.push(duration(item.estimatedMinutes));
        if (item.reasonType && strings.reason_types[item.reasonType]) meta.push(strings.reason_types[item.reasonType]);
        card.append(element('div', 'erp-wo-meta', meta.filter(Boolean).join(' · ')));
        if (item.text && !(item.kind === 'created' && item.text === current.ticket.description)) {
            card.append(element('p', 'erp-wo-copy', item.text));
        }
        if (item.attachments?.length) {
            const links = element('div', 'erp-wo-attachments');
            for (const attachment of item.attachments) {
                const link = element('a', 'erp-wo-attachment');
                link.href = base + '/' + selected + '/events/' + item.id + '/attachments/' + encodeURIComponent(attachment.id);
                link.target = '_blank';
                link.rel = 'noopener';
                link.title = format('view_image', { name: attachment.name });
                const thumbnail = element('img');
                thumbnail.alt = attachment.name;
                thumbnail.loading = 'lazy';
                thumbnail.decoding = 'async';
                const filename = element('span', '', attachment.name);
                filename.hidden = true;
                thumbnail.addEventListener('error', () => {
                    thumbnail.hidden = true;
                    filename.hidden = false;
                }, { once: true });
                link.append(thumbnail, filename);
                thumbnail.src = link.href;
                links.append(link);
            }
            card.append(links);
        }
        return card;
    }

    async function loadDetail() {
        if (!selected || mode !== 'detail') return;
        const reading = ++detailVersion;
        const id = selected;
        try {
            const data = await request('/' + id);
            if (reading !== detailVersion || mode !== 'detail' || id !== selected) return;
            current = data;
            renderDetail();
        } catch (error) {
            if (reading === detailVersion && mode === 'detail') {
                if (!current) detail.replaceChildren(element('p', 'erp-wo-empty', error.message));
                say(error.message, true);
            }
        }
    }

    function makeId() {
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
    }

    function bindForm(form, path, extra, message) {
        const submit = form.querySelector('[type=submit]');
        form.addEventListener('input', () => { dirty = true; });
        form.querySelector('[data-wo-cancel]').addEventListener('click', () => {
            if (!canSwitch()) return;
            mode = 'detail';
            dirty = false;
            drawList();
            renderDetail();
            loadDetail();
        });
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (mutating) return;
            const data = new FormData(form);
            const files = data.getAll('attachments[]').filter(file => file.name);
            if (files.length > 6) return say(strings.validation.file_count, true);
            if (files.some(file => file.size > 5 * 1024 * 1024)) return say(strings.validation.file_size, true);
            if (files.some(file => !['image/png', 'image/jpeg', 'image/webp'].includes(file.type))) return say(strings.validation.file_type, true);
            data.delete('attachments[]');
            files.forEach(file => data.append('attachments[]', file));
            Object.entries(extra).forEach(([name, value]) => data.set(name, value));
            mutating = true;
            submit.disabled = true;
            const original = submit.textContent;
            submit.textContent = strings.submitting;
            try {
                const result = await request(path, { method: 'POST', body: data });
                dirty = false;
                mutating = false;
                if (mode === 'create') {
                    page = 1;
                    keyword = '';
                    find('[data-wo-search]').elements.keyword.value = '';
                }
                select(result.id);
                say(message);
                loadList();
                refreshBadge();
            } catch (error) {
                say(error.message, true);
            } finally {
                mutating = false;
                submit.disabled = false;
                submit.textContent = original;
            }
        });
    }

    function create() {
        if (!canSwitch()) return;
        mode = 'create';
        dirty = false;
        say('');
        drawList();
        const form = find('[data-wo-create-form]').content.firstElementChild.cloneNode(true);
        detail.replaceChildren(form);
        bindForm(form, '', { request_id: makeId() }, strings.queued);
        form.elements.title.focus();
    }

    function review(decision) {
        if (!current?.canReview || !canSwitch()) return;
        const form = find('[data-wo-review-form]').content.firstElementChild.cloneNode(true);
        const returned = decision === 'returned';
        form.querySelector('[data-wo-return-fields]').hidden = !returned;
        form.elements.reason.required = returned;
        form.querySelector('[data-wo-review-title]').textContent = returned ? strings.return : strings.approve;
        form.querySelector('[data-wo-review-submit]').textContent = returned ? strings.return : strings.approve;
        mode = 'review';
        dirty = false;
        say('');
        detail.replaceChildren(form);
        bindForm(form, '/' + selected + '/reviews', { decision, submission_id: current.submissionId }, strings.review_queued);
        (returned ? form.elements.reason : form.querySelector('[data-wo-review-submit]')).focus();
    }

    async function retry(eventId) {
        if (mutating) return;
        mutating = true;
        try {
            await request('/' + selected + '/deliveries/' + eventId + '/retry', { method: 'POST' });
            say(strings.retry_queued);
            loadList();
            loadDetail();
        } catch (error) {
            say(error.message, true);
        } finally {
            mutating = false;
        }
    }

    trigger.addEventListener('click', event => {
        event.preventDefault();
        if (dialog.open) return;
        dialog.showModal();
        loadList(true);
        loadDetail();
        refreshBadge();
    });
    find('[data-wo-close]').addEventListener('click', () => dialog.close());
    find('[data-wo-refresh]').addEventListener('click', () => {
        say('');
        loadList(true);
        loadDetail();
        refreshBadge();
    });
    find('[data-wo-create]').addEventListener('click', create);
    find('[data-wo-search]').addEventListener('submit', event => {
        event.preventDefault();
        keyword = event.currentTarget.elements.keyword.value.trim();
        page = 1;
        loadList(true);
    });
    previous.addEventListener('click', () => { if (page > 1) { page--; loadList(true); } });
    next.addEventListener('click', () => { if (page < pages) { page++; loadList(true); } });
    refreshBadge();
    window.setInterval(() => {
        if (document.hidden) return;
        refreshBadge();
        if (dialog.open) {
            loadList(false, true);
            if (current?.deliveries?.some(delivery => ['pending', 'sending'].includes(delivery.state))) loadDetail();
        }
    }, 30000);
})();
