// Page-local record actions. No persistence or external services.
window.initializeStoreRecords = function (context) {
    'use strict';
    const {root, rows, create, settings, refresh, notify, operations, assignment, syncPicker, selects} = context;
    const {writeValue, display} = operations;
    const {paintOwner, paintAccess, reserveOwner, ownerLabel, deptName} = assignment;
    const modal = root.querySelector('[data-records]');
    const {copy:t, inactive, actions, labels, timeline, cancel, close, none} = JSON.parse(modal.dataset.records);
    const content = modal.querySelector('.flt-dialog-content');
    const footer = modal.querySelector('footer');
    const dismiss = modal.querySelector('.flt-icon-close');
    const fmt = (key, data) => t[key].replace(/:(\w+)/g, (_, key) => data[key]);
    const now = () => new Date(Date.now()+28800000).toISOString().slice(0,19);
    const time = at => at.replace('T',' ');
    const label = key => actions[key] || t[key];
    const node = (tag, value, cls) => {
        const el = document.createElement(tag);
        if (value != null) el.textContent = value;
        if (cls) el.className = cls;
        return el;
    };
    function button(name, handler, cls='') {
        const el = node('button',name,'flt-btn '+cls);
        el.type = 'button';
        el.onclick = handler;
        return el;
    }
    function input(type,title) {
        const el = node('input');
        el.type = type;
        el.setAttribute('aria-label',title);
        el.placeholder = title;
        return el;
    }
    function field(name,control) {
        const wrap = node('label',name,'rec-field');
        wrap.append(control);
        return wrap;
    }
    function facts(entries) {
        const list = node('dl',null,'rec-facts');
        for (const [name,value] of entries) list.append(node('dt',name),node('dd',value || none));
        return list;
    }
    function grid(headers,data,cls='') {
        const wrap = node('div',null,'v2-grid '+cls);
        if (!data.length) {
            wrap.append(node('p',t.empty));
            return wrap;
        }
        const table = node('table'), head = table.createTHead().insertRow(), body = table.createTBody();
        headers.forEach(title => head.append(node('th',title)));
        for (const values of data) {
            const row = body.insertRow();
            values.forEach(value => row.append(node('td',value || none)));
        }
        wrap.append(table);
        return wrap;
    }
    const comparison = changes => grid([t.field,t.before,t.after],changes,'rec-diff');
    function tabs(items,onSelect) {
        const wrap = node('div',null,'rec-tabs');
        items.forEach(([key,name],i) => {
            const tab = button(name,()=>{
                for (const child of wrap.children) child.setAttribute('aria-pressed',String(child === tab));
                onSelect(key);
            });
            tab.setAttribute('aria-pressed',String(!i));
            wrap.append(tab);
        });
        return wrap;
    }
    const exit = () => modal.close();
    dismiss.onclick = exit;
    function open(title,small=false) {
        modal.classList.toggle('rec-small',small);
        modal.querySelector('h3').textContent = title;
        content.replaceChildren(node('p',t.demo,'v2-notice'));
        footer.replaceChildren(button(cancel,exit));
        if (!modal.open) modal.showModal();
        modal.scrollTop = 0;
    }
    const current = item => item.history.at(-1);
    const same = (a,b) => JSON.stringify(a ?? '') === JSON.stringify(b ?? '');
    const diff = (key,a,b) => [labels[key],display(key,a),display(key,b)];
    const log = (item,action,changes,at=now(),actor=t.actor) => {
        item.logs.unshift({action,changes,at,actor});
    };
    const snapshot = item => {
        item.before = {...item.store};
        item.previousHistory = item.history.slice();
    };
    const reminders = root.querySelector('[data-renewal]');
    const renewal = JSON.parse(reminders.dataset.renewal);
    const renewalDays = Number(reminders.dataset.renewalDays);
    const urgency = days => days <= 7 ? 'urgent' : days <= 15 ? 'near' : 'upcoming';
    const remaining = days => days === 0 ? renewal.today
        : (days === 1 ? renewal.day : renewal.days).replace(':days',days);

    function renewalOwner(item) {
        const entry = current(item);
        if (!['left','unset'].includes(entry.state)) return node('td',ownerLabel(entry));
        const cell = node('td',entry.state === 'left' ? renewal.reassign : renewal.unset,'renewal-owner');
        const previous = item.history.filter(old => old.state === 'assigned').at(-1)?.name || item.store.user_name;
        if (previous) cell.append(node('small',renewal.previous.replace(':name',()=>previous)));
        return cell;
    }

    function renderRenewals() {
        // Both the list filter and the reminder use Shanghai calendar days.
        const today = Date.parse(now().slice(0,10)) / 86400000;
        const due = [];
        for (const item of rows) {
            item.daysLeft = Date.parse(item.store.domain_expires_at) / 86400000 - today;
            item.due = !item.exemption && item.daysLeft >= 0 && item.daysLeft <= renewalDays;
            paintExpiry(item);
            if (item.due && settings.visible(item)) due.push(item);
        }
        due.sort((a,b)=>a.daysLeft-b.daysLeft || a.store.domain.localeCompare(b.store.domain));
        reminders.hidden = !due.length;
        if (reminders.hidden) reminders.open = false;
        reminders.querySelector('[data-renewal-count]').textContent = renewal.summary.replace(':count',due.length);
        const canExempt = settings.can('no_renewal');
        reminders.querySelector('[data-renewal-action]').hidden = !canExempt;
        reminders.querySelector('tbody').replaceChildren(...due.map(item=>{
            const row = node('tr');
            const {shop_name,domain,domain_expires_at} = item.store;
            const days = node('td');
            days.append(node('span',remaining(item.daysLeft),'renewal-days '+urgency(item.daysLeft)));
            row.append(node('td',shop_name),node('td',domain || none),node('td',domain_expires_at),days,renewalOwner(item));
            if (canExempt) {
                const action = node('td');
                action.append(button(actions.no_renewal,()=>confirmAction(item,false),'renewal-action'));
                row.append(action);
            }
            return row;
        }));
    }

    function paintExpiry(item) {
        const cell = item.group.querySelector('[data-column="domain_expires_at"]');
        const btn = item.group.querySelector('[data-tone="no_renewal"]');
        cell.textContent = item.store.domain_expires_at || none;
        btn.dataset.hasExpiry = String(!!item.store.domain_expires_at || !!item.exemption);
        btn.textContent = item.exemption ? t.restore : actions.no_renewal;
        if (item.exemption) {
            const badge = node('span',actions.no_renewal,'rec-badge');
            badge.title = [item.exemption.reason,item.exemption.actor,time(item.exemption.at)].filter(Boolean).join(' · ');
            cell.append(badge);
        } else if (item.due) {
            const badge = node('span',renewal.soon,'rec-badge renewal-days '+urgency(item.daysLeft));
            badge.title = remaining(item.daysLeft);
            cell.append(badge);
        }
    }
    function historyChanges(list,entry) {
        const prev = list.filter(old => old.at < entry.at).at(-1);
        return [
            [timeline.owner,prev && ownerLabel(prev),ownerLabel(entry)],
            [timeline.dept,prev && deptName(prev.department),deptName(entry.department)],
            [labels.team,prev?.team,entry.team],
            [labels.region,prev?.region,entry.region],
            [t.effective,prev && time(prev.at),time(entry.at)],
        ].filter(([,a,b]) => a !== b);
    }
    const copyKeys = new Set(['shop_name','domain','email','shop_login_url','credit_card','wallet','paypal','other_payment','payment_card']);
    const historyKeys = new Set(['domain','team','project','credit_card','wallet','paypal','other_payment']);
    const interactiveKeys = new Set([...copyKeys,...historyKeys]);

    async function copyField(key,value) {
        try {
            if (navigator.clipboard?.writeText) {
                await navigator.clipboard.writeText(value);
            } else {
                // Local HTTP previews may not expose the Clipboard API.
                const temp = node('textarea');
                temp.value = value;
                temp.style.cssText = 'position:fixed;top:0;left:-9999px';
                const focused = document.activeElement;
                document.body.append(temp);
                try {
                    temp.select();
                    if (!document.execCommand('copy')) throw new Error();
                } finally {
                    temp.remove();
                    focused?.focus({preventScroll:true});
                }
            }
            notify(fmt('copied',{field:labels[key]}));
        } catch {
            notify(t.copyFailed,true);
        }
    }

    function fieldChanges(item,key) {
        return item.logs.flatMap(record => record.changes
            .filter(([name])=>name === labels[key])
            .map(([,before,after])=>[time(record.at),record.actor,label(record.action),before,after]));
    }

    function showField(item,key) {
        open(fmt('fieldHistory',{field:labels[key]})+' · '+item.store.shop_name);
        content.append(facts([[t.currentValue,display(key,item.store[key])]]),
            grid([t.changedAt,t.by,actions.logs,t.before,t.after],fieldChanges(item,key),'field-changes'));
        footer.replaceChildren(button(close,exit));
    }

    function paintFields(item) {
        for (const key of interactiveKeys) {
            const cell = item.group.querySelector('[data-column="'+key+'"]');
            const value = display(key,item.store[key]);
            const wrap = node('span',null,'v2-cell-tools');
            const canCopy = value && copyKeys.has(key);
            const text = canCopy ? button(value,()=>copyField(key,value),'v2-copy') : node('span',value || none);
            text.title = canCopy ? fmt('copyField',{field:labels[key]})+' · '+value : value || none;
            wrap.append(text);
            if (historyKeys.has(key)) {
                const history = button('',()=>showField(item,key),'v2-history');
                const title = fmt('fieldHistory',{field:labels[key]});
                const latest = fieldChanges(item,key)[0];
                history.setAttribute('aria-label',title);
                history.title = title+' · '+(latest ? fmt('priorValue',{value:latest[3] || none}) : t.empty);
                const icon = node('i',null,'fa fa-history');
                icon.setAttribute('aria-hidden','true');
                history.append(icon);
                wrap.append(history);
            }
            cell.replaceChildren(wrap);
        }
    }

    function audit(action) {
        for (const item of rows) {
            const changes = Object.keys(item.store)
                .filter(key => labels[key] && key !== 'last_operator' && !same(item.before[key],item.store[key]))
                .filter(key => action !== 'reschedule' || key !== 'since')
                .map(key => diff(key,item.before[key],item.store[key]));
            // A backdated assignment may leave every current list field unchanged.
            for (const entry of item.history) {
                if (action === 'reschedule' || item.previousHistory.some(old => old.at === entry.at)) continue;
                if (entry !== current(item)) {
                    changes.push(...historyChanges(item.previousHistory,entry));
                }
            }
            changes.push(...(item.extra || []));
            item.extra = [];
            if (!changes.length) {
                paintFields(item);
                continue;
            }
            log(item,action,changes);
            paintFields(item);
            writeValue(item,'last_operator',t.actor);
            writeValue(item,'updated_at',time(item.logs[0].at));
            snapshot(item);
        }
    }
    function logs(item) {
        open(actions.logs+' · '+item.store.shop_name);
        const host = node('div',null,'rec-history');
        const filters = node('div',null,'rec-filters');
        const who = input('search',t.operator), from = input('date',t.from), to = input('date',t.to);
        const expand = button(t.expand,()=>setOpen(true)), collapse = button(t.collapse,()=>setOpen(false));
        const setOpen = value => host.querySelectorAll('details').forEach(d => d.open = value);
        let mode = 'allLogs', type = '';
        const access = record => record.changes.some(([key]) => key === timeline.access);
        const ownerFields = [timeline.owner,timeline.dept,t.effective,labels.team,labels.region,labels.owner_assignment];
        function draw() {
            host.replaceChildren();
            if (mode === 'timeline') {
                const table = node('div',null,'v2-grid owner-log-table');
                assignment.historyTable(item,table,item.history,draw,null,t);
                host.append(table);
                return;
            }
            const records = item.logs.filter(record => (!type || record.action === type) &&
                record.actor.toLowerCase().includes(who.value.trim().toLowerCase()) &&
                (!from.value || record.at.slice(0,10) >= from.value) && (!to.value || record.at.slice(0,10) <= to.value));
            for (const record of records) {
                if (mode === 'accessLogs' && !access(record)) continue;
                if (mode === 'other' && record.action === 'reschedule') continue;
                const changes = record.changes.filter(([key]) => mode === 'allLogs' ||
                    (mode === 'accessLogs' ? key === timeline.access : key !== timeline.access && !ownerFields.includes(key)));
                if (!changes.length) continue;
                const card = node('details');
                card.open = host.childElementCount < 3;
                card.append(node('summary',[time(record.at),record.actor,label(record.action)].join('   ·   ')),comparison(changes));
                host.append(card);
            }
            if (!host.childElementCount) host.append(node('p',t.empty));
        }
        const types = [...new Set(item.logs.map(record => record.action))];
        if (!types.includes('reschedule') && settings.can('assign')) types.push('reschedule');
        const actionFilter = tabs([['',t.allTypes],...types.map(key=>[key,label(key)])],key=>{type=key;draw();});
        actionFilter.setAttribute('aria-label',t.type);
        filters.append(field(t.by,who),field(t.from,from),field(t.to,to),expand,collapse);
        filters.oninput = draw;
        content.append(tabs(['allLogs','timeline','accessLogs','other'].map(key=>[key,t[key]]),key=>{
            mode = key;
            filters.hidden = actionFilter.hidden = mode === 'timeline';
            draw();
        }),filters,actionFilter,host);
        footer.replaceChildren(button(close,exit));
        draw();
    }
    function removeStores(items,bulk) {
        if (!modal.open) return;
        const selected = bulk ? context.selectedRows() : items;
        if (!settings.can('delete') || selected.length !== items.length ||
            items.some((item,i)=>item !== selected[i] || !rows.includes(item) || !settings.visible(item))) {
            exit();
            notify(t.deleteStale,true);
            return;
        }
        // Keep the array shared by filters, ownership, exports and reminders.
        const removing = new Set(items);
        for (let i=rows.length-1;i>=0;i--) {
            if (!removing.has(rows[i])) continue;
            rows[i].group.remove();
            rows.splice(i,1);
        }
        exit();
        refresh();
        notify(bulk ? fmt('deletedSelected',{count:items.length}) :
            fmt('success',{name:items[0].store.shop_name,action:actions.delete}));
    }
    root.querySelector('[data-operation="batch_delete"]').onclick = ()=>{
        if (!settings.can('delete')) return;
        const items = context.selectedRows().filter(settings.visible);
        const count = items.length;
        if (!count) return;
        if (count > 100) return notify(t.deleteLimit,true);
        const keys = ['shop_name','domain','shop_status','owner','team'];
        open(actions.batch_delete);
        content.replaceChildren(node('p',fmt('deleteList',{count}),'cfg-warn'),
            grid(keys.map(key=>labels[key]),items.map(({store})=>keys.map(key=>display(key,store[key])))));
        footer.append(button(fmt('deleteSelected',{count}),()=>removeStores(items,true),'rec-danger'));
    };
    function confirmAction(item,deleting) {
        if (!settings.visible(item) || !settings.can(deleting ? 'delete' : 'no_renewal')) return;
        const {store,exemption} = item;
        const action = deleting ? 'delete' : exemption ? 'restore' : 'no_renewal';
        open(deleting ? actions.delete : label(action)+' · '+store.shop_name,true);
        const keys = deleting ? ['shop_name','domain','owner','team'] : ['shop_name','domain','domain_expires_at'];
        const details = keys.map(key=>[labels[key],display(key,store[key])]);
        if (deleting) {
            content.replaceChildren(node('strong',t.deleteQuestion),facts(details),node('p',t.deleteHint,'cfg-warn'));
            footer.append(button(t.confirmDelete,()=>removeStores([item],false),'rec-danger'));
            return;
        }
        if (exemption) details.push([t.by,exemption.actor],[t.setAt,time(exemption.at)],[t.originalReason,exemption.reason]);
        content.append(facts(details),node('p',exemption ? t.restoreHint : t.renewHint,'cfg-warn'));
        const reason = node('textarea');
        if (!exemption) {
            reason.maxLength = 255;
            const count = node('small','0 / 255');
            reason.oninput = () => { count.textContent = reason.value.length+' / 255'; };
            content.append(field(t.reason,reason),count);
        }
        footer.append(button(exemption ? t.confirmRestore : t.confirmExempt,()=>{
            if (!modal.open || !settings.visible(item) || !settings.can('no_renewal') || item.exemption !== exemption) return;
            item.exemption = exemption ? null : {reason:reason.value.trim(),actor:t.actor,at:now()};
            item.extra = [[actions.no_renewal,exemption ? actions.no_renewal : '',exemption ? t.restore : actions.no_renewal],
                [t.originalReason,exemption?.reason, item.exemption?.reason]].filter(([,a,b])=>a || b);
            refresh(action);
            exit();
            notify(fmt('success',{name:store.shop_name,action:label(action)}));
        },'flt-primary'));
    }
    const normalize = value => (value || '').trim().toLowerCase();
    const addresses = rows.map(item=>normalize(item.store.email));
    const source = new Set(addresses.filter((_,i)=>i%5 !== 2 && i%7 !== 3));
    let syncedAt = '', running = false;
    const previous = new Map(rows.map(({store},i)=>[addresses[i],i%11 === 5 ? 'unsynced' : i%11 === 7 ? 'missing' : store.email_purchased]));
    function purchase(email) {
        const key = normalize(email);
        if (!key) return 'no';
        if (!syncedAt) return previous.get(key) || 'no';
        return source.has(key) ? 'yes' : ['yes','missing'].includes(previous.get(key)) ? 'missing' : 'no';
    }
    modal.oncancel = event => { if (running) event.preventDefault(); };
    root.querySelector('[data-tone="sync"]').onclick = () => {
        if (running || settings.viewerDepartment()) return;
        open(actions.sync,true);
        content.append(facts([[t.last,syncedAt ? time(syncedAt) : t.unsynced],[t.by,syncedAt && t.actor]]),
            node('p',fmt('scope',{n:rows.length})),node('p',t.mailHint,'v2-notice'));
        const start = button(t.start,()=>{
            running = dismiss.disabled = true;
            footer.replaceChildren();
            const progress = node('progress');
            progress.max = 5;
            progress.value = 0;
            content.replaceChildren(node('p',t.running),progress);
            const timer = setInterval(()=>{
                if (++progress.value < progress.max) return;
                clearInterval(timer);
                running = dismiss.disabled = false;
                syncedAt = now();
                const data = rows.map(item=>{
                    const {shop_name,email,email_purchased:old} = item.store;
                    const next = purchase(email);
                    if (next !== old) writeValue(item,'email_purchased',next);
                    return {shop_name,email,old,next};
                });
                refresh('sync');
                open(t.done);
                const changed = data.filter(row=>row.old !== row.next), unmatched = data.filter(row=>row.next !== 'yes');
                const stats = node('div',null,'rec-stats');
                for (const [key,n] of [['source',source.size],['matched',data.length-unmatched.length],['unmatched',unmatched.length],['changed',changed.length]]) {
                    const box = node('div',t[key]);
                    box.append(node('strong',n));
                    stats.append(box);
                }
                const results = node('div');
                const draw = key => results.replaceChildren(grid([labels.shop_name,labels.email,t.before,t.after],
                    ({changed,unmatched,all:data})[key].map(row=>[row.shop_name,row.email,display('email_purchased',row.old),display('email_purchased',row.next)])));
                content.append(stats,tabs(['changed','unmatched','all'].map(key=>[key,t[key]]),draw),results);
                draw('changed');
                footer.replaceChildren(button(t.finish,exit,'flt-primary'));
            },160);
        },'flt-primary');
        footer.append(start);
    };

    const form = create.querySelector('form'), controls = form.elements;
    const dept = controls.owner_operation_department, owner = controls.owner_user, when = controls.owner_effective_at;
    const region = controls.region, team = controls.team;
    const title = create.querySelector('h3'), submit = create.querySelector('[type="submit"]');
    const hint = create.querySelector('[data-section="operation_owner"] > small');
    const intro = create.querySelector('.v2-notice');
    const original = [title,submit,hint,intro].map(el=>el.textContent);
    const counter = node('strong',null,'rec-count');
    create.querySelector('footer').prepend(counter);
    const message = node('p',null,'rec-error');
    message.setAttribute('role','alert');
    create.querySelector('[data-section="operation_owner"]').append(message);
    const mail = create.querySelector('#entry-email_purchased');
    mail.title = t.mailHint;
    // Batch edit moves this input outside the create form while it is mounted.
    const emailInput = controls.email;
    function matchEmail() { mail.value = display('email_purchased',purchase(emailInput.value)); }
    const regular = [...form.querySelectorAll('[data-entry]')].map(field=>field.dataset.entry)
        .filter(key=>!['owner_operation_department','owner_user','owner_effective_at','team','region','authorized_departments','email_purchased'].includes(key));
    const checked = key => [...form.querySelectorAll('[name="'+key+'[]"]:checked')].map(el=>el.value);
    let editing = null;
    const issues = node('div',null,'rec-error entry-errors');
    issues.setAttribute('role','alert');
    intro.after(issues);
    let baseline, saving = false;
    function entryValues() {
        const values = new Map();
        for (const field of form.querySelectorAll('[data-entry]')) {
            const key = field.dataset.entry;
            if (['email_purchased','team'].includes(key)) continue;
            const control = controls.namedItem(key);
            if (key === 'erp' || key === 'authorized_departments') values.set(key,JSON.stringify(checked(key)));
            else if (control) values.set(key,control.value);
        }
        return values;
    }
    function startEntry() {
        baseline = entryValues();
        saving = false;
        clearIssues();
    }
    function requestClose() {
        if (!create.open || modal.open || saving) return;
        const changed = [...entryValues()].filter(([key,value])=>baseline.get(key)!==value);
        if (!changed.length) return create.close();
        open(t.discardTitle,true);
        content.replaceChildren(node('p',fmt('discardHint',{n:changed.length}),'cfg-warn'));
        footer.replaceChildren(button(t.keepEditing,exit,'flt-primary'),button(t.discard,()=>{
            exit();
            create.close();
        },'rec-danger'));
        footer.firstElementChild.focus();
    }
    create.addEventListener('cancel',event=>{
        event.preventDefault();
        requestClose();
    });
    function clearIssues() {
        issues.hidden = true;
        issues.replaceChildren();
        form.querySelectorAll('[aria-invalid="true"]').forEach(el=>el.removeAttribute('aria-invalid'));
    }
    function validateEntry() {
        clearIssues();
        when.max = now().slice(0,16);
        const errors = [];
        function add(control,text) {
            const target = control.matches('[data-entry-picker]') ? control.nextElementSibling.querySelector('summary') : control;
            target.setAttribute('aria-invalid','true');
            errors.push({target,text});
        }
        for (const el of form.querySelectorAll('[data-entry] > :is(input,textarea,select)')) {
            if (!el.name || el.disabled || el.parentElement.closest('[hidden]') || el.readOnly) continue;
            const key = el.name, field = labels[key];
            if (el.required && !el.value.trim()) add(el,fmt('missingField',{field}));
            else if (el === when && el.validity.rangeOverflow) add(el,t.futureTime);
            else if (!el.validity.valid || (el.tagName === 'SELECT' && el.value.length > 100))
                add(el,key === 'email' ? t.badEmail : fmt('badField',{field}));
        }
        if (checked('erp').length > 20) add(form.querySelector('[name="erp[]"]'),t.erpLimit);
        const name = normalize(controls.shop_name.value), domain = normalize(controls.domain.value);
        if (name && domain && rows.some(item=>item !== editing &&
            normalize(item.store.shop_name) === name && normalize(item.store.domain) === domain)) {
            add(controls.shop_name,t.duplicatePair);
            controls.domain.setAttribute('aria-invalid','true');
        }
        if (settings.can('assign') && dept.value && (!editing || identityChanged()) &&
            (!settings.selectable(dept.value) || (dept.value !== 'reserve' && owner.value &&
                settings.account(owner.value)?.department !== dept.value))) add(dept,t.invalid);
        if (!errors.length) return true;
        const focus = target=>{
            target.scrollIntoView({block:'center'});
            target.focus({preventScroll:true});
        };
        issues.append(node('strong',fmt('issues',{n:errors.length})));
        errors.forEach(({target,text})=>issues.append(button(text,()=>focus(target),'entry-error-link')));
        issues.hidden = false;
        focus(errors[0].target);
        return false;
    }
    function submitEntry() {
        if (!create.open || modal.open || saving || !settings.can(editing ? 'edit' : 'create')) return;
        if (!validateEntry()) return;
        if (editing) submitEdit();
        else addStore();
    }
    function addStore() {
        saving = true;
        const stamp = now(), viewer = settings.viewerDepartment();
        const access = viewer ? [viewer] : checked('authorized_departments');
        const store = {
            created_at:stamp.slice(0,10),updated_at:time(stamp),last_operator:t.actor,
            department:viewer || context.groups[0][0],order_alert:'inactive',
        };
        for (const key of regular) {
            const el = controls.namedItem(key);
            if (key === 'erp') store.erp = checked(key);
            else if (el && el.type !== 'password' && !el.closest('[data-entry]').hidden)
                store[key] = key === 'remark' ? el.value : el.value.trim();
        }
        const account = !settings.can('assign') ? {id:'unset',department:null,state:'unset'} :
            dept.value === 'reserve' ? reserveOwner : settings.account(owner.value);
        const item = buildStore(store,access,account,region.value,settings.can('assign') && when.value ? when.value : stamp.slice(0,16));
        const shown = context.insertStores([item]);
        create.close();
        notify(fmt('createdStore',{name:store.shop_name})+(shown ? '' : ' '+t.outsideFilter));
    }
    function buildStore(store,access,account,area,at,imported=false) {
        const group = context.rowTemplate.cloneNode(true);
        group.querySelector('[data-column="order_alert"]').replaceChildren(node('span',inactive,'store-v2-muted'));
        const item = {group,store,access,checkbox:group.querySelector('[data-select-store]')};
        for (const [key,value] of Object.entries(store)) {
            if (key !== 'order_alert') writeValue(item,key,value);
        }
        item.history = [{...account,team:account.team || store.team || '',region:area || '',at}];
        paintAccess(item);
        paintOwner(item);
        item.checkbox.setAttribute('aria-label',fmt('select',{name:store.shop_name}));
        initializeRow(item,true,imported);
        group.dataset.store = JSON.stringify(store);
        return item;
    }
    function importStores(entries) {
        const stamp = now(), department = settings.viewerDepartment() || context.groups[0][0];
        const items = entries.map(({values,account})=>{
            const store = {...values,department,order_alert:'inactive',created_at:stamp.slice(0,10),
                updated_at:time(stamp),last_operator:t.actor};
            return buildStore(store,[department],account,account.region || settings.teamRegions.get(store.team),
                stamp.slice(0,16),true);
        });
        return context.insertStores(items);
    }

    const identityChanged = () => {
        const old = current(editing);
        return (old.department || '') !== dept.value || (dept.value !== 'reserve' && (old.department ? old.id : '') !== owner.value);
    };
    function syncOwner() {
        if (!editing || !settings.can('assign')) return;
        const changed = identityChanged(), old = current(editing);
        when.disabled = !changed;
        when.required = changed;
        when.max = now().slice(0,16);
        when.value = changed ? '' : old.at;
        dept.required = changed || !!old.department;
        if (!changed) {
            region.value = old.region || '';
            team.value = old.team;
        } else {
            const account = settings.account(owner.value);
            team.value = account?.team || old.team;
            region.value = region.disabled ? (settings.teamRegions.get(team.value) || '') : old.region || '';
        }
        syncPicker(region);
    }
    function readEdits() {
        const store = editing.store, fields = [], changes = [], sensitive = [];
        for (const key of regular) {
            const el = controls.namedItem(key);
            if (key !== 'erp' && (!el || el.closest('[data-entry]').hidden)) continue;
            if (el?.type === 'password') {
                if (el.value) sensitive.push([labels[key],none,t.updated]);
                continue;
            }
            const value = key === 'erp' ? checked(key) : key === 'remark' ? el.value : el.value.trim();
            if (key === 'erp' && value.length === store.erp.length && value.every(v=>store.erp.includes(v))) continue;
            if (same(value,store[key])) continue;
            fields.push([key,value]);
            changes.push(diff(key,store[key],value));
        }
        if (fields.some(([key])=>key === 'email')) {
            const value = purchase(controls.email.value);
            if (value !== store.email_purchased) {
                fields.push(['email_purchased',value]);
                changes.push(diff('email_purchased',store.email_purchased,value));
            }
        }
        const access = checked('authorized_departments');
        const accessChanged = !create.querySelector('[data-section="department_access"]').hidden &&
            (access.length !== editing.access.length || access.some(name=>!editing.access.includes(name)));
        if (accessChanged) changes.push([labels.access,store.access,access.join(' / ') || timeline.none]);
        const reassigned = settings.can('assign') && identityChanged();
        if (reassigned) {
            const name = dept.value === 'reserve' ? reserveOwner.name : settings.account(owner.value)?.name;
            if ((current(editing).department || '') !== dept.value) changes.push([labels.dept,store.dept,deptName(dept.value)]);
            changes.push([labels.owner,store.owner,name],[t.effective,store.since,time(when.value)]);
            if (team.value !== store.team) changes.push([labels.team,store.team,team.value]);
        }
        const regionChanged = settings.can('assign') && region.value !== (current(editing).region || '') && (reassigned || !region.disabled);
        if (regionChanged) changes.push([labels.region,store.region,region.value || timeline.no_region]);
        changes.push(...sensitive);
        return {fields,changes,sensitive,access,accessChanged,reassigned,regionChanged};
    }
    function updateCount() {
        if (!issues.hidden && create.open) clearIssues();
        if (!editing) return;
        const n = readEdits().changes.length;
        counter.textContent = fmt('count',{n});
        submit.disabled = !n;
        message.hidden = true;
    }
    emailInput.addEventListener('input',matchEmail);
    form.addEventListener('input',updateCount);
    form.addEventListener('change',updateCount);
    selects.forEach(select => select.addEventListener('change',()=>{
        if (select === owner || select === dept) syncOwner();
        updateCount();
    }));
    // A legacy blank value must not block unrelated edits. New records remain required.
    function updateRequired(store) {
        for (const key of ['site_builder','domain_expires_at','project']) {
            const required = !store || (key === 'project' && !!store[key]);
            controls[key].required = required;
            create.querySelector('[data-entry="'+key+'"] b').hidden = !required;
        }
    }
    function prepareCreate() {
        updateRequired();
        clearIssues();
        baseline = null;
        editing = null;
        [title,submit,hint,intro].forEach((el,i)=>el.textContent=original[i]);
        when.disabled = when.required = submit.disabled = false;
        dept.required = true;
        counter.hidden = message.hidden = true;
        matchEmail();
    }
    prepareCreate();
    create.addEventListener('close',()=>{prepareCreate();settings.updateButtons();});
    function edit(item) {
        form.reset();
        const old = current(item);
        updateRequired(item.store);
        for (const key of regular) {
            if (key === 'erp') continue;
            const el = controls.namedItem(key);
            if (!el || el.type === 'password') continue;
            const value = item.store[key] ?? '';
            if (el.tagName === 'SELECT' && value && ![...el.options].some(o=>o.value === value)) el.add(new Option(value,value));
            el.value = value;
        }
        for (const key of ['erp','authorized_departments']) {
            const values = key === 'erp' ? item.store.erp : item.access;
            if (key === 'erp') {
                const group = create.querySelector('[data-entry="erp"] .v2-checks');
                for (const value of values) {
                    if ([...group.querySelectorAll('input')].some(el=>el.value===value)) continue;
                    const el = input('checkbox',value);
                    el.name = 'erp[]';
                    el.value = value;
                    const wrap = node('label');
                    wrap.append(el,node('span',value));
                    group.prepend(wrap);
                }
            }
            form.querySelectorAll('[name="'+key+'[]"]').forEach(el=>el.checked=values.includes(el.value));
        }
        dept.value = old.department || '';
        selects.forEach(syncPicker);
        owner.value = old.department && old.department !== 'reserve' ? old.id : '';
        syncPicker(owner);
        editing = item;
        title.textContent = actions.edit+' · '+item.store.shop_name;
        intro.textContent = [t.demo,t.mailHint,t.secret].join(' ');
        submit.textContent = t.save;
        hint.textContent = t.editHint;
        counter.hidden = false;
        syncOwner();
        matchEmail();
        updateCount();
        startEntry();
        create.showModal();
        create.scrollTop = 0;
    }
    function submitEdit() {
        if (!editing) return false;
        const item = editing;
        const {fields,changes,sensitive,access,accessChanged,reassigned,regionChanged} = readEdits();
        if (!changes.length) return true;
        function fail(text) {
            notify(text, true);
            message.textContent = text;
            message.hidden = false;
            message.scrollIntoView({block:'center'});
            return true;
        }
        let plan;
        if (reassigned) {
            const account = dept.value === 'reserve' ? reserveOwner : settings.account(owner.value);
            if (!account || account.department !== dept.value || !settings.selectable(dept.value) ||
                !when.value || when.value > now().slice(0,16) || !when.validity.valid) return fail(t.invalid);
            plan = window.StoreAssignmentPreview.assign(item,{...account,region:region.value},when.value,region.disabled ? '' : region.value);
            if (plan.kind === 'conflict') return fail(t.clash);
            if (plan.kind === 'same') return fail(t.already);
        }
        const save = () => {
            if (saving || !create.open || !settings.visible(item) || !settings.can('edit')) return;
            saving = true;
            for (const [key,value] of fields) writeValue(item,key,value);
            item.extra = sensitive;
            if (fields.some(([key])=>key === 'domain')) item.checkedAt = null;
            if (plan) item.history = plan.history;
            else if (regionChanged) item.history[item.history.length-1] = {...current(item),region:region.value};
            if (plan || regionChanged) paintOwner(item);
            if (accessChanged) {
                item.access = access;
                paintAccess(item);
            }
            item.checkbox.setAttribute('aria-label',fmt('select',{name:item.store.shop_name}));
            if (modal.open) exit();
            create.close();
            refresh('edit');
            notify(fmt('success',{action:actions.edit,name:item.store.shop_name}));
        };
        if (reassigned || regionChanged || accessChanged) {
            open(t.review+' · '+item.store.shop_name);
            let preview = changes;
            if (plan?.kind === 'history') {
                const before = changes.filter(([key])=>![labels.owner,labels.dept,t.effective,labels.team,labels.region].includes(key));
                const inserted = plan.history.find(entry=>entry.at === plan.at);
                preview = [...before,...historyChanges(item.history,inserted)];
            }
            content.append(comparison(preview));
            if (reassigned) content.append(node('p',t.reviewHint,'cfg-warn'));
            if (plan?.kind === 'history') content.append(node('p',t.historyOnly,'v2-notice'));
            if (accessChanged && !access.length) content.append(node('p',t.noAccess,'rec-error'));
            footer.replaceChildren(button(t.back,exit),button(t.confirm,save,'flt-primary'));
        } else save();
        return true;
    }
    function initializeRow(item,created=false,imported=false) {
        item.logs = [];
        const {store} = item;
        writeValue(item,'email_purchased',purchase(store.email));
        snapshot(item);
        item.history.forEach((entry,i,list)=>{
            log(item,i ? 'assign' : 'initial',[
                [timeline.owner,i ? ownerLabel(list[i-1]) : '',ownerLabel(entry)],
                [timeline.dept,i ? deptName(list[i-1].department) : '',deptName(entry.department)],
                [t.effective,'',time(entry.at)],
            ],entry.at,entry.actor);
        });
        // A sample change for trying out both the field history and the full log.
        if (created) {
            log(item,imported ? 'importLog' : 'createLog',['shop_name','domain','department','access','project','site_builder','shop_status']
                .map(key=>diff(key,'',store[key])),store.updated_at,store.last_operator);
        } else if (store.shop_name === 'XM-101') {
            log(item,'edit',[diff('domain','old-'+store.domain,store.domain)],store.updated_at,store.last_operator);
        }
        paintFields(item);
        item.group.querySelector('.store-v2-actions').onclick = event=>{
            const key = event.target.closest('button')?.dataset.tone;
            if (!settings.visible(item) || !key || (key !== 'logs' && !settings.can(key))) return;
            if (key === 'logs') logs(item);
            if (key === 'edit') edit(item);
            if (key === 'delete' || key === 'no_renewal') confirmAction(item,key === 'delete');
        };
    }
    rows.forEach(item=>initializeRow(item));
    const historicalFields = new Set([labels.domain, labels.team, labels.project]);
    function historicalValues(item) {
        return item.logs.flatMap(record => record.changes
            .filter(([name]) => historicalFields.has(name)).flatMap(([,before,after]) => [before,after]));
    }
    return {importStores,prepareCreate,startEntry,requestClose,submitEntry,purchase,audit,historicalValues,renderRenewals};
};
