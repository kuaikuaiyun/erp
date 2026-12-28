function drawSingleFashionReport() {
    const font = '"Microsoft YaHei","PingFang SC",Arial,sans-serif';
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');
    const gap = 12;
    const columns = [200, 160, 92, 150, 120, 310, 155, 230, 150, 110];
    const metrics = [
        ['运营人数', String(rows.length)],
        ['订单量', tableTotal[2]],
        ['总业绩', tableTotal[3]],
        ['客单价', tableTotal[4]],
        ['广告费', tableTotal[6], '#b65212'],
        ['杂费', tableTotal[7]],
        ['总成本', tableTotal[8]],
        ['总 ROI', tableTotal[9], '#087975']
    ];
    const prepared = rows.map((row, i) => ({
        values: valueRows(row),
        media: row.media || [],
        band: teamMode ? row._team_band : i % 2,
        roi: row.roi
    }));
    prepared.push({values: tableTotal, media: [], total: true, roi: @json($imageRoi)});

    // Keep money and counts on one line, including the two currencies in the fee column.
    ctx.font = '700 16px ' + font;
    prepared.forEach(row => {
        row.values.forEach((text, i) => {
            if (i >= 2 && i !== 5) columns[i] = Math.max(columns[i], Math.ceil(ctx.measureText(text).width) + 36);
        });
        row.cells = row.values.map((text, i) => i < 2 ? wrap(ctx, text, columns[i] - 24) : [text]);
        row.height = Math.max(58, row.cells[0].length * lineHeight + 18,
            row.cells[1].length * lineHeight + 18, row.media.length * 36 + 14);
    });
    const width = columns.reduce((sum, w) => sum + w, 0);
    const filters = wrap(ctx, filterSummary, width - 8);
    const banner = 79 + filters.length * lineHeight;
    const top = banner + 118;
    const fullWidth = width + 2 * padding;
    const height = top + 48 + prepared.reduce((sum, row) => sum + row.height, 0) + padding;
    const scale = Math.min(2, 30000 / Math.max(fullWidth, height), Math.sqrt(100000000 / (fullWidth * height)));
    canvas.width = Math.ceil(fullWidth * scale);
    canvas.height = Math.ceil(height * scale);
    ctx.scale(scale, scale);
    ctx.textBaseline = 'middle';

    function box(x, y, w, h, color, radius = 0) {
        ctx.fillStyle = color;
        if (!radius || !ctx.roundRect) return ctx.fillRect(x, y, w, h);
        ctx.beginPath();
        ctx.roundRect(x, y, w, h, radius);
        ctx.fill();
    }
    function label(text, x, y, maxWidth, color, size = 16, weight = 500, align = 'left') {
        ctx.fillStyle = color;
        ctx.font = weight + ' ' + size + 'px ' + font;
        ctx.textAlign = align;
        ctx.fillText(text, x, y, maxWidth);
    }

    box(0, 0, fullWidth, height, '#edf3f8');
    box(0, 0, fullWidth, banner, '#b9d8ea');
    box(padding, 22, 5, 30, '#2f789e');
    label(imageTitle, padding + 18, 37, width - 180, '#173d5f', 28, 700);
    label(teamMode ? '团队模式' : '业绩模式', padding + width, 37, 160, '#245d7d', 17, 600, 'right');
    filters.forEach((line, i) => label(line, padding, 73 + i * lineHeight, width, '#dbecf7'));
    const unit = (width - (metrics.length - 1) * gap) / 8.4;
    let left = padding;
    metrics.forEach(([title, value, color], index) => {
        const w = index === 5 ? unit * 1.4 : unit;
        box(left, banner + 16, w, 86, '#fff', 10);
        label(title, left + 14, banner + 40, w - 28, '#536f84', 15);
        label(value, left + 14, banner + 74, w - 28, color || '#173f60', index === 5 ? 18 : 22, 700);
        left += w + gap;
    });

    box(padding, top, width, 48, '#b9d8ea');
    let x = padding;
    headers.forEach((title, i) => {
        label(i === 1 ? '运营人员' : title, x + columns[i] / 2, top + 24, columns[i] - 12, '#173d5f', 16, 700, 'center');
        x += columns[i];
    });
    let y = top + 48;
    prepared.forEach(row => {
        const h = row.height;
        const mid = y + h / 2;
        box(padding, y, width, h, row.total ? '#d9ebf7' : row.band ? '#f6fafd' : '#fff');
        box(padding, y, 4, h, row.total ? '#1f628b' : row.band ? '#77aeca' : '#33b8ab');
        x = padding;
        row.cells.forEach((lines, i) => {
            const w = columns[i];
            if (i === 5 && row.media.length) {
                row.media.forEach((item, j) => {
                    const cy = mid + (j - (row.media.length - 1) / 2) * 36;
                    box(x + 10, cy - 15, w - 20, 30, '#ebf4fb', 6);
                    label(item.name || '未设置媒体', x + 20, cy, w - 178, '#21577b', 15, 600);
                    label(money(item.spend), x + w - 20, cy, 130, '#ab4b0e', 15, 600, 'right');
                });
            } else {
                const tier = i === roiIndex && row.roi != null ? roiColors(row.roi) : null;
                if (tier) box(x + 12, mid - 16, w - 24, 32, tier.bg, 9);
                const color = tier ? tier.fg : i === 6 ? '#ab4b0e' : row.total || i === 1 ? '#163953' : '#38576d';
                const numeric = i > 1 && i !== 5 && i !== roiIndex;
                const tx = numeric ? x + w - 14 : i < 2 ? x + 14 : x + w / 2;
                lines.forEach((line, j) => label(line, tx, mid + (j - (lines.length - 1) / 2) * lineHeight,
                    w - 28, color, 16, row.total || [1, 3, roiIndex].includes(i) ? 700 : 500,
                    numeric ? 'right' : i < 2 ? 'left' : 'center'));
            }
            x += w;
            box(x - 1, y, 1, h, '#deebf3');
        });
        y += h;
        box(padding, y - 1, width, 1, '#d4e4ef');
    });
    return canvas;
}
