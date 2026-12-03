(function () {
    'use strict';

    document.querySelectorAll('.logistics-horizontal-slider').forEach(function (bar) {
        const area = document.getElementById(bar.getAttribute('aria-controls'));
        if (!area) return;

        let layoutFrame = 0;
        let scrollFrame = 0;

        // Keep the slider viewport-fixed when the portal sidebar translates its content.
        document.body.appendChild(bar);

        function syncBar() {
            if (bar.hidden || scrollFrame) return;
            const position = Math.round(area.scrollLeft);
            if (bar.valueAsNumber !== position) bar.valueAsNumber = position;
        }

        function update() {
            layoutFrame = 0;
            const viewport = document.documentElement;
            const bounds = area.getBoundingClientRect();
            const left = Math.max(0, Math.ceil(bounds.left));
            const visibleWidth = area.clientWidth;
            const width = Math.min(viewport.clientWidth, Math.floor(bounds.left + visibleWidth)) - left;
            const overflow = area.scrollWidth - visibleWidth;
            bar.hidden = overflow <= 0 || width <= 0 || bounds.top >= viewport.clientHeight || bounds.bottom <= viewport.clientHeight;
            if (bar.hidden) return;

            const thumbWidth = Math.min(width, Math.max(24, Math.round(width * visibleWidth / area.scrollWidth)));
            bar.style.left = `${left}px`;
            bar.style.width = `${width}px`;
            bar.style.setProperty('--logistics-scroll-thumb-width', `${thumbWidth}px`);
            bar.max = String(overflow);
            syncBar();
        }

        function scheduleUpdate(event) {
            if (event?.target === area || layoutFrame) return;
            layoutFrame = window.requestAnimationFrame(update);
        }

        area.addEventListener('scroll', syncBar, { passive: true });
        bar.addEventListener('input', function () {
            if (scrollFrame) return;
            scrollFrame = window.requestAnimationFrame(function () {
                scrollFrame = 0;
                area.scrollLeft = bar.valueAsNumber;
            });
        });

        window.addEventListener('scroll', scheduleUpdate, { capture: true, passive: true });
        window.addEventListener('resize', scheduleUpdate, { passive: true });
        window.addEventListener('pageshow', scheduleUpdate);
        if (window.ResizeObserver) {
            const observer = new ResizeObserver(() => scheduleUpdate());
            observer.observe(area);
            const table = area.querySelector('table');
            if (table) observer.observe(table);
        }
        scheduleUpdate();
    });
}());
