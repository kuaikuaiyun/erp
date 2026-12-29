function drawSingleFashionReport() {
    const font = '"Microsoft YaHei","PingFang SC",Arial,sans-serif';
    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');
    const columns = headers.length === 12
        ? [190, 170, 190, 130, 110, 150, 130, 140, 130, 150, 140, 110]
        : [200, 160, 92, 150, 120, 310, 155, 230, 150, 110];
    const sectionGap = 14;
    const captionHeight = 38;
    const headerHeight = 48;
    const lineHeight = 24;
    const pagePadding = 34;
    const roiColumn = 10;

    function fillBox(x, y, width, height, color, radius) {
        ctx.fillStyle = color;
        if (!radius || !ctx.roundRect) {
            ctx.fillRect(x, y, width, height);
            return;
        }
        ctx.beginPath();
        ctx.roundRect(x, y, width, height, radius);
        ctx.fill();
    }

    function drawLabel(text, x, y, maxWidth, color, size, weight, align) {
        ctx.fillStyle = color;
        ctx.font = (weight || 500) + ' ' + (size || 16) + 'px ' + font;
        ctx.textAlign = align || 'left';
        ctx.textBaseline = 'middle';
        ctx.fillText(String(text == null ? '' : text), x, y, maxWidth);
    }

    function groupTotal(name, groupRows) {
        const total = groupRows.reduce(function (result, row) {
            result.orders += Number(row.order_count || 0);
            result.revenue += Number(row.revenue || 0);
            result.ad += Number(row.ad_spend || 0);
            result.service += Number(row.service_fee || 0);
            result.store += Number(row.store_fee || 0);
            result.misc += Number(row.misc_fee_rmb || 0);
            result.profit += Number(row.profit_rmb || 0);
            return result;
        }, {orders: 0, revenue: 0, ad: 0, service: 0, store: 0, misc: 0, profit: 0});
        return {
            values: [
                '汇总', '—', name, '—', String(total.orders), money(total.revenue),
                total.orders ? money(total.revenue / total.orders) : '—', money(total.ad),
                money(total.service), money(total.store), '¥' + total.misc.toFixed(2),
                total.ad ? (total.revenue / total.ad).toFixed(2) : '—', '¥' + total.profit.toFixed(2)
            ],
            media: [],
            total: true,
            roi: total.ad ? total.revenue / total.ad : null
        };
    }

    const groups = [];
    const groupMap = {};
    rows.forEach(function (row, index) {
        const name = row.department || row.team || '未分配团队';
        if (!groupMap[name]) {
            groupMap[name] = {name: name, rows: []};
            groups.push(groupMap[name]);
        }
        groupMap[name].rows.push({
            source: row,
            values: valueRows(row),
            media: row.media || [],
            band: teamMode ? Number(row._team_band || 0) : index % 2,
            roi: row.roi
        });
    });

    ctx.font = '500 16px ' + font;
    groups.forEach(function (group) {
        group.total = groupTotal(group.name, group.rows.map(function (item) { return item.source; }));
    });

    const width = columns.reduce(function (sum, value) { return sum + value; }, 0);
    ctx.font = '500 17px ' + font;
    const filterLines = wrap(ctx, filterSummary, width - 24);
    const bannerHeight = 68 + filterLines.length * lineHeight;
    const sectionRows = [];
    groups.forEach(function (group) {
        group.rows.forEach(function (row) {
            row.cells = row.values.map(function (text, index) {
                return index < 2 ? wrap(ctx, text, columns[index] - 24) : [text];
            });
            row.height = Math.max(56, row.cells[0].length * lineHeight + 18,
                row.cells[1].length * lineHeight + 18, row.media.length * 34 + 18);
        });
        group.total.cells = group.total.values.map(function (text, index) {
            return index < 2 ? wrap(ctx, text, columns[index] - 24) : [text];
        });
        group.total.height = Math.max(54, group.total.cells[0].length * lineHeight + 18);
        sectionRows.push(group);
    });
    const contentHeight = groups.reduce(function (sum, group) {
        return sum + captionHeight + headerHeight + group.rows.reduce(function (rowSum, row) {
            return rowSum + row.height;
        }, 0) + group.total.height + sectionGap;
    }, 0);
    const grandTotal = {values: tableTotal, media: [], total: true, roi: @json($imageRoi)};
    grandTotal.cells = grandTotal.values.map(function (text, index) {
        return index < 2 ? wrap(ctx, text, columns[index] - 24) : [text];
    });
    grandTotal.height = Math.max(58, grandTotal.cells[0].length * lineHeight + 18);
    const fullWidth = width + pagePadding * 2;
    const totalHeight = bannerHeight + 18 + contentHeight + grandTotal.height + pagePadding;
    const scale = Math.min(2, 30000 / Math.max(fullWidth, totalHeight), Math.sqrt(100000000 / (fullWidth * totalHeight)));
    canvas.width = Math.ceil(fullWidth * scale);
    canvas.height = Math.ceil(totalHeight * scale);
    ctx.scale(scale, scale);
    ctx.textBaseline = 'middle';

    fillBox(0, 0, fullWidth, totalHeight, '#edf3f8');
    fillBox(0, 0, fullWidth, bannerHeight, '#b9d8ea');
    fillBox(pagePadding, 22, 5, 30, '#2f789e');
    drawLabel(imageTitle, fullWidth / 2, 34, width, '#173d5f', 28, 700, 'center');
    filterLines.forEach(function (line, index) {
        drawLabel(line, fullWidth / 2, 66 + index * lineHeight, width, '#315d78', 17, 500, 'center');
    });

    let y = bannerHeight + 18;

    function drawHeader(top) {
        let x = pagePadding;
        headers.forEach(function (title, index) {
            fillBox(x, top, columns[index], headerHeight, '#b9d8ea');
            ctx.strokeStyle = '#9ebfd1';
            ctx.strokeRect(x + 0.5, top + 0.5, columns[index] - 1, headerHeight - 1);
            drawLabel(title, x + columns[index] / 2, top + headerHeight / 2, columns[index] - 12, '#173d5f', 16, 700, 'center');
            x += columns[index];
        });
    }

    function drawDataRow(row, top) {
        const height = row.height;
        let x = pagePadding;
        const background = row.total ? '#d9eec9' : (row.band ? '#f6fafd' : '#ffffff');
        for (let index = 0; index < columns.length; index += 1) {
            const cellWidth = columns[index];
            fillBox(x, top, cellWidth, height, background);
            ctx.strokeStyle = row.total ? '#a8c99a' : '#c9dce7';
            ctx.strokeRect(x + 0.5, top + 0.5, cellWidth - 1, height - 1);
            if (index === 1 && row.media.length) {
                row.media.forEach(function (item, mediaIndex) {
                    const centerY = top + height / 2 + (mediaIndex - (row.media.length - 1) / 2) * 34;
                    fillBox(x + 10, centerY - 14, cellWidth - 20, 28, '#e9f3fa', 6);
                    drawLabel(item.name || '未设置媒体', x + 20, centerY, cellWidth - 80, '#21577b', 14, 600, 'left');
                    drawLabel(money(item.spend), x + cellWidth - 14, centerY, 70, '#ab4b0e', 14, 600, 'right');
                });
            } else {
                const tier = index === roiColumn && row.roi != null ? roiColors(row.roi) : null;
                if (tier) fillBox(x + 12, top + (height - 32) / 2, cellWidth - 24, 32, tier.bg, 9);
                const color = tier ? tier.fg : (index === 6 ? '#ab4b0e' : row.total || index === 1 ? '#163953' : '#38576d');
                const lines = row.cells[index] || [''];
                const leftAligned = index === 0;
                const textX = leftAligned ? x + 14 : x + cellWidth / 2;
                lines.forEach(function (line, lineIndex) {
                    drawLabel(line, textX, top + height / 2 + (lineIndex - (lines.length - 1) / 2) * lineHeight,
                        cellWidth - 28, color, 16, row.total || [1, 3, roiColumn].indexOf(index) >= 0 ? 700 : 500,
                        leftAligned ? 'left' : 'center');
                });
            }
            x += cellWidth;
        }
    }

    sectionRows.forEach(function (group) {
        fillBox(pagePadding, y, width, captionHeight, '#b9d8ea');
        drawLabel(imageTitle + ' · ' + group.name, pagePadding + 16, y + captionHeight / 2, width - 32, '#173d5f', 17, 700, 'left');
        y += captionHeight;
        drawHeader(y);
        y += headerHeight;
        group.rows.forEach(function (row) {
            drawDataRow(row, y);
            y += row.height;
        });
        drawDataRow(group.total, y);
        y += group.total.height + sectionGap;
    });

    drawDataRow(grandTotal, y);
    return canvas;
}
