(() => {
    'use strict';
    const t = window.StoreReviewLabels, op = window.StoreReviewFields;
    const el = (tag, value, cls) => {
        const item = document.createElement(tag);
        if (value != null) item.textContent = value;
        if (cls) item.className = cls;
        return item;
    };
    function button(label, cls = 'default') {
        const b = el('button', label, 'btn btn-sm btn-' + cls);
        b.type = 'button';
        return b;
    }
    function initialize(form) {
        window.ErpAssistantFilterMultiselect.initialize(form, {
            dynamic: true,
            renderOption(select, option, label) {
                label.querySelector('input').removeAttribute('name');
                return option.value ? label : document.createDocumentFragment();
            },
        });
        form.querySelectorAll('[data-batch-field]').forEach(group => {
            const select = group.querySelector('select');
            const field = group.querySelector('[name^="values["]');
            const picker = select?.nextElementSibling;
            const clear = group.querySelector('.review-clear input');
            if (clear) clear.onchange = () => {
                field.disabled = clear.checked;
                if (picker) {
                    picker.inert = clear.checked;
                    picker.open = false;
                }
            };
            if (!picker) return;
            const search = picker.querySelector('input[type=search]');
            search.onkeydown = e => { if (e.key === 'Enter') e.preventDefault(); };
            const area = form.closest('.modal-body');
            const position = () => {
                const bounds = area.getBoundingClientRect();
                const box = picker.querySelector('summary').getBoundingClientRect();
                const above = box.top - bounds.top - 10;
                const below = bounds.bottom - box.bottom - 10;
                const up = below < 270 && above > below;
                picker.classList.toggle('review-up', up);
                picker.style.setProperty('--picker-space', Math.max(0, up ? above : below) + 'px');
                picker.classList.add('review-ready');
            };
            const resize = new ResizeObserver(() => {
                if (picker.open && picker.isConnected) position();
                else resize.disconnect();
            });
            picker.addEventListener('toggle', () => {
                if (picker.open) {
                    position();
                    resize.observe(area);
                } else {
                    resize.disconnect();
                    picker.classList.remove('review-ready');
                }
            });
            if (!select.dataset.addChoice) return;
            const add = button(select.dataset.addChoice, 'primary');
            picker.querySelector('.flt-picker-actions').append(add);
            add.onclick = async () => {
                const config = window.ErpAssistantDomainStoreQuickOptionConfig;
                const value = search.value.trim();
                if (!value || add.disabled) return;
                const existing = Array.from(select.options).find(o => o.value === value || o.text === value);
                const submit = form.closest('.modal').querySelector('[data-batch-editor-save]');
                add.disabled = submit.disabled = true;
                try {
                    let option = existing;
                    if (!option) {
                        const result = await post(config.url, new URLSearchParams({
                            _token: form.elements._token.value, field: group.dataset.batchField, value,
                        }));
                        const saved = result.option?.value || value;
                        option = new Option(saved, saved);
                        select.add(option);
                    }
                    option.selected = true;
                    search.value = '';
                    select.dispatchEvent(new Event('change', {bubbles:true}));
                    picker.open = false;
                } catch (error) { window.alert(error.message); }
                finally { add.disabled = submit.disabled = false; }
            };
        });
    }
    async function post(url, data) {
        const response = await fetch(url, {method:'POST', headers:{Accept:'application/json'}, body:data});
        const result = await response.json().catch(() => null);
        if (!response.ok || !result) {
            const error = new Error(Object.values(result?.errors || {}).flat()[0] || result?.message || t.error);
            error.response = result;
            throw error;
        }
        return result;
    }
    function render(panel, result) {
        const rows = result.rows;
        const failed = rows.filter(r => r.error).length;
        const changed = rows.filter(r => !r.error && r.changes.length).length;
        const bar = el('div', null, 'sr-summary');
        bar.append(el('strong', t.summary));
        for (const [key,count] of [['total',rows.length],['dirty',changed],['skipped',rows.length-changed-failed],['invalid',failed]]) {
            bar.append(el('span', t[key] + ' ' + count, key));
        }
        if (result.time && rows.some(r => r.timeline)) bar.append(el('span',t.apply + '  ' + result.time));
        const filter = el('select', null, 'form-control input-sm');
        filter.setAttribute('aria-label', t.results);
        for (const key of ['all','dirty','invalid']) filter.add(new Option(t[key],key));
        bar.append(filter);
        const scroll = el('div', null, 'sr-scroll');
        const table = el('table', null, 'sr-table');
        const header = table.createTHead().insertRow();
        [t.owner,op.field,op.prior,op.after,t.timeline,t.results].forEach(x=>header.append(el('th',x)));
        for (const r of rows) {
            const group = table.createTBody();
            group.className = r.error ? 'invalid' : r.changes.length ? 'dirty' : 'skipped';
            const list = r.changes.length ? r.changes : [{}];
            list.forEach((change,i) => {
                const tr = group.insertRow();
                const span = value => {
                    const td = tr.insertCell();
                    td.rowSpan = list.length;
                    td.textContent = value;
                    return td;
                };
                if (!i) span(r.shop + '\n' + r.domain);
                tr.append(el('td',change.label || '—'),el('td',change.before || '—','sr-before'),el('td',change.after || '—','sr-after'));
                if (!i) {
                    const effect = span(r.timeline ? t.yes : t.no);
                    if (r.orders != null) effect.append(el('strong','\n' + t.order.replace(':count',r.orders)));
                    span(r.error || (r.changes.length ? t.ok : t.skipped));
                }
            });
        }
        const empty = el('p', t.empty, 'text-muted');
        empty.hidden = true;
        filter.onchange = () => {
            for (const group of table.tBodies) group.hidden = filter.value !== 'all' && group.className !== filter.value;
            empty.hidden = !!table.querySelector('tbody:not([hidden])');
        };
        scroll.append(table,empty);
        const footer = el('div',null,'sr-actions');
        const back = button(t.back), save = button(t.commit,'primary'), message = el('span',null,'text-danger');
        save.disabled = !!failed || !changed || !result.confirmation;
        if (!changed && !failed) message.textContent = t.no_changes;
        footer.append(message,back,save);
        panel.append(bar,scroll,footer);
        return {back, save, message};
    }
    async function preview(form, done, fail, busy) {
        const modal = form.closest('.modal'), content = modal.querySelector('.modal-content');
        if (content.querySelector('.sr-review') || form.dataset.reviewBusy) return;
        const data = new FormData(form);
        data.set('review','preview');
        const lock = flag => {
            if (flag) form.dataset.reviewBusy = '1';
            else delete form.dataset.reviewBusy;
            content.querySelector('.modal-body').inert = flag;
            busy(flag);
        };
        const panel = el('section',null,'sr-review');
        function back() {
            panel.remove();
            modal.classList.remove('show-review');
            $(modal).off('hidden.bs.modal.storeReview',back);
        }
        const {jQuery:$} = window;
        lock(true);
        try {
            const result = await post(form.action,data);
            if (!Array.isArray(result.rows)) throw new Error(t.error);
            const ui = render(panel,result);
            content.append(panel);
            modal.classList.add('show-review');
            $(modal).on('hidden.bs.modal.storeReview',back);
            ui.back.onclick = back;
            ui.save.onclick = async () => {
                if (ui.save.disabled) return;
                ui.back.disabled = ui.save.disabled = true;
                lock(true);
                data.set('review','commit');
                data.set('confirmation',result.confirmation);
                try {
                    const response = await post(form.action,data);
                    if (response.updated_count == null) throw new Error(t.error);
                    back();
                    done(response);
                } catch (error) {
                    ui.message.textContent = error.message;
                    ui.back.disabled = false;
                } finally { lock(false); }
            };
        } catch (error) { fail(error); }
        finally { lock(false); }
    }
    window.StoreBatchReview = {initialize,preview};
    const owner = document.getElementById('assistant-batch-owner-form');
    if (owner) {
        const modal = window.jQuery(owner.closest('.modal'));
        modal.on('show.bs.modal', () => owner.querySelector('.sr-error')?.remove());
        modal.on('hide.bs.modal', e => { if (owner.dataset.reviewBusy) e.preventDefault(); });
        owner.addEventListener('submit', event => {
            const blocked = event.defaultPrevented;
            event.preventDefault();
            if (blocked) return;
            owner.querySelector('.sr-error')?.remove();
            preview(owner, () => location.reload(), error => {
                const message = el('div',error.message,'alert alert-danger sr-error');
                owner.querySelector('.modal-body').prepend(message);
                message.scrollIntoView({block:'nearest'});
            }, flag => owner.querySelector('[data-owner-submit]').disabled = flag);
        });
    }
    function filterLogs(root) {
        const [type,field,actor] = Array.from(root.querySelectorAll('.sr-filters input,.sr-filters select'),x=>x.value.trim().toLowerCase());
        let count = 0;
        for (const card of root.querySelectorAll('[data-log-type]')) {
            card.hidden = !!((type && type !== card.dataset.logType) ||
                !card.dataset.fields.toLowerCase().includes(field) || !card.dataset.actor.toLowerCase().includes(actor));
            if (!card.hidden) count++;
        }
        root.querySelector('.sr-empty').hidden = count > 0;
    }
    document.addEventListener('input', e => {
        if (e.target.closest('.sr-filters')) filterLogs(e.target.closest('.sr-logs'));
    });
    document.addEventListener('click', e => {
        const action = e.target.closest('[data-expand-logs]');
        if (!action) return;
        action.closest('.sr-logs').querySelectorAll('article:not([hidden]) details').forEach(d=>d.open = action.dataset.expandLogs === '1');
    });
})();