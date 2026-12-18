(() => {
    'use strict';

    const config = JSON.parse(document.currentScript.dataset.reportConfig);
    const {kind, formula, misc, coefficient} = config;
    const appLovin = kind.startsWith('applovin-');
    const dashboard = kind === 'fashion-dashboard';
    const subscription = kind.startsWith('subscription');
    const rules = new Map();
    const normalize = value => value.replace(/\s+/g, '').replaceAll('／', '/')
        .replace(/[（(](?:[$¥￥]|RMB|USD|RMB\/USD|元|单)[）)]/gi, '');
    function rule(labels, description) {
        for (const key of labels.split('|')) rules.set(normalize(key), description);
    }

    rule('订单量|订单总量|单量', '按本报表的时间、店铺及人员范围统计符合条件的订单数，商品件数不计入单量。');
    rule('营业额|总业绩|业绩|筛选期间营业额|当天营业额', config.transaction
        ? '汇总符合条件的订单金额。NBC / ShopYY 按已付款订单实际交易金额统计，缺少有效交易金额时只计单量。'
        : '将当前统计范围内符合条件的订单营业额相加。');
    rule('客单价', '营业额 ÷ 订单量');
    rule('出单店铺', '按有订单的店铺 ID 去重计数。');
    rule('绑定店铺数', '按店铺域名去重统计当前筛选范围内的绑定店铺。');
    rule('入职天数', '入职天数 = 报表日期与入职日期相差天数 + 1，最少 1 天。');
    rule('店铺数量', '汇总各运营人员名下参与统计的店铺数量。');
    rule('运营人数', '统计当前筛选范围内的运营人员数量。');
    rule('账面广告费', '汇总审核通过的广告明细中的账面消耗，不含广告服务费。');
    rule('广告费|实际广告费|AppLovin广告费|当天广告费|筛选期间广告费', appLovin
        ? '合计当前统计范围内归属该账号或店铺的 AppLovin 广告消耗。'
        : dashboard ? '汇总已审核提报的实际广告费，包含服务费，待审核不计入。'
            : '汇总计入报表的实际广告费。每笔实际广告费 = 账面消耗 + 手续费。');
    rule('服务费|广告服务费', dashboard ? '汇总广告明细中已记录的手续费，已包含在实际广告费内。' : '实际广告费 − 账面广告费');
    rule('手续费', '账面广告费 × 结算系数');
    rule('杂费', formula?.misc_exchange_rate ? '美元杂费 = 人民币杂费 ÷ ' + formula.misc_exchange_rate + '，按运营人员和日期分别折算后合计。' : '汇总人民币杂费。美元金额优先使用助理录入时的折算金额，历史提报杂费按项目汇率折算。');
    rule('广告费＋杂费|总成本', '实际广告费 + 折合美元的杂费');
    rule('总ROI|ROI', misc ? '营业额 ÷（实际广告费 + 折合美元的杂费）' : (subscription ? '首单营业额' : '营业额') + ' ÷ 实际广告费');
    rule('各媒体/广告费|各媒体/账面广告费|各媒体/实际广告费', '按广告媒体分组，分别合计对应的广告消耗。');
    if (formula) {
        const fee = Number((formula.store_fee_rate * 100).toFixed(6)) + '%';
        const margin = Number((formula.gross_margin_rate * 100).toFixed(6)) + '%';
        rule('店铺手续费', '营业额 × ' + fee);
        rule('盈利', '（营业额 × ' + margin + ' − 实际广告费 − 营业额 × ' + fee + '）× ' + formula.usd_to_rmb_rate + ' − 人民币杂费');
    }
    if (coefficient) {
        rule('计算结果|盈亏|每日盈亏|期间盈亏|盈亏结果', (subscription ? '首单营业额' : '营业额') + ' ÷ ' + coefficient + ' − 实际广告费' + (misc ? ' − 折合美元的杂费' : ''));
        rule('筛选期间计算结果', '各运营人员的区间计算结果相加。每人按营业额 ÷ ' + coefficient + ' − 实际广告费' + (misc ? ' − 折合美元的杂费' : '') + '计算。');
        rule('连续7天/14天亏损人数', '逐日计算盈亏，分别统计区间内连续亏损达到 7 天、14 天的运营人数。');
    }

    rule('首单订阅单量', '统计首次订阅订单数量，不含后续续费。');
    rule('首单普通单量', '统计首单中普通订单的数量，不含订阅和续费。');
    rule('首单订阅营业额', '合计首次订阅订单的营业额，不含续费。');
    rule('首单普通营业额', '合计普通首单的营业额。');
    rule('首单合计|首单合计单量|首单总量|首单总单量', '首单订阅单量 + 首单普通单量');
    rule('首单营业额|首单合计营业额|首单总营业额', '首单订阅营业额 + 首单普通营业额');
    rule('首单订阅率', '首单订阅单量 ÷ 首单总量 × 100%');
    rule('首单客单价', '首单总营业额 ÷ 首单总量');
    rule('首单ROI|首单总ROI', '首单营业额 ÷ 实际广告费');
    if (subscription) {
        rule('连续亏损', '按日期连续统计每日盈亏小于 0 的天数，非亏损日中断连续计数。');
        rule('商品总重量', '单件重量 × 数量');
        rule('首单总采购费|首单采购费|采购费', '逐项计算采购指导价（人民币）× 数量 ÷ 6.5，再合计为美元。');
        rule('首单总运费|首单运费|运费', '逐单计算（订单商品总重量（克）÷ 1000 × 80 + 20）÷ 6.5，再合计为美元。');
        rule('首单交易退货费|交易退货费', '首单营业额 × 12%');
        rule('首单总成本', '首单采购费 + 首单运费 + 首单交易退货费，不含广告费。');
        rule('首单盈利', '首单营业额 − 实际广告费 − 首单总成本');
        rule('首单亏损率|首单总亏损率', '（首单营业额 − 实际广告费 − 首单总成本）÷ 首单总成本 × 100%');
        rule('续费单量|续费单总单量', '汇总续费订单数，不含首次订阅订单。');
        rule('续费营业额|续费单总营业额', '汇总续费订单的营业额，不含首次订阅营业额。');
        rule('续费费用', '汇总续费订单成本，当前报表按 0 计。');
        rule('续费净收益', '续费营业额 − 续费费用');
        rule('总营业额', '首单合计营业额 + 续费营业额');
        rule('总单量', '首单合计单量 + 续费单量');
        rule('媒体/单量/广告费/ROI|媒体/单量/广告/ROI|媒体/单量/广告花费', '按媒体分别汇总首单量和广告费。媒体 ROI = 该媒体首单营业额 ÷ 该媒体实际广告费。');
    }
    if (appLovin) {
        rule('接手前消耗', '合计该账号在当前归属阶段开始前的历史消耗。');
        rule('历史总消耗', '按账号编号去重，合计账号跨项目的历史广告消耗。');
        rule('该项目历史总消耗|该项目历史消耗', '汇总账号在该项目对应归属阶段内的广告消耗。');
        rule('扣减赠金后消耗|扣减赠金后总消耗', '按账号分段计算项目消耗扣除分配赠金后的金额，再合计。每段最低为 0。');
        rule('该项目历史总业绩', '统计对应账号在项目中的历史营业额，与当前区间营业额取较大值。');
        rule('预估总ROI', '该项目历史总业绩 ÷ 扣减赠金后消耗');
        rule('账户数量', '统计参与本次汇总的广告账户数量。');
        rule('已达到$2,500的账户', '统计累计实际广告费达到 2,500 美元的账户数量。');
        rule('累计实际广告费|累计广告费', '汇总账户已审核记录中的 AppLovin 实际广告费。');
        rule('店铺业绩', '汇总已审核记录中的 AppLovin 营业额。');
        for (const [stage, range] of [['达到$2,500','前 $2,500'], ['达到$5,000','$2,500 至 $5,000'], ['超过$5,000','超过 $5,000 的部分']]) {
            rule(stage + '时间', '按首次提报日期和累计广告费确定到达该阶段的时间。');
            const revenueRange = stage === '达到$5,000' ? '前 $5,000（含前 $2,500）' : range;
            rule(stage + '业绩', '累计广告费范围为' + revenueRange + '。合计该范围的营业额，跨阶段当天按广告费比例分摊。');
            rule(stage + 'ROI', '累计广告费阶段为' + range + '。该阶段营业额 ÷ 该阶段实际广告费');
        }
    }


    const cards = '.flt-stat,.performance-card,.report-card,.report-kpi,.op-kpi,.monthly-kpi,.weekly-kpi,.detail-kpi,.ap-kpi,.fap-kpi,.aps-kpi';
    const tables = [
        '.report-table', '.fashion-report-table', '.ap-table', '.fap-table', '.aps-table',
        '.op-table', '.weekly-table', '.monthly-table', '.media-roi-table', '.performance-table',
        '.bg-performance-table', '.detail-roi', '.detail-table', '.detail-ad', '.modal table',
        '.detail-item-table', '.ad-table',
    ].join(',');

    function formulaFor(title, key, card) {
        if (title.dataset.formulaDescription) return title.dataset.formulaDescription;
        let text = rules.get(key);
        if (!text) return '';
        if (key === '实际广告费' && title.closest('.ad-table,.detail-ad')) return '账面广告费 + 手续费';
        if (kind === 'subscription-dashboard' && key === '首单总ROI') {
            text += '\n合计时仅计入实际广告费大于 0 且时区有效的分组首单营业额。';
            if (config.roiRevenue != null) text += '\n计入首单营业额 $' + Number(config.roiRevenue).toFixed(2);
        }
        if (dashboard && key === '总ROI') text += '\n汇总时只计入总成本大于 0 的人员营业额。';
        if (dashboard && ['店铺手续费','盈利'].includes(key)) text += '\n汇总时按人员分别计算后相加。';
        if (!card && kind === 'performance' && ['店铺手续费','盈利','总ROI'].includes(key)) {
            text += '\n按该运营当日符合条件的全部店铺汇总。';
        }
        return text;
    }

    function decorate(title, card = false) {
        if (!title || title.querySelector('.report-formula-icon')) return;
        const label = title.textContent.trim().replace(/\s+/g, ' ');
        const key = normalize(label);
        const description = formulaFor(title, key, card);
        if (!description) return;
        const icon = document.createElement('i');
        icon.className = 'report-formula-icon';
        icon.tabIndex = 0;
        icon.setAttribute('aria-label', label + '计算说明');
        icon.dataset.label = label;
        icon.dataset.formula = description;
        title.classList.add(card ? 'report-formula-caption' : 'report-formula-heading');
        title.append(icon);
    }

    function decorateTable(table) {
        if (!table?.matches(tables)) return;
        table.tHead?.querySelectorAll('th').forEach(th => decorate(th));
    }
    document.querySelectorAll(cards).forEach(card => {
        decorate(card.querySelector('h3, :scope > span:not(.flt-stat-icon)'), true);
    });
    document.querySelectorAll(tables).forEach(decorateTable);

    // Details and enlarged reports may be inserted after the initial render.
    const observer = new MutationObserver(changes => {
        for (const change of changes) {
            for (const node of change.addedNodes) {
                if (node.nodeType !== 1 || node.matches('.report-formula-icon')) continue;
                if (node.matches('table,thead,th')) decorateTable(node.closest('table'));
                else node.querySelectorAll('table').forEach(decorateTable);
            }
        }
    });
    observer.observe(document.body, {childList: true, subtree: true});

    const tip = document.createElement('div');
    tip.id = 'report-calculation-tip';
    tip.setAttribute('role', 'tooltip');
    tip.hidden = true;
    document.body.append(tip);
    let active;

    function hide() {
        active?.removeAttribute('aria-describedby');
        active = null;
        tip.hidden = true;
    }
    function show(event) {
        const icon = event.target.closest('.report-formula-icon');
        if (!icon || icon === active) return;
        hide();
        active = icon;
        const heading = document.createElement('strong');
        heading.textContent = icon.dataset.label;
        tip.replaceChildren(heading, icon.dataset.formula);
        tip.hidden = false;
        icon.setAttribute('aria-describedby', tip.id);
        const box = icon.getBoundingClientRect();
        const x = box.left + (box.width - tip.offsetWidth) / 2;
        const y = box.top - tip.offsetHeight - 8;
        tip.style.left = Math.max(10, Math.min(x, document.documentElement.clientWidth - tip.offsetWidth - 10)) + 'px';
        tip.style.top = Math.max(10, Math.min(y >= 10 ? y : box.bottom + 8, innerHeight - tip.offsetHeight - 10)) + 'px';
    }
    document.addEventListener('mouseover', show);
    document.addEventListener('focusin', show);
    document.addEventListener('mouseout', event => { if (event.target === active) hide(); });
    document.addEventListener('focusout', event => { if (event.target === active) hide(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') hide(); });
    window.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
})();
