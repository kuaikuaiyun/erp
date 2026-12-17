'use strict';
// Page-local import preview. Read only mapped cells, never render file markup or evaluate formulas.
window.initializeStoreImport = function ({dialog,create,rows,settings,records,assignment,notify}) {
    const {text:t,empty,fields,headers,required,aliases,options,oldStatus} = JSON.parse(dialog.dataset.importConfig);
    const keys = Object.keys(fields);
    const sensitive = new Set(['shopify_client_id','shopify_client_secret','xshoppy_api_key','xshoppy_password',
        'shopline_app_token','nbc_app_token','shopyy_app_token']);
    const get = selector=>dialog.querySelector(selector);
    const file = get('input[type=file]'), drop = get('.v2-drop'), status = get('[data-import-status]');
    const preview = get('[data-sample]'), tabs = get('[data-import-tabs]'), grid = get('[data-import-grid]');
    const submit = get('button[type=submit]'), submitText = submit.textContent;
    const fmt = (key,data)=>t[key].replace(/:(\w+)/g,(_,name)=>data[name]);
    const norm = value=>String(value ?? '').trim().toLowerCase();
    const identity = values=>JSON.stringify([norm(values.shop_name),norm(values.domain)]);
    const node = (tag,text)=>{
        const el = document.createElement(tag);
        if (text != null) el.textContent = text;
        return el;
    };
    const availableDepartments = ()=>[...create.querySelector('#entry-owner_operation_department').options]
        .filter(op=>op.value && settings.selectable(op.value));
    const people = ()=>[...create.querySelector('#entry-owner_user').options].filter(op=>op.value)
        .map(op=>settings.account(op.value)).filter(person=>person && settings.selectable(person.department));
    function template() {
        if (!dialog.open || !settings.can('import')) return;
        const lists = {};
        for (const key of ['site_builder','domain_check_status','email_bound','project','erp','credit_card',
            'wallet','paypal','other_payment','shop_status','operation_department_id','owner_user_id']) {
            let values;
            if (key === 'erp') values = [...create.querySelectorAll('[name="erp[]"]')].map(input=>input.value);
            else if (key === 'operation_department_id') values = settings.can('assign') ? availableDepartments().map(op=>op.text) : [];
            else if (key === 'owner_user_id') values = settings.can('assign') ? people().map(p=>p.name) : [];
            else values = [...create.querySelector('#entry-'+key).options].filter(op=>op.value).map(op=>op.text);
            lists[keys.indexOf(key)] = [...new Set(values)];
        }
        window.StorePreviewWorkbook.download(dialog.dataset.templateName,Object.values(headers),[],lists,{'domain_expires_at':keys.indexOf('domain_expires_at'),'plan_expires_at':keys.indexOf('plan_expires_at')});
    }
    get('[data-template]').onclick = template;
    function dateValue(raw,epoch1904) {
        if (typeof raw === 'number') {
            const date = XLSX.SSF.parse_date_code(raw,{date1904:epoch1904});
            if (!date) return '';
            raw = [date.y,date.m,date.d].join('-');
        }
        const parts = String(raw).trim().match(/^(\d{4})[-/.年](\d{1,2})[-/.月](\d{1,2})日?(?:[ T]00:00(?::00)?)?$/);
        if (!parts) return '';
        const iso = parts[1]+'-'+parts[2].padStart(2,'0')+'-'+parts[3].padStart(2,'0');
        const date = new Date(iso+'T00:00:00Z');
        return Number.isFinite(date.valueOf()) && date.toISOString().slice(0,10) === iso ? iso : '';
    }
    function resolveOwner(values,departments,accounts,errors) {
        const ref = norm(values.owner_user_id), dept = norm(values.operation_department_id);
        delete values.owner_user_id;
        delete values.operation_department_id;
        const blank = {id:'unset',department:null,state:'unset'};
        if (!ref && !dept) return blank;
        if (!settings.can('assign')) {
            errors.push(t.noAssign);
            return blank;
        }
        const matches = departments.filter(op=>[norm(op.value),norm(op.text)].includes(dept));
        const code = matches[0]?.value;
        if (code === 'reserve' && (!ref || ref === norm(assignment.reserveOwner.name))) return assignment.reserveOwner;
        const candidates = accounts.filter(p=>p.department === code && [norm(p.id),norm(p.name)].includes(ref));
        if (matches.length !== 1 || candidates.length !== 1) {
            errors.push(t.ownerError);
            return blank;
        }
        const account = candidates[0];
        if (values.team && account.team && norm(values.team)!==norm(account.team)) errors.push(t.teamError);
        return account;
    }
    const headerMap = new Map();
    for (const key of keys) {
        for (const label of [key,fields[key],headers[key],aliases[key]]) if (label) headerMap.set(norm(label),key);
    }
    headerMap.set(norm(oldStatus),'domain_check_status');
    function parse(buffer,csv) {
        let source = buffer;
        if (csv) {
            try { source = new TextDecoder('utf-8',{fatal:true}).decode(buffer); }
            catch { source = new TextDecoder('gb18030').decode(buffer); }
        }
        const book = XLSX.read(source,{type:csv?'string':'array',sheets:0,raw:true,cellHTML:false,cellText:false});
        const sheet = book.Sheets[book.SheetNames[0]];
        if (!sheet) throw new Error();
        const columns = new Map(), duplicates = [], rowNumbers = new Set();
        let ignored = false;
        for (const address of Object.keys(sheet)) {
            if (address.startsWith('!')) continue;
            const {r,c} = XLSX.utils.decode_cell(address);
            if (r !== 0) { rowNumbers.add(r); continue; }
            const title = norm(sheet[address].v);
            if (!title) continue;
            const key = headerMap.get(title);
            if (!key) { ignored = true; continue; }
            if (columns.has(key)) duplicates.push(fields[key]);
            columns.set(key,XLSX.utils.encode_col(c));
        }
        const missing = required.filter(key=>!columns.has(key)).map(key=>fields[key]);
        const problems = [];
        if (duplicates.length) problems.push(fmt('repeated',{fields:duplicates.join(' / ')}));
        if (missing.length) problems.push(fmt('missing',{fields:missing.join(' / ')}));
        if (problems.length) return {error:problems.join(' · ')};
        const existing = new Set(rows.map(item=>identity(item.store))), seen = new Map();
        const departments = availableDepartments(), accounts = people();
        const entries = [], email = node('input');
        email.type = 'email';
        const limits = {shop_name:100,domain:191,email:191,site_builder:100,project:100,user_name:100,
            store_prefix:100,tongtu_prefix:100,shop_login_url:2048,remark:2000,credit_card:100,wallet:100,
            paypal:100,other_payment:100,payment_card:255};
        for (const index of [...rowNumbers].sort((a,b)=>a-b)) {
            const line = index+1, values = {}, errors = [], invalid = new Set();
            let populated = false;
            for (const key of keys) {
                if (sensitive.has(key)) continue;
                const cell = columns.has(key) ? sheet[columns.get(key)+line] : null;
                const raw = cell?.v ?? '';
                values[key] = String(raw).trim();
                if (cell?.f) {
                    if (!errors.includes(t.formula)) errors.push(t.formula);
                    values[key] = '';
                }
                if (cell?.t === 'e') invalid.add(key);
                if (!values[key]) continue;
                populated = true;
                if (values[key].length > limits[key]) invalid.add(key);
                if (key.endsWith('_expires_at')) {
                    const date = dateValue(raw,!!book.Workbook?.WBProps?.date1904);
                    if (date && date >= '2000-01-01' && date <= '2100-12-31') values[key] = date;
                    else errors.push(fields[key]+' · '+t.date_error);
                }
                if (options[key]) {
                    let code = norm(values[key]);
                    if (key === 'email_bound') {
                        if (['true','1'].includes(code)) code = 'yes';
                        if (['false','0'].includes(code)) code = 'no';
                    }
                    const match = Object.entries(options[key]).find(([id,label])=>id === code || norm(label) === code);
                    if (!match) invalid.add(key);
                    else values[key] = match[0];
                }
            }
            if (!populated && !errors.length && !invalid.size) continue;
            if (entries.length >= 2000) return {error:t.too_many_records};
            const absent = required.filter(key=>!values[key]).map(key=>fields[key]);
            if (absent.length) errors.push(fmt('required',{fields:absent.join(' / ')}));
            email.value = values.email;
            if (!email.validity.valid) invalid.add('email');
            values.erp = [...new Set(values.erp.split(/[,，;；、/\n]/).map(v=>v.trim()).filter(Boolean))];
            if (values.erp.length > 20 || values.erp.some(v=>v.length>100)) invalid.add('erp');
            if (invalid.size) errors.push(fmt('invalid',{fields:[...invalid].map(key=>fields[key]).join(' / ')}));
            const department = values.operation_department_id, owner = values.owner_user_id;
            const account = resolveOwner(values,departments,accounts,errors);
            const id = identity(values);
            let result = 'valid', reason = '';
            if (errors.length) { result = 'error'; reason = errors.join(' · '); }
            else if (existing.has(id)) { result = 'duplicate'; reason = t.existing; }
            else if (seen.has(id)) { result = 'duplicate'; reason = fmt('sameFile',{row:seen.get(id)}); }
            else seen.set(id,line);
            entries.push({line,values,account,owner,department,result,reason});
        }
        return entries.length ? {entries,ignored} : {error:t.empty};
    }
    let revision = 0, entries = [];
    function reset() {
        revision++;
        entries = [];
        status.textContent = '';
        status.classList.remove('rec-error');
        preview.hidden = submit.disabled = true;
        submit.textContent = submitText;
        grid.replaceChildren();
        tabs.replaceChildren();
        drop.classList.remove('is-over');
    }
    function counts() {
        const summary = {all:entries.length,valid:0,duplicate:0,error:0};
        for (const row of entries) summary[row.result]++;
        return summary;
    }
    function show() {
        const summary = counts();
        const table = node('table'), head = table.createTHead().insertRow(), body = table.createTBody();
        for (const label of [t.line,fields.shop_name,fields.domain,aliases.operation_department_id,aliases.owner_user_id,t.result,t.reason])
            head.append(node('th',label));
        for (const row of entries) {
            const tr = body.insertRow();
            tr.dataset.result = row.result;
            for (const value of [row.line,row.values.shop_name,row.values.domain,row.department,row.account.name || row.owner,t[row.result],row.reason])
                tr.append(node('td',value || empty));
        }
        grid.replaceChildren(table);
        for (const [key,count] of Object.entries(summary)) {
            const tab = node('button',t[key]+' ('+count+')');
            tab.type = 'button';
            tab.className = 'flt-btn';
            tab.setAttribute('aria-pressed',String(key === 'all'));
            tab.onclick = ()=>{
                for (const el of tabs.children) el.setAttribute('aria-pressed',String(tab === el));
                for (const tr of body.rows) tr.hidden = key !== 'all' && tr.dataset.result !== key;
                grid.scrollTop = 0;
            };
            tabs.append(tab);
        }
        preview.hidden = false;
        submit.disabled = !summary.valid;
        submit.textContent = fmt('confirm',{count:summary.valid});
    }
    async function read(files) {
        if (!dialog.open || !settings.can('import')) return;
        reset();
        const token = revision, selected = files[0];
        if (!selected) return;
        const fail = message=>{
            status.textContent = message;
            status.classList.add('rec-error');
        };
        if (files.length!==1 || !/\.(csv|xlsx?)$/i.test(selected.name) || !selected.size || selected.size>10485760)
            return fail(dialog.dataset.invalid);
        status.textContent = t.loading;
        try {
            const buffer = await selected.arrayBuffer();
            if (token !== revision || !dialog.open) return;
            const result = parse(buffer,/\.csv$/i.test(selected.name));
            if (result.error) return fail(result.error);
            entries = result.entries;
            status.textContent = selected.name+(result.ignored ? ' · '+t.ignored : '');
            show();
        } catch {
            if (token === revision) { reset(); fail(t.corrupt); }
        }
    }
    dialog.ondragover = event=>event.preventDefault();
    dialog.ondrop = event=>{
        event.preventDefault();
        read(event.dataTransfer.files);
    };
    file.onchange = ()=>{ read(file.files); file.value = ''; };
    drop.ondragover = event=>{ event.preventDefault(); drop.classList.add('is-over'); };
    drop.ondragleave = ()=>drop.classList.remove('is-over');
    dialog.addEventListener('close',reset);
    reset();
    function commit() {
        if (!dialog.open || submit.disabled || !settings.can('import')) return;
        const summary = counts();
        if (!summary.valid) return;
        submit.disabled = true;
        const shown = records.importStores(entries.filter(entry=>entry.result === 'valid'));
        dialog.close();
        const hidden = summary.valid-shown;
        notify(fmt('done',{ok:summary.valid,dup:summary.duplicate,bad:summary.error})+
            (hidden ? ' '+fmt('hidden',{count:hidden}) : ''));
    }
    return {commit};
};
