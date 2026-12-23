(() => {
    'use strict';

    const mobile = matchMedia(
        'screen and (pointer: coarse) and (hover: none) and (max-width: 1200px), ' +
        'screen and (horizontal-viewport-segments: 2)'
    );
    const tables = '.weekly-table, .monthly-table, .op-table, .report-table, .fashion-report-table, ' +
        '.performance-table, .bg-performance-table, .ap-main-table, .fap-main-table, .aas-table, ' +
        '.aad-table, .aps-table, .ad-summary-table, .analysis-table, .statistics-table, .product-statistics-table, .ds-table';
    let cleanups = [];

    function mount(table) {
        const wrapper = table.parentElement;
        const tools = document.createElement('div');
        tools.className = 'rp-grid-tools';
        const label = document.createElement('span');
        const toggle = document.createElement('button');
        toggle.type = 'button';
        tools.append(label, toggle);
        wrapper.before(tools);
        wrapper.classList.add('rp-grid-wrap');
        let fit = true;
        let frame;
        let lastWidth;

        function refresh() {
            frame = null;
            const width = wrapper.clientWidth;
            if (!width || !table.getClientRects().length) {
                tools.hidden = true;
                return;
            }
            lastWidth = width;
            table.classList.toggle('rp-fit', fit);
            table.style.removeProperty('--rp-scale');
            if (fit) {
                const style = getComputedStyle(wrapper);
                const available = width - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
                const full = Math.max(table.offsetWidth, table.scrollWidth);
                // Borders and font metrics can round up differently at fractional zoom.
                let scale = 1;
                let measured = full;
                for (let pass = 0; pass < 3 && available > 2 && measured > available; pass++) {
                    scale *= (available - 2) / measured;
                    table.style.setProperty('--rp-scale', scale);
                    measured = Math.max(table.getBoundingClientRect().width, wrapper.scrollWidth);
                }
            }
            const count = Array.from(table.tHead?.rows[0]?.cells || []).filter(cell => cell.offsetWidth).length;
            tools.hidden = !count;
            label.textContent = (fit ? '适应屏宽' : '原始大小') + (table.tHead?.rows.length === 1 ? ' · ' + count + ' 列' : '');
            toggle.textContent = fit ? '原始大小' : '适应屏宽';
            if (fit) wrapper.scrollLeft = 0;
            table.dispatchEvent(new Event('report-layout-change'));
        }
        function schedule() {
            if (!frame) frame = requestAnimationFrame(refresh);
        }
        toggle.onclick = () => { fit = !fit; schedule(); };
        const size = new ResizeObserver(() => {
            if (wrapper.clientWidth !== lastWidth) schedule();
        });
        size.observe(wrapper);
        if (document.fonts) document.fonts.addEventListener('loadingdone', schedule);
        const observer = new MutationObserver(changes => {
            if (changes.some(change => change.type !== 'attributes' ||
                (change.target === table && change.attributeName === 'class') ||
                change.target.matches('th, td, tr, col, tbody'))) schedule();
        });
        observer.observe(table, {subtree: true, childList: true, characterData: true, attributes: true,
            attributeFilter: ['class', 'colspan', 'rowspan', 'hidden', 'style']});
        table.addEventListener('load', schedule, true);
        schedule();
        return () => {
            cancelAnimationFrame(frame);
            observer.disconnect();
            size.disconnect();
            if (document.fonts) document.fonts.removeEventListener('loadingdone', schedule);
            table.removeEventListener('load', schedule, true);
            table.classList.remove('rp-fit');
            table.style.removeProperty('--rp-scale');
            wrapper.classList.remove('rp-grid-wrap');
            tools.remove();
        };
    }

    function sync() {
        for (const dispose of cleanups) dispose();
        cleanups = [];
        if (!mobile.matches) return;
        document.querySelectorAll('#pjax-container .content table').forEach(table => {
            if (table.matches(tables) && table.tHead && !table.closest('.modal,[inert]') && !table.parentElement.closest('table')) {
                cleanups.push(mount(table));
            }
        });
    }
    mobile.addEventListener('change', sync);
    sync();
})();
