(() => {
    const button = document.getElementById('ds-download');
    if (!button) return;
    button.addEventListener('click', () => {
        const root = document.getElementById('ds-content');
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');
        const heading = root.querySelector('#ds-period');
        const period = heading.textContent;
        const reportName = heading.dataset.title || '全项目汇总';
        const title = reportName + ' · ' + period;
        const tables = Array.from(root.querySelectorAll('table'));
        const font = '16px "Microsoft YaHei", sans-serif';
        ctx.font = 'bold ' + font;
        const blocks = tables.map(table => {
            const columns = Array.from(table.rows[0].cells)
                .filter(cell => !cell.hasAttribute('data-image-skip'))
                .map(cell => cell.cellIndex);
            const numericCellValue = cell => Number(String(cell?.textContent ?? '').replace(/[^0-9.-]/g, '')) || 0;
            const visibleRows = Array.from(table.rows).filter(row => {
                // 保留表头和合计行，只过滤部门明细中销售额、广告费同时为 0 的行。
                const section = row.parentElement?.tagName;
                if (section !== 'TBODY') return true;
                const revenueCell = row.querySelector('td[data-label="销售额"]');
                const adSpendCell = row.querySelector('td[data-label="广告费"]');
                return Math.abs(numericCellValue(revenueCell)) > 0.000001
                    || Math.abs(numericCellValue(adSpendCell)) > 0.000001;
            });
            const rows = visibleRows.map(row => columns.map(index => {
                const cell = row.cells[index];
                return cell.dataset.imageText ?? cell.textContent.trim();
            }));
            const widths = rows[0].map((_, i) => {
                const measured = Math.max(86, ...rows.map(row => Math.ceil(ctx.measureText(row[i]).width) + 28));
                // Team names are usually the longest field. Keep this column
                // wide enough so it does not collapse into a narrow blank
                // strip in the exported summary image.
                return i === 2 ? Math.max(220, measured) : measured;
            });
            return { rows, widths, name: table.caption.textContent, size: widths.reduce((a,b) => a+b, 0) };
        });
        const width = Math.max(1450, ...blocks.map(block => block.size));
        const grand = root.querySelector('.ds-grand')?.dataset.imageText;
        const height = 100 + blocks.reduce((total, block) => total + 60 + 42 * block.rows.length, 0) + (grand ? 54 : 0);
        const scale = Math.min(2, 16000 / height, Math.sqrt(15000000 / (width * height)));
        canvas.width = Math.ceil(width * scale);
        canvas.height = Math.ceil(height * scale);
        ctx.scale(scale, scale);
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, width, height);
        ctx.textBaseline = 'middle';
        function cell(x, y, w, h, text, bg, bold, numeric = false) {
            ctx.fillStyle = bg;
            ctx.fillRect(x, y, w, h);
            ctx.strokeStyle = '#a2b9ca';
            ctx.strokeRect(x, y, w, h);
            ctx.fillStyle = numeric && text.startsWith('-') ? '#af3232' : '#173650';
            ctx.font = (bold ? 'bold ' : '') + font;
            ctx.textAlign = numeric ? 'right' : 'center';
            const value = String(text ?? '');
            if (!numeric && ctx.measureText(value).width > w - 16) {
                let clipped = value;
                while (clipped.length > 1 && ctx.measureText(clipped + '…').width > w - 16) clipped = clipped.slice(0, -1);
                ctx.fillText(clipped + '…', x+w/2, y+h/2, w-16);
            } else {
                ctx.fillText(value, numeric ? x+w-12 : x+w/2, y+h/2, w-16);
            }
        }
        cell(0, 0, width, 46, title, '#bfd9ef', true);
        cell(0, 46, width, 36, root.querySelector('.ds-note').dataset.imageText, '#fff4d0', false);
        let y = 94;
        blocks.forEach(({name, rows, widths, size}) => {
            cell(0, y, width, 42, name, '#cde3f5', true);
            y += 42;
            rows.forEach((row, j) => {
                let x = 0;
                const total = j === rows.length - 1;
                row.forEach((value, i) => {
                    const w = widths[i] * width / size;
                    cell(x, y, w, 42, value, total ? '#cce6bc' : j ? '#fff' : '#e3eff9', !j || total, j > 0 && i >= 4);
                    x += w;
                });
                y += 42;
            });
            y += 18;
        });
        if (grand) cell(0, y, width, 48, grand, '#cce6bc', true);
        canvas.toBlob(blob => {
            if (!blob) return window.alert('图片生成失败，请缩小筛选范围后重试。');
            const link = document.createElement('a');
            link.download = reportName + '_' + period.slice(0, 23) + '.png';
            link.href = URL.createObjectURL(blob);
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 30000);
        });
    });
})();
