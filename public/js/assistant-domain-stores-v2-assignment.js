// Pure preview calculations. Times are minute-precision Shanghai wall times, sorted oldest first.
window.StoreAssignmentPreview = (() => {
    'use strict';
    const sameOwner = (a, b) => a.id === b.id && a.department === b.department;

    function assign(item, target, at, manualRegion) {
        const history = item.history;
        const current = history.at(-1);
        const plan = {item, history, current, target, result:current, at, kind:'same'};
        const index = history.findIndex(entry => entry.at >= at);
        const exact = history[index]?.at === at;
        const active = index < 0 ? current : history[exact ? index : index - 1];
        if (active && sameOwner(active, target)) {
            if (active === current && manualRegion && current.region !== manualRegion) {
                plan.kind = 'region_only';
                plan.result = {...current, region:manualRegion};
                plan.history = [...history.slice(0, -1), plan.result];
            }
            return plan;
        }
        if (exact) return {...plan, kind:'conflict'};
        const previous = active || current;
        const team = target.team || previous.team;
        const region = target.manual ? manualRegion || previous.region : (target.region ?? previous.region);
        const entry = {...target, at, team, region, event:eventType(target,!active)};
        const next = history.slice();
        next.splice(index < 0 ? next.length : index, 0, entry);
        return {...plan, history:next, result:next.at(-1), kind:index < 0 ? 'normal' : 'history'};
    }

    const eventType = (entry,first) => entry.state === 'unset' || entry.id === 'reserve'
        ? 'clearEvent' : first ? 'initialEvent' : 'transferEvent';

    // Move one boundary, preserving the original event and actor even across other entries.
    function reschedule(history,entry,at,latest) {
        if (!history.includes(entry)) return {error:'stale'};
        if (!at || at > latest) return {error:'time_error'};
        if (entry.at === at) return {error:'unchanged'};
        if (history.some(other=>other.at === at)) return {error:'occupied'};
        const moved = {...entry,at};
        const next = history.map(old=>old === entry ? moved : old).sort((a,b)=>a.at.localeCompare(b.at));
        const changes = [];
        const ends = new Map(next.map((record,i)=>[record,next[i+1]?.at]));
        for (const [index,old] of history.entries()) {
            const updated = old === entry ? moved : old;
            const beforeEnd = history[index+1]?.at, afterEnd = ends.get(updated);
            if (old !== updated || beforeEnd !== afterEnd) changes.push({old,updated,beforeEnd,afterEnd});
        }
        // Compare both timelines over their combined boundaries, including an uncovered first interval.
        const boundaries = [...history.map(record=>record.at),at].sort();
        const impact = [];
        let left = -1, right = -1;
        for (const [i,start] of boundaries.entries()) {
            if (history[left+1]?.at === start) left++;
            if (next[right+1]?.at === start) right++;
            const before = history[left], after = next[right];
            if (before !== after && !(before === entry && after === moved))
                impact.push({start,end:boundaries[i+1],before,after});
        }
        return {next,changes,impact};
    }

    function access(item, mode, departments) {
        const original = item.access;
        const grant = mode === 'grant';
        const delta = departments.filter(id => original.includes(id) !== grant);
        const remaining = grant ? [...original, ...delta] : original.filter(id => !delta.includes(id));
        return {item, original, delta, remaining, lost:original.length > 0 && !remaining.length};
    }

    function initialize({root, rows, selectedRows, create, groups, accounts, settings, refresh, notify, positionPanel, reposition, syncPicker, formatCount}) {
        const ownership = root.querySelector('[data-assignment="assign"]');
        const timeline = root.querySelector('[data-owner-timeline]');
        const {actor, labels:t, fields, states, reserve, inactive, choose, empty} = JSON.parse(ownership.dataset.settings);
        const msg = (key, values) => t[key].replace(/:(\w+)/g, (_, name) => values[name]);
        const now = () => new Date(Date.now() + 8 * 3600000).toISOString().slice(0,16);
        const time = value => value.replace('T',' ');
        const unique = list => [...new Set(list)];
        const element = (tag, text, css) => {
            const node = document.createElement(tag);
            if (text !== undefined) node.textContent = text;
            if (css) node.className = css;
            return node;
        };
        const button = (title, handler) => {
            const node = element('button', title, 'v2-text-action');
            node.type = 'button';
            node.onclick = handler;
            return node;
        };
        function grid(host, titles, data) {
            const table = element('table');
            const head = table.createTHead().insertRow();
            titles.forEach(title => head.append(element('th', title)));
            const body = table.createTBody();
            data.forEach(values => {
                const tr = body.insertRow();
                values.forEach(value => tr.insertCell().append(value || empty));
            });
            host.replaceChildren(table);
        }
        const badges = values => {
            const group = element('div', undefined, 'v2-access-tags');
            if (!values.length) group.textContent = t.none;
            values.forEach(value => group.append(element('span', value)));
            return group;
        };

        const departments = [...create.querySelector('#entry-owner_operation_department').options];
        const regions = [...create.querySelector('#entry-region').options].slice(1).map(option => option.text);
        const assistants = unique(groups.map(group => group[0]));
        const deptName = code => departments.find(option => option.value === code)?.text || empty;
        const teamRegions = settings.teamRegions;
        const staff = groups.map(([, team, name], i) => ({
            id:'staff-' + i, company:i, department:String(i), name, team, region:regions[i], state:'assigned',
        }));
        // Separate mock identities for descendant, disabled and unmapped company cases.
        const candidates = staff.flatMap((account, i) => [
            account,
            {...account, id:'child-' + i, company:i === 0 ? 9 : i, name:msg('sub', {name:t.sub_name + ' ' + (i+1)})},
            {...account, id:'disabled-' + i, name:msg('disabled', {name:t.disabled_name + ' ' + (i+1)})},
        ]);
        candidates.push({id:'unmapped', department:'0', name:settings.freeName, company:7, state:'assigned'});
        const reserveOwner = {id:'reserve', department:'reserve', name:reserve, state:'reserve', manual:true};
        const special = accounts.map((name, i) => ({
            id:'special-' + i, company:6, department:'brush', name, state:['brush','reserve','left'][i],
            manual:true, team:create.dataset.brush,
        }));
        candidates.push(...special);
        settings.register(candidates, paintOwner);
        candidates.forEach(account => {
            const option = new Option(account.name, account.id);
            option.dataset.department = account.department;
            create.querySelector('#entry-owner_user').add(option);
        });
        const ownerLabel = entry => entry.name || states.unset;
        const status = (kind, label) => element('span', label, 'v2-outcome is-' + kind);
        const cell = (item, key) => item.group.querySelector('[data-column="' + key + '"]');
        function paintAccess(item) {
            item.store.access = item.access.join(' / ') || t.none;
            cell(item,'access').replaceChildren(badges(item.access));
        }
        function paintOwner(item) {
            item.history.forEach((entry,i)=>{
                entry.actor ??= actor;
                entry.event ??= eventType(entry,i === 0);
            });
            const current = item.history.at(-1);
            const store = item.store;
            Object.assign(store, {
                dept:deptName(current.department), owner:ownerLabel(current), since:time(current.at),
                team:current.team, region:current.region || t.no_region, owner_assignment:current.state,
            });
            for (const key of ['dept','team','since','region']) cell(item,key).textContent = store[key] || empty;
            cell(item,'owner_assignment').textContent = states[current.state];
            cell(item,'owner').replaceChildren(button(store.owner, () => openHistory(item)));
            if (store.order_alert === 'pending' && !['reserve','brush','unset'].includes(current.state)) {
                store.order_alert = 'inactive';
                cell(item,'order_alert').replaceChildren(element('span', inactive, 'store-v2-muted'));
            }
        }
        rows.forEach((item, i) => {
            const index = i % groups.length;
            const store = item.store;
            const active = {
                assigned:i === 12 ? candidates.find(a => a.id === 'unmapped') : staff[index], left:special[2], brush:special[0], reserve:special[1],
                unset:{id:'unset', department:null, state:'unset'},
            }[store.owner_assignment];
            const previous = staff[(index + 1) % staff.length];
            item.history = [
                {...previous, actor:store.last_operator, at:'2026-01-01T00:00'},
                {...active, actor:store.last_operator, team:i === 14 ? groups[0][1] : active.team || store.team, region:store.team ? regions[index] : '',
                    at:'2026-11-' + String(1 + i % 28).padStart(2, '0') + 'T09:00'},
            ];
            item.access = [store.department];
            if (i % 3 === 0) item.access.push(assistants[(assistants.indexOf(store.department)+1) % assistants.length]);
            paintOwner(item);
            paintAccess(item);
        });

        const editor = root.querySelector('[data-owner-time]');
        const getTime = selector=>editor.querySelector(selector);
        const input = getTime('[type="datetime-local"]'), ackTime = getTime('[type="checkbox"]');
        const saveTime = getTime('[data-save-time]');
        const canMove = item=>settings.can('assign') && settings.visible(item) && rows.includes(item);
        const period = (start,end)=>time(start)+' → '+(end ? time(end) : t.present);
        const describe = entry=>entry ? ownerLabel(entry)+' · '+deptName(entry.department) : t.uncovered;
        editor.querySelectorAll('[data-dismiss]').forEach(el=>el.onclick=()=>editor.close());
        function changeTime(item,entry,redraw) {
            if (!canMove(item)) return;
            const original = item.history.slice();
            const message = getTime('#owner-time-message');
            const preview = getTime('[data-time-preview]');
            getTime('h3').textContent = t.timeTitle+' · '+item.store.shop_name;
            getTime('[data-time-owner]').textContent = ownerLabel(entry);
            getTime('[data-original-time]').textContent = time(entry.at);
            input.value = entry.at;
            let reviewed;
            function calculate() {
                input.max = now();
                if (!canMove(item) || original.length !== item.history.length ||
                    original.some((record,i)=>record !== item.history[i])) return {error:'stale'};
                if (!input.validity.valid || input.value.length !== 16) return {error:'time_error'};
                return reschedule(original,entry,input.value,input.max);
            }
            function render() {
                const plan = calculate();
                reviewed = plan.error ? null : input.value;
                saveTime.disabled = true;
                ackTime.checked = false;
                ackTime.disabled = preview.hidden = !!plan.error;
                message.className = plan.error && plan.error !== 'unchanged' ? 'rec-error' : 'time-note';
                message.textContent = plan.error ? t[plan.error] : t.clearTime;
                if (plan.error) return;
                const warning = getTime('[data-owner-change]');
                const before = original.at(-1), after = plan.next.at(-1);
                warning.hidden = sameOwner(before,after);
                warning.textContent = msg('ownerChanged',{before:ownerLabel(before),after:ownerLabel(after)});
                grid(getTime('[data-time-impact]'),[t.impact,t.before,t.after],
                    plan.impact.map(({start,end,before,after})=>[period(start,end),describe(before),describe(after)]));
                grid(getTime('[data-time-comparison]'),[t.owner,t.before,t.after],
                    plan.changes.map(({old,updated,beforeEnd,afterEnd})=>[
                        old === entry ? status('history',ownerLabel(old)) : ownerLabel(old),
                        period(old.at,beforeEnd),period(updated.at,afterEnd)]));
            }
            input.oninput = render;
            input.onchange = ()=>{ if (reviewed !== input.value) render(); };
            ackTime.onchange = ()=>{ saveTime.disabled = !ackTime.checked || reviewed !== input.value; };
            saveTime.onclick = ()=>{
                if (!editor.open || !ackTime.checked || saveTime.disabled) return;
                const plan = calculate();
                if (plan.error || reviewed !== input.value) return render();
                saveTime.disabled = true;
                item.extra = [
                    [t.since+' · '+describe(entry),time(entry.at),time(input.value)],
                    ...plan.changes.map(({old,updated,beforeEnd,afterEnd})=>[
                        t.interval+' · '+describe(old),period(old.at,beforeEnd),period(updated.at,afterEnd)]),
                    ...plan.impact.map(({start,end,before,after})=>[
                        t.impact+' · '+period(start,end),describe(before),describe(after)]),
                ];
                item.history = plan.next;
                paintOwner(item);
                refresh('reschedule');
                editor.close();
                redraw();
                notify(msg('timeSaved',{name:item.store.shop_name}));
            };
            render();
            editor.showModal();
            editor.scrollTop = 0;
            input.focus();
        }

        function historyTable(item,host,history,redraw,highlight,logLabels) {
            const editable = redraw && canMove(item);
            const headers = [t.event,t.owner,t.dept,t.since,t.end,t.operator];
            if (logLabels) headers.push(logLabels.status);
            if (editable) headers.push(t.action);
            grid(host,headers,history.map((entry,i)=> {
                const values = [t[entry.event || eventType(entry,i === 0)],
                    highlight === entry.at ? status('history',ownerLabel(entry)) : ownerLabel(entry),
                    deptName(entry.department),time(entry.at),history[i+1] ? time(history[i+1].at) : t.present,
                    entry.actor || actor];
                if (logLabels) values.push(history[i+1] ? logLabels.past : logLabels.current);
                if (editable) values.push(button(t.changeTime,()=>changeTime(item,entry,redraw)));
                return values;
            }).reverse());
        }

        function openHistory(item, plan) {
            timeline.querySelector('h3').textContent = t.timeline + ' · ' + item.store.shop_name;
            const host = timeline.querySelector('[data-history-body]');
            host.replaceChildren();
            function section(history, title) {
                if (title) host.append(element('h4', title));
                const table = element('div', undefined, 'v2-grid');
                historyTable(item,table,history,plan ? null : ()=>openHistory(item),plan?.at);
                host.append(table);
            }
            section(item.history, plan ? t.before : '');
            if (plan) section(plan.history, t.after);
            if (!timeline.open) timeline.showModal();
            timeline.scrollTop = 0;
        }
        timeline.querySelectorAll('[data-dismiss]').forEach(node => node.onclick = () => timeline.close());

        const dept = ownership.querySelector('#assign-dept');
        const person = ownership.querySelector('#assign-owner');
        const area = ownership.querySelector('#assign-region');
        const team = ownership.querySelector('#assign-team');
        const when = ownership.querySelector('#assign-time');
        const hint = ownership.querySelector('[data-hint]');
        const inputs = [dept, person, area];
        const target = () => dept.value === 'reserve' ? reserveOwner : settings.account(person.value);
        departments.forEach(option => dept.add(option.cloneNode(true)));
        person.add(new Option(choose, ''));
        candidates.forEach(account => person.add(new Option(account.name, account.id)));
        area.add(new Option(t.no_region, ''));
        regions.forEach(name => area.add(new Option(name,name)));
        inputs.forEach(input => { input.dataset.filterMultiselect = ''; });
        window.ErpAssistantFilterMultiselect.initialize(ownership, {dynamic:true});
        inputs.forEach(input => {
            const picker = input.nextElementSibling;
            const summary = picker.querySelector('summary');
            const search = picker.querySelector('input[type="search"]');
            summary.setAttribute('aria-labelledby', 'caption-' + input.id + ' ' + summary.id);
            if (input === area) {
                search.hidden = true;
                picker.querySelector('.flt-picker-actions').hidden = true;
            }
            picker.addEventListener('toggle', () => {
                if (picker.open) positionPanel(picker);
                else {
                    search.value = '';
                    picker.classList.remove('is-positioned');
                }
            });
        });
        ownership.addEventListener('scroll', reposition);
        let targets = [];
        function updateRegionOnly() {
            const same = target() && targets.every(item => sameOwner(item.history.at(-1),target()));
            const only = same && !area.disabled && area.value && targets.some(item => item.store.region !== area.value);
            when.disabled = !!only;
            when.required = !only;
            when.closest('[data-entry]').querySelector('b').hidden = !!only;
            ownership.querySelector('[data-now]').disabled = !!only;
            hint.textContent = only ? t.time_only : t.time_hint;
        }
        function updateLinked() {
            const account = target();
            const manual = ['reserve','brush'].includes(dept.value);
            when.value = '';
            area.disabled = !manual;
            team.value = account ? account.team || t.keep_team : '';
            const defaults = unique(targets.map(item => teamRegions.get(item.store.team) || ''));
            area.options[0].text = manual ? t.keep : (account && !account.team && defaults.length > 1 ? t.by_team : t.no_region);
            area.value = manual || !account ? '' : account.team ? account.region : (defaults.length === 1 ? defaults[0] : '');
            syncPicker(area);
        }
        function updateDepartment() {
            person.disabled = !dept.value || dept.value === 'reserve';
            person.selectedIndex = 0;
            person.options[0].text = dept.value === 'reserve' ? reserve : choose;
            person.closest('[data-entry]').querySelector('b').hidden = person.disabled;
            candidates.forEach((account, i) => { person.options[i+1].disabled = account.department !== dept.value; });
            syncPicker(person);
        }
        dept.addEventListener('change', updateDepartment);
        person.addEventListener('change', updateLinked);
        area.addEventListener('change', updateRegionOnly);
        ownership.querySelector('[data-now]').onclick = () => { when.value = when.max = now(); };

        function ownerReview(dialog, plans) {
            const count = kind => plans.filter(plan => plan.kind === kind).length;
            const conflicts = plans.filter(plan => plan.kind === 'conflict');
            const backdated = count('history') > 0;
            dialog.querySelector('.v2-summary').textContent = (when.disabled ? '' : t.since + ' ' + time(when.value) + ' · ') +
                msg('owner_summary', {total:plans.length, normal:count('normal'), history:count('history'),
                    region:count('region_only'), same:count('same'), conflict:conflicts.length});
            const change = (a,b) => a === b ? a : (a || t.no_region) + ' → ' + (b || t.no_region);
            grid(dialog.querySelector('[data-diff]'),
                [fields.shop_name,t.old,t.new,t.current,fields.team,t.region,t.result,t.timeline],
                plans.map(plan => {
                    const {item, current, target, result, kind} = plan;
                    const old = item.history.filter(entry => entry.at <= plan.at).at(-1);
                    return [item.store.shop_name,old ? ownerLabel(old) : empty,ownerLabel(target),ownerLabel(result),
                        change(current.team,result.team),change(current.region,result.region),
                        status(kind, kind === 'region_only' ? t.region_only : t[kind]),
                        button(t.view, () => openHistory(item, plan))];
                }));
            const caution = dialog.querySelector('[data-caution]');
            caution.hidden = !backdated && !conflicts.length;
            caution.querySelector('label').hidden = !!conflicts.length;
            caution.querySelector('p').textContent = conflicts.length
                ? t.conflict_note + ' ' + conflicts.map(plan => plan.item.store.shop_name).join(' / ') : t.owner_note;
            return {count:plans.length - count('same') - conflicts.length, blocked:!!conflicts.length, ack:backdated};
        }

        function accessReview(dialog, plans, mode) {
            const changed = plans.filter(plan => plan.delta.length);
            const lost = changed.filter(plan => plan.lost);
            dialog.querySelector('.v2-summary').textContent = msg('access_summary', {
                total:plans.length, mode:t[mode], count:changed.length, same:plans.length - changed.length,
            });
            grid(dialog.querySelector('[data-diff]'), [fields.shop_name,t.original,mode === 'grant' ? t.added : t.removed,t.remaining,t.result],
                plans.map(plan => [plan.item.store.shop_name, badges(plan.original), badges(plan.delta), badges(plan.remaining),
                    plan.lost ? status('conflict', t.lost) : plan.delta.length ? status(mode,t[mode]) : status('same', t.same)]));
            const caution = dialog.querySelector('[data-caution]');
            caution.hidden = !lost.length;
            caution.querySelector('p').textContent = msg('danger', {count:lost.length}) + ' ' + lost.map(plan => plan.item.store.shop_name).join(' / ');
            return {count:changed.length, blocked:false, ack:!!lost.length};
        }

        root.querySelectorAll('[data-assignment]').forEach(dialog => {
            const ownerMode = dialog === ownership;
            const get = selector => dialog.querySelector(selector);
            const opener = root.querySelector('[data-operation="' + dialog.dataset.assignment + '"]');
            const title = get('h3').textContent;
            const preview = get('[data-review-button]');
            const back = get('[data-return]');
            const commit = get('[data-commit]');
            const ack = get('[data-ack]');
            const error = get('[data-error]');
            const mode = () => ownerMode ? 'assign' : get('[name="access-action"]:checked').value;
            const selectedDepts = () => [...dialog.querySelectorAll('[data-departments] input:checked')].map(node => node.value);
            let plans = [], guard = null;
            function updateAccess() {
                const selected = selectedDepts();
                const count = targets.filter(item => access(item, mode(), selected).delta.length).length;
                get('[data-affected]').textContent = msg('affected', {departments:selected.length,count});
                get('.v2-ownership-note').textContent = t[mode() + '_hint'];
                preview.disabled = !selected.length;
                dialog.classList.toggle('is-revoke', mode() === 'revoke');
            }
            function setupAccess() {
                get('[value="grant"]').checked = true;
                const container = get('[data-departments]');
                container.replaceChildren();
                assistants.forEach(name => {
                    const label = element('label');
                    const input = element('input');
                    input.type = 'checkbox';
                    input.value = name;
                    const count = targets.filter(item => item.access.includes(name)).length;
                    label.append(input,element('span',name + '  ' + count + '/' + targets.length));
                    container.append(label);
                });
                updateAccess();
            }
            if (!ownerMode) {
                get('[data-configure]').addEventListener('change', updateAccess);
                for (const key of ['all','none']) get('[data-' + key + ']').onclick = () => {
                    dialog.querySelectorAll('[data-departments] input').forEach(node => { node.checked = key === 'all'; });
                    updateAccess();
                };
            }
            function changeStep(review) {
                get('[data-configure]').hidden = preview.hidden = review;
                get('[data-review]').hidden = back.hidden = commit.hidden = !review;
                get('h3').textContent = review ? (ownerMode ? t.owner_review : t.access_review) : title;
                error.hidden = true;
                ack.checked = false;
                get('details').open = false;
                dialog.querySelectorAll('details[open]').forEach(picker => { picker.open = false; });
                dialog.scrollTop = 0;
            }
            const allowed = ()=>ownerMode ? settings.can('assign') : !settings.viewerDepartment();
            function currentSelection() {
                const selected = selectedRows();
                return targets.length === selected.length && targets.every((item,i)=>
                    selected[i] === item && settings.visible(item) && rows.includes(item));
            }
            function ready() {
                return allowed() && currentSelection() && (!ownerMode || settings.selectable(dept.value)) && guard && guard.count > 0 && !guard.blocked && (!guard.ack || ack.checked);
            }
            function warn(value) {
                notify(value, true);
                error.textContent = value;
                error.hidden = false;
                error.scrollIntoView({block:'center'});
            }
            opener.onclick = () => {
                if (!allowed()) return;
                targets = selectedRows();
                if (!targets.length) return;
                changeStep(false);
                guard = null;
                plans = [];
                get('.v2-names summary').textContent = formatCount(targets.length);
                const columns = ownerMode ? [t.owner,t.dept,fields.team,t.region,t.since] : [fields.department,t.access];
                grid(get('.v2-names .v2-grid'), [fields.shop_name,...columns], targets.map(({store,access}) =>
                    ownerMode ? [store.shop_name,store.owner,store.dept,store.team,store.region,store.since]
                        : [store.shop_name,store.department,badges(access)]));
                if (ownerMode) {
                    get('.v2-totals').replaceChildren(...Object.entries(states).map(([code,label]) =>
                        status(code, label + '  ' + targets.filter(({store}) => store.owner_assignment === code).length)));
                    dept.value = '';
                    syncPicker(dept);
                    when.max = now();
                    preview.disabled = false;
                } else setupAccess();
                dialog.showModal();
                dialog.scrollTop = 0;
                if (targets.length > 100) {
                    preview.disabled = true;
                    warn(t.limit);
                }
            };
            get('[data-configure]').addEventListener('change', () => { error.hidden = true; });
            dialog.querySelectorAll('[data-dismiss]').forEach(node => node.onclick = () => dialog.close());
            back.onclick = () => { guard = null; changeStep(false); };
            ack.onchange = () => { commit.disabled = !ready(); };
            preview.onclick = () => {
                if (!allowed() || !currentSelection()) return;
                if (!targets.length || targets.length > 100) return warn(t.limit);
                if (ownerMode) {
                    const account = target();
                    if (!account || !settings.selectable(dept.value) || account.department !== dept.value) return warn(t.choose_error);
                    when.max = now();
                    if (!when.disabled && (!when.value || !when.validity.valid || when.value > when.max)) return warn(t.time_error);
                    plans = targets.map(item => {
                        const value = !account.team && !account.manual
                            ? {...account, region:teamRegions.get(item.store.team) || ''} : account;
                        return assign(item, value, when.disabled ? item.history.at(-1).at : when.value, area.disabled ? '' : area.value);
                    });
                    guard = ownerReview(dialog, plans);
                } else {
                    const selected = selectedDepts();
                    if (!selected.length) return;
                    plans = targets.map(item => access(item, mode(), selected));
                    guard = accessReview(dialog, plans, mode());
                }
                changeStep(true);
                commit.textContent = msg(mode() + '_apply', {count:guard.count});
                commit.disabled = !ready();
            };
            commit.onclick = () => {
                if (!ready()) return;
                for (const plan of plans) {
                    if (ownerMode && plan.kind !== 'same') {
                        plan.item.history = plan.history;
                        paintOwner(plan.item);
                    } else if (!ownerMode && plan.delta.length) {
                        plan.item.access = plan.remaining;
                        paintAccess(plan.item);
                    }
                }
                const message = msg(mode() + '_done', {count:guard.count});
                guard = null;
                dialog.close();
                notify(message);
                refresh(ownerMode ? 'assign' : 'authorize');
            };
        });
        return {historyTable, paintOwner, paintAccess, reserveOwner, ownerLabel, deptName};
    }
    return {initialize, assign, access, reschedule};
})();
