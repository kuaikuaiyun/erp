// Page-local record actions. No persistence or external services.
window.initializeStoreRecords = function (context) {
    'use strict';
    const {root, rows, create, settings, refresh, operations, assignment, syncPicker, selects} = context;
    const {writeValue, display} = operations;
    const {paintOwner, paintAccess, reserveOwner, ownerLabel, deptName} = assignment;
    const modal = root.querySelector('[data-records]');
    const {copy:t, actions, labels, timeline, cancel, close, none} = JSON.parse(modal.dataset.records);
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
    function notify(message) {
        const status = root.querySelector('[data-operation-message]');
        status.textContent = message;
        status.hidden = false;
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
    function paintExpiry(item) {
        const cell = item.group.querySelector('[data-column="domain_expires_at"]');
        const btn = item.group.querySelector('[data-tone="no_renewal"]');
        cell.textContent = item.store.domain_expires_at || none;
        btn.dataset.hasExpiry = String(!!item.store.domain_expires_at);
        btn.textContent = item.exemption ? t.restore : actions.no_renewal;
        if (item.exemption) {
            const badge = node('span',actions.no_renewal,'rec-badge');
            badge.title = [item.exemption.reason,item.exemption.actor,time(item.exemption.at)].filter(Boolean).join(' · ');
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
    function audit(action) {
        for (const item of rows) {
            const changes = Object.keys(item.store)
                .filter(key => labels[key] && key !== 'last_operator' && !same(item.before[key],item.store[key]))
                .map(key => diff(key,item.before[key],item.store[key]));
            // A backdated assignment may leave every current list field unchanged.
            for (const entry of item.history) {
                if (item.previousHistory.some(old => old.at === entry.at)) continue;
                if (entry !== current(item)) {
                    changes.push(...historyChanges(item.previousHistory,entry));
                }
            }
            changes.push(...(item.extra || []));
            item.extra = [];
            if (!changes.length) continue;
            log(item,action,changes);
            writeValue(item,'last_operator',t.actor);
            paintExpiry(item);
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
                host.append(grid([timeline.owner,timeline.dept,t.effective,timeline.end,t.status],
                    item.history.map((entry,i,list) => [ownerLabel(entry),deptName(entry.department),time(entry.at),
                        list[i+1] ? time(list[i+1].at) : timeline.present,list[i+1] ? t.past : t.current]).reverse()));
                return;
            }
            const records = item.logs.filter(record => (!type || record.action === type) &&
                record.actor.toLowerCase().includes(who.value.trim().toLowerCase()) &&
                (!from.value || record.at.slice(0,10) >= from.value) && (!to.value || record.at.slice(0,10) <= to.value));
            for (const record of records) {
                if (mode === 'accessLogs' && !access(record)) continue;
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
    function confirmAction(item,deleting) {
        const {store,exemption} = item;
        const action = deleting ? 'delete' : exemption ? 'restore' : 'no_renewal';
        open(label(action)+' · '+store.shop_name,true);
        const keys = deleting ? ['shop_name','domain','shop_status','owner','team','access'] : ['shop_name','domain','domain_expires_at'];
        const details = keys.map(key=>[labels[key],display(key,store[key])]);
        if (exemption && !deleting) details.push([t.by,exemption.actor],[t.setAt,time(exemption.at)],[t.originalReason,exemption.reason]);
        const reason = node('textarea'), name = input('text',fmt('typeName',{name:store.shop_name}));
        reason.maxLength = 255;
        const count = node('small','0 / 255');
        content.append(facts(details),node('p',deleting ? t.deleteHint : exemption ? t.restoreHint : t.renewHint,'cfg-warn'));
        if (deleting || !exemption) content.append(field(deleting ? t.deleteReason : t.reason,reason),count);
        if (deleting) content.append(field(name.placeholder,name));
        const valid = () => !deleting || (reason.value.trim() && name.value === store.shop_name);
        const apply = button(deleting ? t.confirmDelete : exemption ? t.confirmRestore : t.confirmExempt,()=>{
            if (!valid()) return;
            if (deleting) {
                log(item,action,[[t.deleteReason,'',reason.value.trim()]]);
                removed.push(item);
                rows.splice(rows.indexOf(item),1);
                item.group.remove();
                refresh();
            } else {
                item.exemption = exemption ? null : {reason:reason.value.trim(),actor:t.actor,at:now()};
                item.extra = [[actions.no_renewal,exemption ? actions.no_renewal : '',exemption ? t.restore : actions.no_renewal],
                    [t.originalReason,exemption?.reason, item.exemption?.reason]].filter(([,a,b])=>a || b);
                refresh(action);
            }
            notify(fmt('success',{name:store.shop_name,action:label(action)}));
            exit();
        },deleting ? 'rec-danger' : 'flt-primary');
        name.oninput = reason.oninput = () => {
            count.textContent = reason.value.length+' / 255';
            apply.disabled = !valid();
        };
        apply.disabled = deleting;
        footer.append(apply);
    }
    const removed = [];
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
        if (running) return;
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
    const identityChanged = () => {
        const old = current(editing);
        return (old.department || '') !== dept.value || (dept.value !== 'reserve' && (old.department ? old.id : '') !== owner.value);
    };
    function syncOwner() {
        if (!editing) return;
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
        const reassigned = identityChanged();
        if (reassigned) {
            const name = dept.value === 'reserve' ? reserveOwner.name : settings.account(owner.value)?.name;
            if ((current(editing).department || '') !== dept.value) changes.push([labels.dept,store.dept,deptName(dept.value)]);
            changes.push([labels.owner,store.owner,name],[t.effective,store.since,time(when.value)]);
            if (team.value !== store.team) changes.push([labels.team,store.team,team.value]);
        }
        const regionChanged = region.value !== (current(editing).region || '') && (reassigned || !region.disabled);
        if (regionChanged) changes.push([labels.region,store.region,region.value || timeline.no_region]);
        changes.push(...sensitive);
        return {fields,changes,sensitive,access,accessChanged,reassigned,regionChanged};
    }
    function updateCount() {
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
    function prepareCreate() {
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
        create.showModal();
        create.scrollTop = 0;
    }
    function submitEdit() {
        if (!editing) return false;
        const item = editing;
        const {fields,changes,sensitive,access,accessChanged,reassigned,regionChanged} = readEdits();
        if (!changes.length) return true;
        function fail(text) {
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
    rows.forEach(item=>{
        item.logs = [];
        const {store} = item;
        writeValue(item,'email_purchased',purchase(store.email));
        paintExpiry(item);
        snapshot(item);
        item.history.forEach((entry,i,list)=>{
            log(item,i ? 'assign' : 'initial',[
                [timeline.owner,i ? ownerLabel(list[i-1]) : '',ownerLabel(entry)],
                [timeline.dept,i ? deptName(list[i-1].department) : '',deptName(entry.department)],
                [t.effective,'',time(entry.at)],
            ],entry.at,store.last_operator);
        });
        item.group.querySelector('.store-v2-actions').onclick = event=>{
            const key = event.target.closest('button')?.dataset.tone;
            if (!key || (key !== 'logs' && !settings.can(key))) return;
            if (key === 'logs') logs(item);
            if (key === 'edit') edit(item);
            if (key === 'delete' || key === 'no_renewal') confirmAction(item,key === 'delete');
        };
    });
    return {prepareCreate,submitEdit,purchase,audit};
};
