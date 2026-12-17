// Only explicit V2 overrides replace the legacy defaults. A missing grant is never truthy.
window.storePreviewPermissions = function (legacy = {}, overrides = {}) {
    const granted = value=>value === true || value === 1 || value === '1';
    const read = (key,fallback)=>Object.hasOwn(overrides,key) ? granted(overrides[key]) : granted(fallback);
    const edit = read('edit',legacy.edit);
    return {
        create:read('create',legacy.create), import:read('import',legacy.import), export:read('export',legacy.export),
        edit, batch:read('batch',legacy.edit), check:read('check',legacy.edit), no_renewal:read('no_renewal',legacy.edit),
        assign:edit || read('assign',legacy.assign_owner), quick:read('quick',false), delete:read('delete',legacy.delete),
    };
};

// In-memory configuration for the V2 preview. Never submit this state to the legacy endpoints.
window.initializeStoreSettings = function (context) {
    'use strict';
    const {root, rows, create, groups, refresh, notify, restart} = context;
    const dialog = root.querySelector('.v2-settings');
    const t = JSON.parse(dialog.dataset.copy);
    const fmt = (key, values) => t[key].replace(/:(\w+)/g, (_, name) => values[name]);
    const body = dialog.querySelector('.flt-dialog-content');
    const footer = dialog.querySelector('footer');
    const banner = root.querySelector('.v2-view-as');
    const discard = root.querySelector('[data-discard-settings]');
    const assistants = [...new Set(groups.map(g => g[0]))];
    const regions = [...create.querySelector('#entry-region').options].slice(1).map(o => o.text);
    const operations = [...create.querySelector('#entry-owner_operation_department').options]
        .filter(o => o.value && o.value !== 'reserve').map(o => ({id:o.value, name:o.text}));
    const teamRegions = new Map(groups.map((g,i) => [g[1],regions[i]]));
    teamRegions.set(create.dataset.brush, '');
    const companies = groups.map((g,i) => ({name:fmt('otherCompany',{region:regions[i],suffix:'A'}), team:g[1]}));
    companies.push({name:t.manualCompany,team:create.dataset.brush},{name:t.freeCompany,team:''},
        {name:t.emptyCompany,team:''},{name:fmt('otherCompany',{region:regions[0],suffix:'B'}),team:groups[0][1]});
    const scopes = new Map(assistants.map(name => [name, new Set(operations.filter(op =>
        op.id === 'brush' || groups[op.id][0] === name).map(op => op.id))]));
    const actions = ['create','import','export','edit','batch','check','no_renewal','assign','quick','delete'];
    const legacy = new Map(assistants.map((name,i)=>[name,{
        create:true, import:i < 2, export:i !== 1, edit:i < 2, assign_owner:i !== 3, delete:false,
    }]));
    const permissions = new Map(assistants.map((name,i)=>[name,window.storePreviewPermissions(legacy.get(name),{
        batch:i === 0, check:true, no_renewal:i === 0, quick:i === 0,
    })]));
    // Preserve the independent grant across saves while Edit temporarily forces assignment on.
    const assignmentGrants = new Map(assistants.map(name=>[name,legacy.get(name).assign_owner]));
    let viewer = null, people = [], repaint, revision = 0;
    const can = key => viewer === null || permissions.get(viewer)?.[key] === true;
    const visible = item => !viewer || item.access.includes(viewer);
    const selectable = id => !id || id === 'reserve' || (viewer ? scopes.get(viewer).has(id) :
        [...scopes.values()].some(scope => scope.has(id)));
    function resolve(account) {
        if (!account) return null;
        const team = companies[account.company]?.team || '';
        return {...account, team, region:teamRegions.get(team) || ''};
    }
    const actionName = key => key === 'quick' ? t.quick : t.actions[key];
    const el = (tag, value, cls) => {
        const node = document.createElement(tag);
        if (cls) node.className = cls;
        if (value !== undefined) node.textContent = value;
        return node;
    };
    const div = cls => el('div',undefined,cls);
    function btn(label, handler, cls='flt-btn') {
        const b = el('button',label,cls);
        b.type = 'button';
        b.onclick = handler;
        return b;
    }
    const link = (label,fn) => btn(label,fn,'v2-text-action');
    const primary = (label,fn) => btn(label,fn,'flt-btn flt-primary');
    function row(...children) {
        const group = div('cfg-row');
        group.append(...children);
        return group;
    }
    function search(label, handler) {
        const input = el('input');
        input.type = 'search';
        input.placeholder = label;
        input.setAttribute('aria-label',label);
        input.oninput = () => handler(input.value.trim().toLowerCase());
        return input;
    }
    const matches = (value, term) => value.toLowerCase().includes(term);
    const pill = (label, type='') => el('span',label,'v2-outcome ' + type);
    function tags(values, type) {
        const wrap = div('cfg-tags');
        if (!values.length) wrap.textContent = t.none;
        values.forEach(name => wrap.append(pill(name,type)));
        return wrap;
    }
    function toggle(label, checked, change, asSwitch=false) {
        const node = el('label',undefined,asSwitch ? 'cfg-switch' : 'cfg-checkbox');
        const input = el('input');
        input.type = 'checkbox';
        input.checked = checked;
        if (asSwitch) {
            input.setAttribute('role','switch');
            input.setAttribute('aria-label',label);
        }
        input.onchange = () => change(input.checked);
        node.append(input,el('span',asSwitch ? (checked ? t.on : t.off) : label));
        return node;
    }
    function tabs(items, active, change) {
        const wrap = div('cfg-tabs');
        items.forEach(([key,name]) => {
            const item = btn(name, () => {
                [...wrap.children].forEach(n => n.setAttribute('aria-pressed',String(n === item)));
                change(key);
            },'cfg-tab');
            item.setAttribute('aria-pressed',String(key === active));
            wrap.append(item);
        });
        return wrap;
    }
    const filters = (keys,active,change) => tabs(keys.map(k => [k,t[k]]),active,change);
    function grid(headers, data, cls='') {
        const host = div('v2-grid cfg-grid ' + cls);
        const table = el('table');
        const head = table.createTHead().insertRow();
        headers.forEach(label => head.append(el('th', label)));
        const tbody = table.createTBody();
        for (const cells of data) {
            const tr = tbody.insertRow();
            for (const value of cells) tr.insertCell().append(value ?? t.none);
        }
        if (!data.length) {
            const cell = tbody.insertRow().insertCell();
            cell.colSpan = headers.length;
            cell.textContent = t.noMatch;
        }
        host.append(table);
        return host;
    }
    function field(caption, node) {
        const wrap = div('cfg-field');
        wrap.append(el('strong', caption), node);
        return wrap;
    }
    let dirty = () => false;
    function page(title, hint='') {
        dialog.querySelector('h3').textContent = title;
        body.replaceChildren(el('p', [t.demo,hint].filter(Boolean).join(' '),'v2-notice'));
        footer.replaceChildren();
        dialog.scrollTop = 0;
    }
    function guard(action) {
        if (!dirty()) return action();
        discard.querySelector('[data-confirm-remove]').onclick = () => {
            discard.close();
            dirty = () => false;
            action();
        };
        discard.showModal();
    }
    discard.querySelector('[data-stay]').onclick = () => discard.close();
    function close() { guard(() => dialog.close()); }
    dialog.querySelector('.flt-icon-close').onclick = close;
    dialog.oncancel = event => {event.preventDefault(); close();};
    const cancel = () => btn(t.cancel,close);
    function saved(message=t.saved) {
        revision++;
        dirty = () => false;
        dialog.close();
        notify(message);
        refresh('companies');
    }
    function updateButtons() {
        const tools = root.querySelector('.store-v2-tools');
        tools.querySelectorAll('[data-tone]').forEach(button => {
            const key = button.dataset.tone;
            const managed = key === 'authorize' || button.hasAttribute('data-settings-open') || key === 'sync';
            button.disabled = !!viewer && managed;
            button.hidden = (!!viewer && managed) || (key === 'delete' && !can(key));
            if (managed) {
                if (key === 'authorize') button.disabled = !!viewer || !rows.some(r=>r.checkbox.checked && visible(r));
                return;
            }
            if (['batch','assign','delete'].includes(key)) button.disabled = !can(key) || !rows.some(r => r.checkbox.checked && visible(r));
            else button.disabled = !can(key);
            button.title = can(key) ? '' : t.disabled;
        });
        tools.querySelectorAll('.store-v2-tool-group').forEach(group => {
            group.hidden = !group.querySelector('button:not([hidden])');
        });
        root.querySelectorAll('.store-v2-actions [data-tone]').forEach(button => {
            const key = button.dataset.tone;
            if (key === 'logs') return;
            button.hidden = !can(key) || (key === 'no_renewal' && button.dataset.hasExpiry === 'false');
            button.disabled = !can(key);
        });
        root.classList.toggle('cfg-no-quick',!can('quick'));
        create.querySelector('[data-section="department_access"]').hidden = !!viewer;
        create.querySelector('[data-section="operation_owner"]').hidden = !can('assign');
        create.querySelector('#entry-owner_operation_department').disabled = !can('assign');
        root.querySelectorAll('#entry-owner_operation_department,#assign-dept').forEach(select => {
            for (const option of select.options) option.disabled = !selectable(option.value);
        });
    }
    function simulate(name) {
        viewer = name;
        if (dialog.open) dialog.close();
        banner.hidden = !name;
        banner.querySelector('strong').textContent = fmt('view',{name});
        const details = banner.querySelector('[data-view-details]');
        details.hidden = true;
        details.replaceChildren(...actions.map(key => pill(actionName(key) + ' · ' + (can(key) ? t.on : t.off),can(key) ? 'is-normal':'is-same')));
        restart();
    }
    banner.querySelector('[data-view-permissions]').onclick = () => {
        const details = banner.querySelector('[data-view-details]');
        details.hidden = !details.hidden;
    };
    banner.querySelector('[data-exit-view]').onclick = () => simulate(null);
    function scopePage() {
        const draft = new Map([...scopes].map(([name,ids]) => [name,new Set(ids)]));
        let selected = assistants[0], mode='byAssistant', assistantTerm='', opTerm='', filter='all';
        const opName = id => operations.find(op => op.id === id).name;
        const diff = () => assistants.map(name => {
            const orig = scopes.get(name), next = draft.get(name);
            return {name,orig,next,added:[...next].filter(id => !orig.has(id)),removed:[...orig].filter(id => !next.has(id))};
        }).filter(d => d.added.length || d.removed.length);
        dirty = () => diff().length > 0;
        const summary = () => {
            const changes = diff();
            return fmt('scopeSummary',{n:changes.length,add:changes.flatMap(d => d.added).length,remove:changes.flatMap(d => d.removed).length});
        };
        function review() {
            const changes = diff();
            page(t.actions.departments + ' · ' + t.preview,t.scopeHelp);
            body.append(el('strong',summary()),grid([t.assistant,t.before,t.plus,t.minus,t.after],changes.map(d =>
                [d.name,d.orig.size,tags(d.added.map(opName),'is-normal'),tags(d.removed.map(opName),'is-conflict'),d.next.size])));
            const empty = changes.filter(d => !d.next.size);
            const save = primary(t.save,() => {
                changes.forEach(d => scopes.set(d.name,new Set(d.next)));
                saved();
            });
            if (empty.length) {
                const warn = div('cfg-warn');
                save.disabled = true;
                warn.append(el('p',t.emptyScope),tags(empty.map(d => d.name)),toggle(t.acceptEmpty,false,on => save.disabled = !on));
                body.append(warn);
            }
            footer.append(btn(t.return,render),save);
        }
        function render() {
            page(t.actions.departments,t.scopeNote);
            const main = div('cfg-scope');
            const counter = el('strong',undefined,'cfg-count');
            const preview = primary(t.preview,review);
            const chooser = tabs([['byAssistant',t.byAssistant],['byOperation',t.byOperation]],mode,value => {
                mode=value; opTerm=''; filter='all'; render();
            });
            body.append(chooser, main, el('small',t.scopeHelp));
            footer.append(counter,cancel(),btn(t.reset,() => guard(scopePage)),preview);
            const list = div('cfg-dept-list'), results = div('cfg-scope-results'), heading = div('cfg-row');
            function drawList() {
                const edited = diff().map(d => d.name);
                list.replaceChildren();
                assistants.filter(name => matches(name,assistantTerm)).forEach(name => {
                    const item = btn(name, () => {
                        selected = name;
                        drawList(); draw();
                    },'cfg-assistant');
                    item.setAttribute('aria-pressed',String(selected === name));
                    item.classList.toggle('cfg-edited',edited.includes(name));
                    item.append(pill(draft.get(name).size));
                    list.append(item);
                });
                if (!list.children.length) list.textContent = t.noMatch;
            }
            function draw() {
                const scroll = results.scrollTop;
                counter.textContent = summary();
                preview.disabled = !dirty();
                const found = operations.filter(op => matches(op.name,opTerm));
                if (mode === 'byOperation') {
                    const data = found.map(op => [op.name,assistants.filter(name => draft.get(name).has(op.id))])
                        .filter(([,names]) => filter === 'all' || (filter === 'shared' ? names.length > 1 : !!names.length === (filter === 'configured')));
                    results.replaceChildren(grid([t.operation,t.related,t.total],data.map(([name,names]) => [name,tags(names),names.length])));
                    return;
                }
                const ids = draft.get(selected);
                heading.replaceChildren(el('strong',selected),pill(fmt('scopeCount',{count:ids.size})));
                results.replaceChildren();
                const groups = [[t.coastal,['0','1']],[t.inland,['2','3']],[t.other,['4','5','brush']]];
                for (const [name,keys] of groups) {
                    const ops = found.filter(op => keys.includes(op.id) && (filter === 'all' || ids.has(op.id) === (filter === 'picked')));
                    if (!ops.length) continue;
                    const group = el('details');
                    group.open = true;
                    const head = el('summary',name);
                    const change = (items,add) => {
                        items.forEach(op => add ? ids.add(op.id) : ids.delete(op.id));
                        drawList(); draw();
                    };
                    const all = ops.every(op => ids.has(op.id));
                    head.append(link(all ? t.clear : t.selectAll, event => {event.preventDefault(); change(ops,!all);}));
                    group.append(head);
                    ops.forEach(op => {
                        const count = people.filter(a => a.department === op.id).length;
                        group.append(row(toggle(op.name,ids.has(op.id),on => change([op],on)),el('small',fmt('numStaff',{count}))));
                    });
                    results.append(group);
                }
                if (!results.children.length) results.textContent = t.noMatch;
                results.scrollTop = scroll;
            }
            const right = div('cfg-pane');
            if (mode === 'byAssistant') {
                const left = div('cfg-sidebar');
                const find = search(t.findAssistant, term => {assistantTerm=term; drawList();});
                find.value = assistantTerm;
                left.append(find,list);
                main.append(left);
                right.append(heading);
                drawList();
            }
            const find = search(t.findOperation, term => {opTerm=term; draw();});
            find.value = opTerm;
            const keys = mode === 'byAssistant' ? ['all','picked','unpicked'] : ['all','configured','unconfigured','shared'];
            right.append(find,filters(keys,filter,key => {filter=key; draw();}),results);
            main.append(right);
            draw();
        }
        render();
    }

    function permissionPage() {
        const independent = new Map(assignmentGrants);
        const draft = new Map([...permissions].map(([k,v]) => [k,{...v}]));
        let term = '';
        function compareLegacy() {
            page(t.legacyCompare,t.legacyNote);
            const host = div('cfg-comparison');
            function show(name) {
                const old = window.storePreviewPermissions(legacy.get(name)), next = draft.get(name);
                const mark = value=>pill(value ? t.on : t.off,value ? 'is-normal':'is-same');
                const data = actions.map(key=>{
                    const rule = key === 'assign' ? t.assignRule : key === 'quick' ? t.quickRule :
                        ['batch','check','no_renewal'].includes(key) ? t.editRule : t.directRule;
                    return [actionName(key),rule,mark(old[key]),mark(next[key])];
                });
                const table = grid([t.permission,t.ruleLabel,t.legacyValue,t.draftValue],data);
                actions.forEach((key,i)=>{
                    if (old[key] !== next[key]) table.querySelector('tbody').rows[i].lastElementChild.classList.add('cfg-changed');
                });
                host.replaceChildren(table);
            }
            body.append(tabs(assistants.map(name=>[name,name]),assistants[0],show),host,el('small',t.checkDownload));
            show(assistants[0]);
            footer.append(btn(t.return,render));
        }
        const changes = () => assistants.flatMap(name => actions.filter(key => permissions.get(name)[key] !== draft.get(name)[key])
            .map(key => ({name,key,on:draft.get(name)[key]})));
        dirty = () => changes().length > 0;
        const summary = () => fmt('permissionSummary',{n:new Set(changes().map(d => d.name)).size,count:changes().length});
        function review() {
            const edits = changes();
            page(t.actions.permissions + ' · ' + t.preview,summary());
            if (edits.some(e => e.on && ['export','delete','batch'].includes(e.key))) body.append(el('p',t.sensitive,'cfg-warn'));
            body.append(grid([t.assistant,t.permission,t.before,t.after],edits.map(e => [
                e.name,actionName(e.key),e.on?t.off:t.on,pill(e.on?t.on:t.off,e.on?'is-normal':'is-conflict'),
            ])));
            footer.append(btn(t.return,render),primary(t.save,() => {
                for (const name of new Set(edits.map(e => e.name))) {
                    permissions.set(name,{...draft.get(name)});
                    assignmentGrants.set(name,independent.get(name));
                }
                saved();
            }));
        }
        function render() {
            page(t.actions.permissions,t.permissionNote);
            const host = div('cfg-matrix'), count = el('strong',undefined,'cfg-count');
            const preview = primary(t.preview,review);
            const find = search(t.findAssistant,value => {term=value; draw();});
            find.value = term;
            const note = el('small',t.saveFirst);
            body.append(find,host,note);
            footer.append(count,cancel(),btn(t.reset,() => guard(permissionPage)),btn(t.legacyCompare,compareLegacy),preview);
            function draw() {
                const x = host.firstChild?.scrollLeft || 0;
                count.textContent = summary();
                note.hidden = preview.disabled = !dirty();
                const data = assistants.filter(name => matches(name,term)).map(name => {
                    const values = draft.get(name);
                    const cells = actions.map(key => {
                        const linked = key === 'assign' && values.edit;
                        const item = toggle(name + ' · ' + actionName(key),values[key],on => {
                            values[key] = on;
                            if (key === 'assign') independent.set(name,on);
                            if (key === 'edit') values.assign = on || independent.get(name);
                            draw();
                        },true);
                        item.querySelector('input').disabled = linked;
                        item.title = linked ? t.linked : t[key+'Hint'];
                        item.classList.toggle('cfg-changed', values[key] !== permissions.get(name)[key]);
                        if (linked) item.append(el('small',t.linked));
                        return item;
                    });
                    const simulateBtn = link(t.simulate,() => simulate(name));
                    simulateBtn.disabled = dirty();
                    return [name,...cells,row(link(t.restore,() => {draft.set(name,{...permissions.get(name)});independent.set(name,assignmentGrants.get(name));draw();}),simulateBtn)];
                });
                const table = grid([t.assistant,...actions.map(actionName),t.more],data);
                const head = table.querySelector('thead');
                actions.forEach((key,i) => head.rows[0].cells[i+1].title = t[key+'Hint']);
                const groups = head.insertRow(0);
                for (const [label,span] of [['',1],[t.dataOps,3],[t.management,5],[t.more,2],['',1]]) {
                    const th = el('th',label);
                    th.colSpan = span;
                    groups.append(th);
                }
                host.replaceChildren(table);
                table.scrollLeft = x;
            }
            draw();
        }
        render();
    }
    const current = item => item.history.at(-1);
    const companyOf = item => companies[current(item).company];
    const related = company => rows.filter(item => companyOf(item) === company);
    const mismatch = item => companyOf(item)?.team && companyOf(item).team !== item.store.team;

    // Compare the proposed company bindings with the current owner, never past owners.
    function teamPlan(name, selected, region) {
        const before = companies.filter(c => c.team === name);
        const added = [...selected].filter(c => !before.includes(c));
        const removed = before.filter(c => !selected.has(c));
        const impacted = rows.filter(item => item.store.team === name || selected.has(companyOf(item)));
        const details = impacted.map(item => {
            const old = current(item);
            const manual = !!old.manual || old.id === 'unset';
            const nextRegion = manual ? old.region : region;
            const teamChanged = old.team !== name;
            const regionChanged = old.region !== nextRegion;
            return {item,old,manual,teamChanged,regionChanged,changed:teamChanged || regionChanged,
                next:{...old,team:name,region:nextRegion}};
        });
        const changes = details.filter(d => d.changed);
        const configured = !teamRegions.has(name) || teamRegions.get(name) !== region || added.length || removed.length;
        return {added,removed,details,changes,configured};
    }
    function teamPage() {
        let tab = 'teamTab', term = '', regionFilter = 'all', onlyMismatch = false;
        function showStores(title, items) {
            page(title + ' · ' + items.length);
            body.append(grid([t.store,t.owner,t.company,t.currentTeam,t.expected,t.match],items.map(item => {
                const company = companyOf(item);
                return [item.store.shop_name,item.store.owner,company?.name,item.store.team,company?.team || t.notBound,
                    !company?.team ? pill(t.keep,'is-same') : mismatch(item) ? pill(t.mismatch,'is-conflict') : pill(t.consistent,'is-normal')];
            })));
            footer.append(btn(t.back,render));
        }
        function render() {
            dirty = () => false;
            page(t.actions.companies,t.teamHint);
            const unbound = companies.filter(c => !c.team);
            const stats = div('cfg-stats');
            for (const [label,n] of [[t.teamCount,teamRegions.size],[t.boundCount,companies.length-unbound.length],
                [t.unbound,unbound.length],[t.noRegion,[...teamRegions.values()].filter(x => !x).length]]) {
                stats.append(row(el('span',label),el('strong',n)));
            }
            const host = div('cfg-team-list');
            function draw() {
                if (tab === 'teamTab') {
                    const data = [...teamRegions].filter(([name,region]) =>
                        (regionFilter === 'all' || regionFilter === region) && (matches(name,term) ||
                            companies.some(c => c.team === name && matches(c.name,term)))).map(([name,region]) => {
                        const bound = companies.filter(c => c.team === name);
                        const items = rows.filter(item => item.store.team === name);
                        const count = el('span',bound.length);
                        count.title = bound.map(c => c.name).join(' / ');
                        return [name,region || pill(t.noRegion,'is-same'),count,link(items.length,()=>showStores(name,items)),
                            row(link(t.edit,()=>editor(name)),link(t.see,()=>showStores(name,items)))];
                    });
                    host.replaceChildren(grid([t.team,t.region,t.companiesCount,t.stores,t.more],data));
                } else {
                    const data = (tab === 'unbound' ? unbound : companies).filter(c =>
                        matches(c.name,term) && (!onlyMismatch || related(c).some(mismatch))).map(c => {
                        const stores = related(c);
                        const view = () => showStores(c.name,stores);
                        const count = stores.filter(mismatch).length;
                        return [c.name,c.team || pill(t.notBound,'is-same'),teamRegions.get(c.team) || t.noRegion,
                            people.filter(account => companies[account.company] === c).length,link(stores.length,view),
                            count ? pill(t.mismatch+' '+count,'is-conflict') : c.team ? t.consistent : t.keep,
                            row(link(t.see,view),c.team ? link(t.edit,()=>editor(c.team)) : link(t.link,()=>bind(c)))];
                    });
                    host.replaceChildren(grid([t.company,t.team,t.region,t.accounts,t.stores,t.match,t.more],data));
                }
            }
            body.append(stats,tabs([['teamTab',t.teamTab],['companyTab',t.companyTab],['unbound',t.unbound+' ('+unbound.length+')']],tab,
                key => {tab=key; term=''; regionFilter='all'; onlyMismatch=false; render();}));
            const find = search(tab==='teamTab'?t.query:t.searchCompany,value=>{term=value; draw();});
            find.value = term;
            const tools = row(find,primary(t.newTeam,()=>editor('')));
            if (tab === 'companyTab') tools.append(toggle(t.mismatch,onlyMismatch,on=>{onlyMismatch=on;draw();}));
            body.append(tools);
            if (tab === 'teamTab') body.append(tabs([['all',t.all],['',t.noRegion],...regions.map(r=>[r,r])],
                regionFilter, key => {regionFilter=key;draw();}));
            body.append(host);
            footer.append(btn(t.close,close));
            draw();
        }
        function bind(company) {
            page(t.selectTeam + ' · ' + company.name,t.teamHint);
            const wrap = div('cfg-tabs');
            for (const name of teamRegions.keys()) wrap.append(btn(name,()=>editor(name,company),'cfg-tab'));
            body.append(wrap);
            footer.append(btn(t.back,render),primary(t.newTeam,()=>editor('',company)));
        }
        function editor(existing, extra) {
            let name = existing, region = teamRegions.get(existing) || '', companyFilter='all', query='';
            const selected = new Set(companies.filter(c => c.team===existing && existing));
            if (extra) selected.add(extra);
            const plan = () => teamPlan(name.trim(),selected,region);
            dirty = () => existing ? !!plan().configured : !!(name.trim() || region || selected.size);
            function edit() {
                page(existing ? t.editTeam : t.newTeam,t.teamHint);
                const input = el('input');
                input.type='text';
                input.maxLength=100;
                input.value=name;
                input.readOnly=!!existing;
                input.setAttribute('aria-label',t.team);
                const error = el('p',t.nameError,'cfg-warn');
                error.hidden = true;
                input.oninput = () => {name=input.value; error.hidden=true; update();};
                const regionPicker = tabs([['',t.noRegion],...regions.map(r=>[r,r])], region, key=>{region=key;update();});
                const find = search(t.searchCompany,value=>{query=value;draw();});
                find.value=query;
                const counter = el('strong',undefined,'cfg-count');
                const preview = primary(t.preview,() => {
                    const clean = name.trim();
                    if (!clean || (!existing && [...teamRegions.keys()].some(n => n.toLowerCase()===clean.toLowerCase()))) {
                        error.hidden=false;
                        input.focus();
                        return;
                    }
                    name=clean;
                    review();
                });
                function update() {
                    const p=plan();
                    counter.textContent=fmt('selectedCompanies',{n:selected.size});
                    preview.disabled = !name.trim() || (!p.configured && !p.changes.length);
                }
                const list = div('cfg-company-options');
                function draw() {
                    list.replaceChildren();
                    for (const company of companies) {
                        const other = company.team && company.team !== existing;
                        if (!matches(company.name,query) || (companyFilter === 'thisTeam' && !selected.has(company)) ||
                            (companyFilter === 'notBound' && company.team) || (companyFilter === 'otherTeam' && !other)) continue;
                        const choice=toggle(company.name,selected.has(company),on=>{
                            if (on) selected.add(company); else selected.delete(company);
                            update();
                            if (companyFilter==='thisTeam') draw();
                        });
                        choice.querySelector('input').disabled=!!other;
                        list.append(row(choice,other ? el('small',fmt('otherBinding',{team:company.team})) : pill(company.team || t.notBound,'is-same')));
                    }
                    if (!list.children.length) list.textContent=t.noMatch;
                }
                body.append(field(t.team,input),error,field(t.region,regionPicker),field(t.company,find),
                    filters(['all','thisTeam','notBound','otherTeam'],companyFilter,key=>{companyFilter=key;draw();}),list);
                footer.append(counter,btn(t.back,()=>guard(render)),preview);
                draw();
                update();
            }
            function review() {
                const {added,removed,changes,details}=plan();
                const version=revision;
                const oldRegion=teamRegions.get(name) || t.noRegion;
                page(t.preview + ' · ' + name,t.teamHint);
                body.append(row(el('strong',t.region),oldRegion+' → '+(region || t.noRegion)),
                    row(el('strong',t.plus+' ('+added.length+')'),tags(added.map(c=>c.name),'is-normal')),
                    row(el('strong',t.minus+' ('+removed.length+')'),tags(removed.map(c=>c.name),'is-conflict')));
                const both=changes.filter(d=>d.teamChanged && d.regionChanged).length;
                body.append(el('p',fmt('impact',{n:changes.length,team:changes.filter(d=>d.teamChanged).length-both,
                    region:changes.filter(d=>d.regionChanged).length-both,both,manual:details.filter(d=>d.manual).length}),'v2-summary'));
                const host=div('cfg-impact');
                function show(key) {
                    const records=details.filter(d=>({changes:d.changed,teamChanges:d.teamChanged,regionChanges:d.regionChanged,
                        manual:d.manual,same:!d.changed})[key]);
                    host.replaceChildren(grid([t.store,t.owner,t.company,t.currentTeam,t.newTeamValue,t.oldRegion,t.newRegion],records.map(d=>[
                        d.item.store.shop_name,d.item.store.owner,companyOf(d.item)?.name,d.old.team,
                        d.teamChanged?pill(name,'is-normal'):name,d.old.region||t.noRegion,
                        d.manual?pill((d.next.region||t.noRegion)+' · '+t.manual,'is-same'):d.next.region||t.noRegion,
                    ])));
                }
                body.append(filters(['changes','teamChanges','regionChanges','manual','same'],'changes',show),host);
                show('changes');
                const save=primary(fmt('sync',{n:changes.length}),()=>{
                    if (revision!==version || [...selected].some(c=>c.team && c.team!==name)) {
                        body.append(el('p',t.conflict,'cfg-warn'));
                        save.disabled=true;
                        return;
                    }
                    removed.forEach(c=>c.team='');
                    added.forEach(c=>c.team=name);
                    teamRegions.set(name,region);
                    changes.forEach(({item,next})=>{
                        item.history[item.history.length-1]=next;
                        repaint(item);
                    });
                    saved(fmt('syncDone',{n:changes.length}));
                });
                footer.append(btn(t.return,edit),save);
            }
            edit();
        }
        render();
    }

    root.querySelectorAll('[data-settings-open]').forEach(button => {
        button.onclick = () => {
            if (viewer) return;
            dirty = () => false;
            ({departments:scopePage,permissions:permissionPage,companies:teamPage})[button.dataset.settingsOpen]();
            dialog.showModal();
            dialog.scrollTop=0;
        };
    });
    function register(candidates, paintOwner) {
        people=candidates;
        repaint=paintOwner;
    }
    return {can,visible,selectable,updateButtons,teamRegions,register,
        viewerDepartment:()=>viewer,
        account:id=>resolve(people.find(account=>account.id===id)),freeName:t.freeAccount};
};
