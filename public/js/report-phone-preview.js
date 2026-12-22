(() => {
    'use strict';

    const cardLayout = matchMedia(
        'screen and (pointer: coarse) and (hover: none) and (max-width: 1200px), ' +
        'screen and (horizontal-viewport-segments: 2)'
    );
    const tables = '.weekly-table, .monthly-table, .op-table, .report-table, .fashion-report-table, ' +
        '.performance-table, .bg-performance-table, .ap-main-table, .fap-main-table, .aas-table, ' +
        '.aad-table, .aps-table, .ad-summary-table, .analysis-table, .statistics-table, .product-statistics-table';
    let cleanups = [];

    function element(tag, text) {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        return node;
    }

    const identity = /^(人员信息|运营信息|运营人员|运营名称|人名|人员|姓名|使用人员|运营账号|运营人|运营姓名|产品名称|商品名称)/;
    const context = /^(统计范围|统计周期|日期|店铺(?:域名|信息|名称)?|绑定店铺(?:域名)?|域名|账号编号|账户编号|运营部门|项目类型|SKU)$/i;
    const keyMetric = /^(?:首单总?|总)?(?:单量|订单量|总量|营业额|业绩|ROI)|^(?:实际|账面|AppLovin)?广告费|^(?:毛利|盈利|利润|盈亏)/i;

    // Resolve positions before filtering columns. A hidden column still occupies a table slot.
    function collect(table) {
        if (!table.getClientRects().length || table.tHead?.rows.length !== 1) return [];
        const headings = Array.from(table.tHead.rows[0].cells);
        if (headings.some(th => th.colSpan !== 1)) return [];
        const labels = headings.map(th => th.getClientRects().length ? th.innerText.trim().replace(/\s+/g, ' ') : '');
        const records = [];
        const sections = Array.from(table.tBodies);
        if (table.tFoot) sections.push(table.tFoot);
        for (const section of sections) {
            const spans = [];
            let position = 0;
            for (const row of section.rows) {
                if (!row.getClientRects().length || row.matches('.collapse,.collapsing')) continue;
                const cells = Array.from(row.cells);
                const total = section === table.tFoot || row.matches('.ap-total-row,.fap-total-row') ||
                    /^(合计|总计|汇总)$/.test(cells[0]?.innerText.trim());
                if (!total && cells.some(cell => cell.colSpan !== 1)) continue;
                const fields = [];
                let next = 0;
                for (let i = 0; i < labels.length; i++) {
                    const carried = spans[i]?.until > position;
                    const cell = carried ? spans[i].cell : cells[next++];
                    if (!cell) return [];
                    if (!carried && cell.rowSpan > 1) spans[i] = {cell, until: position + cell.rowSpan};
                    const label = total && i === 0 ? '合计' : labels[i];
                    if (label && cell.getClientRects().length && !cell.querySelector('table')) {
                        const value = cell.innerText.trim();
                        if (value || cell.querySelector('img')) fields.push({label, value, cell});
                    }
                    i += cell.colSpan - 1;
                }
                if (next !== cells.length) return [];
                if (fields.length) records.push({fields, total, row});
                position++;
            }
        }
        return records.some(record => !record.total) ? records : [];
    }

    function render(record, showTable) {
        const {fields, total, row} = record;
        const card = element('article');
        const head = element('header');
        const title = total ? fields.find(item => item.label === '合计') || {value: '合计'} : fields.find(item => identity.test(item.label)) ||
            fields.find(item => context.test(item.label)) || fields[0];
        const lines = title.value.split(/\n+/);
        head.append(element('strong', lines.shift() || title.label));
        if (lines.length) head.append(element('span', lines.join(' · ')));
        if (total) card.className = 'rp-total';
        const list = element('dl');
        const actions = element('footer');
        for (const {label, value, cell} of fields) {
            const control = cell.querySelector('button[type="button"],a[href]');
            if (control && !total && (/^操作|^查看/.test(label) || /详情|明细/.test(control.innerText))) {
                const action = element('button', control.innerText.trim() || '查看详情');
                action.type = 'button';
                action.onclick = () => {
                    if (control.matches('[data-toggle="collapse"]')) {
                        showTable(row);
                        control.click();
                        return;
                    }
                    // Native inert blocks focus on the original button while its card is shown.
                    wrapper.removeAttribute('inert');
                    try { control.click(); } finally { wrapper.toggleAttribute('inert', !original); }
                };
                actions.append(action);
                if (value === control.innerText.trim()) continue;
            }
            if (cell === title.cell) continue;
            const pair = element('div');
            const name = element('dt', label);
            if (cell.rowSpan > 1) name.append(element('small', '合并 ' + cell.rowSpan + ' 行'));
            const data = element('dd', value || '见原表');
            if (context.test(label)) pair.classList.add('rp-context');
            if (keyMetric.test(label.replace(/\s/g, ''))) pair.classList.add('rp-key');
            if (value.length > 10 || label.length > 13 || value.includes('\n')) pair.classList.add('rp-wide');
            pair.append(name, data);
            list.append(pair);
        }
        card.append(head, list);
        if (actions.childElementCount) card.append(actions);
        return card;
    }

    function mount(table) {
        const wrapper = table.parentElement;
        const panel = element('section');
        panel.className = 'report-phone-preview';
        const bar = element('div');
        const count = element('strong');
        const toggle = element('button');
        toggle.type = 'button';
        const cards = element('div');
        cards.className = 'rp-list';
        bar.append(count, toggle);
        panel.append(bar, cards);
        let original = false;
        function switchView(useTable) {
            original = useTable;
            cards.hidden = original;
            toggle.textContent = original ? '卡片列表' : '查看原表';
            // Keep the report measurable for column selection, sorting and image export.
            wrapper.classList.toggle('rp-source', !original);
            wrapper.toggleAttribute('inert', !original);
        }
        toggle.onclick = () => switchView(!original);
        function showTable(row) {
            switchView(true);
            row.scrollIntoView({block: 'center'});
        }
        function remove() {
            wrapper.classList.remove('rp-source');
            wrapper.removeAttribute('inert');
            panel.remove();
        }
        function refresh() {
            const records = collect(table);
            if (!records.length) {
                remove();
                return;
            }
            const length = records.filter(record => !record.total).length;
            count.textContent = '本页明细 · ' + length + ' 条';
            cards.replaceChildren(...records.map(record => render(record, showTable)));
            if (!panel.isConnected) wrapper.before(panel);
            switchView(original);
        }
        refresh();
        // Ignore the sticky header's scroll transforms.
        const observer = new MutationObserver(changes => {
            if (changes.some(change => change.type !== 'attributes' ||
                change.target.matches('table, tr, th, td, tbody'))) refresh();
        });
        observer.observe(table, {subtree: true, childList: true, characterData: true, attributes: true,
            attributeFilter: ['class', 'rowspan', 'hidden', 'style']});
        return () => { observer.disconnect(); remove(); };
    }

    function sync() {
        for (const dispose of cleanups) dispose();
        cleanups = [];
        if (!cardLayout.matches) return;
        document.querySelectorAll('#pjax-container .content table').forEach(table => {
            if (table.matches(tables) && !table.closest('.modal,[inert]') && !table.parentElement.closest('table')) {
                cleanups.push(mount(table));
            }
        });
    }
    cardLayout.addEventListener('change', sync);
    sync();
})();
