(() => {
    const panel = document.querySelector('[data-operator-trend]');
    if (!panel) return;
    const svg = panel.querySelector('svg');
    const series = {
        orders: panel.querySelector('[data-series="orders"]'),
        roi: panel.querySelector('[data-series="roi"]'),
    };
    const data = JSON.parse(panel.dataset.operatorTrend);
    // Dates are already grouped in the report timezone. UTC arithmetic avoids browser DST shifts.
    const start = Date.parse(panel.dataset.from);
    const day = 86400000;
    const last = (Date.parse(panel.dataset.to) - start) / day;
    const dateAt = i => new Date(start + i * day).toISOString().slice(0, 10);
    const valueAt = i => data[dateAt(i)] || {orders: 0, roi: null};
    // Keep the timeline proportional without allocating a point for every empty day.
    const indices = new Set([0, last]);
    for (const date of Object.keys(data)) {
        const i = (Date.parse(date) - start) / day;
        if (i < 0 || i > last) continue;
        indices.add(i).add(Math.max(0, i - 1)).add(Math.min(last, i + 1));
    }
    const points = [...indices].sort((a, b) => a - b).map(i => ({i, ...valueAt(i)}));
    const peak = key => points.reduce((max, p) => Math.max(max, p[key] ?? 0), 0);
    const ordersMax = Math.max(1, Math.ceil(peak('orders') / 4)) * 4;
    const roiMax = Math.max(1, Math.ceil(peak('roi')));
    const blue = '#0876bd', orange = '#b25300';
    let width, left, right, cursor, selected = points.findLast(p => p.orders || p.roi !== null)?.i ?? last;
    const x = i => last ? left + (right - left) * i / last : (left + right) / 2;
    const y = (value, max) => 194 - 176 * value / max;

    function add(tag, attrs, text, parent = svg) {
        const el = document.createElementNS('http://www.w3.org/2000/svg', tag);
        for (const [key, value] of Object.entries(attrs)) el.setAttribute(key, value);
        if (text !== undefined) el.textContent = text;
        parent.append(el);
        return el;
    }

    const metrics = [['orders', ordersMax, blue], ['roi', roiMax, orange]];

    function show(i) {
        selected = Math.max(0, Math.min(last, i));
        const values = valueAt(selected);
        panel.querySelector('time').textContent = dateAt(selected);
        panel.querySelector('[data-orders]').textContent = values.orders.toLocaleString();
        panel.querySelector('[data-roi]').textContent = values.roi === null ? '—' : values.roi.toFixed(2);
        if (!series.orders.checked && !series.roi.checked) return;
        cursor.replaceChildren();
        const cx = x(selected);
        add('line', {x1: cx, x2: cx, y1: 12, y2: 194, stroke: '#829bb0', 'stroke-dasharray': '4 3'}, undefined, cursor);
        for (const [key, max, fill] of metrics) {
            if (!series[key].checked) continue;
            const value = values[key];
            if (value !== null) add('circle', {cx, cy: y(value, max), r: 5, fill, stroke: 'white'}, undefined, cursor);
        }
    }

    function draw() {
        width = svg.clientWidth;
        if (!width) return;
        left = Math.max(29, String(ordersMax).length * 8 + 8);
        right = width - Math.max(38, roiMax.toFixed(2).length * 8 + 8);
        svg.replaceChildren();
        if (!series.orders.checked && !series.roi.checked) {
            add('text', {x: width / 2, y: 113, fill: '#536d84', 'text-anchor': 'middle'}, '勾选单量或 ROI 查看趋势');
            return;
        }
        for (let i = 0; i <= 4; i++) {
            const row = y(i, 4);
            add('line', {x1: left, x2: right, y1: row, y2: row, stroke: '#e0eaf2'});
            if (series.orders.checked) add('text', {x: left - 6, y: row + 4, fill: blue, 'text-anchor': 'end'}, ordersMax * i / 4);
            if (series.roi.checked) add('text', {x: right + 6, y: row + 4, fill: orange}, (roiMax * i / 4).toFixed(2));
        }
        const ticks = Math.min(last, Math.max(1, Math.floor((right - left) / 72)));
        for (let n = 0; n <= ticks; n++) {
            const i = ticks ? Math.round(last * n / ticks) : 0;
            add('text', {x: x(i), y: 218, fill: '#536d84', 'text-anchor': 'middle'}, dateAt(i).slice(5));
        }
        for (const [key, max, color] of metrics) {
            if (!series[key].checked) continue;
            let path = '', connected = false;
            for (const p of points) {
                if (p[key] === null) {
                    connected = false;
                    continue;
                }
                const cx = x(p.i), cy = y(p[key], max);
                path += (connected ? 'L' : 'M') + cx + ' ' + cy;
                if (!connected || last < width / 14) add('circle', {cx, cy, r: 3, fill: color});
                connected = true;
            }
            add('path', {d: path, stroke: color, fill: 'none', 'stroke-width': 2, 'stroke-linejoin': 'round'});
        }
        cursor = add('g', {});
        show(selected);
    }

    for (const checkbox of Object.values(series)) checkbox.addEventListener('change', draw);

    function inspect(event) {
        show(Math.round((event.clientX - svg.getBoundingClientRect().left - left) * last / (right - left)));
    }
    svg.addEventListener('pointermove', inspect);
    svg.addEventListener('pointerdown', inspect);
    svg.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        show(selected + (event.key === 'ArrowLeft' ? -1 : 1));
    });
    const form = document.querySelector('[data-performance-filter]');
    form.addEventListener('change', () => {
        panel.hidden = form.elements.operator_id.value !== panel.dataset.operator;
    });
    new ResizeObserver(draw).observe(svg);
})();
