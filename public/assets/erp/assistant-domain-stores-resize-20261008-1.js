(function () {
    'use strict';

    var minimumWidths = {
        created_at: 86,
        site_builder: 74,
        shop_name: 90,
        domain: 120,
        domain_expires_at: 96,
        domain_check_status: 74,
        email: 140,
        email_bound: 70,
        email_purchased: 70,
        team: 78,
        project: 120,
        owner_user: 130,
        legacy_user_name: 130,
        erp: 100,
        credit_card: 120,
        wallet: 120,
        paypal: 120,
        other_payment: 120,
        shop_login_url: 150,
        shop_status: 96,
        plan_expires_at: 100,
        payment_card: 140,
        last_operator_name: 110,
        updated_at: 120
    };
    var maximumWidth = 560;
    var stopActionMeasurement;

    function clamp(value, min, max) {
        return Math.max(min, Math.min(max, value));
    }

    function setColumnWidth(column, header, width) {
        var roundedWidth = Math.round(width);

        column.style.width = roundedWidth + 'px';
        header.style.width = roundedWidth + 'px';
    }

    function initializeResizeHandle(table, header) {
        if (header.getAttribute('data-column-resizable') === 'false') {
            return;
        }

        var key = header.getAttribute('data-column-key');
        var column = table.querySelector('col[data-column-key="' + key + '"]');

        if (!key || !column) {
            return;
        }

        if (header.querySelector('.assistant-column-resize-handle')) {
            return;
        }

        var minimumWidth = minimumWidths[key] || 96;
        var handle = document.createElement('span');
        handle.className = 'assistant-column-resize-handle';
        handle.setAttribute('role', 'separator');
        handle.setAttribute('aria-orientation', 'vertical');
        handle.setAttribute('aria-valuemin', String(minimumWidth));
        handle.setAttribute('aria-valuemax', String(maximumWidth));
        handle.setAttribute('tabindex', '0');

        function currentWidth() {
            return Math.max(minimumWidth, header.getBoundingClientRect().width);
        }

        function updateAccessibility(width) {
            handle.setAttribute('aria-valuenow', String(Math.round(width)));
        }

        function resize(width) {
            var adjustedWidth = clamp(width, minimumWidth, maximumWidth);

            setColumnWidth(column, header, adjustedWidth);
            updateAccessibility(adjustedWidth);
        }

        handle.addEventListener('pointerdown', function (event) {
            event.preventDefault();
            event.stopPropagation();

            var startX = event.clientX;
            var startWidth = currentWidth();

            document.body.classList.add('assistant-column-resizing');
            handle.classList.add('is-resizing');

            function onPointerMove(moveEvent) {
                resize(startWidth + moveEvent.clientX - startX);
            }

            function onPointerUp() {
                document.body.classList.remove('assistant-column-resizing');
                handle.classList.remove('is-resizing');
                document.removeEventListener('pointermove', onPointerMove);
                document.removeEventListener('pointerup', onPointerUp);
                document.removeEventListener('pointercancel', onPointerUp);
            }

            document.addEventListener('pointermove', onPointerMove);
            document.addEventListener('pointerup', onPointerUp);
            document.addEventListener('pointercancel', onPointerUp);
        });

        handle.addEventListener('keydown', function (event) {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
                return;
            }

            event.preventDefault();
            resize(currentWidth() + (event.key === 'ArrowRight' ? 10 : -10));
        });

        updateAccessibility(currentWidth());
        header.appendChild(handle);
    }

    function initializeActionColumn(table) {
        if (stopActionMeasurement) {
            stopActionMeasurement();
        }

        var header = table.querySelector('th[data-column-key="actions"]');
        var title = header && header.querySelector('span');
        var viewport = table.closest('.table-responsive');
        if (!title || !viewport) {
            return;
        }

        var rows = Array.from(table.querySelectorAll('.assistant-row-actions'));
        var groups = Array.from(table.querySelectorAll('.assistant-row-action-group'));
        var spacing = function (cell) {
            var style = window.getComputedStyle(cell);
            return parseFloat(style.paddingLeft) + parseFloat(style.paddingRight)
                + parseFloat(style.borderLeftWidth) + parseFloat(style.borderRightWidth);
        };

        function measure() {
            if (!table.isConnected || !viewport.clientWidth) {
                return;
            }

            var headingWidth = title.getBoundingClientRect().width + spacing(header);
            var singleLineWidth = headingWidth;
            var twoLineWidth = headingWidth;
            var canStack = false;

            rows.forEach(function (row) {
                var cellPadding = spacing(row.closest('td'));
                var widths = Array.from(row.children, function (group) {
                    return group.getBoundingClientRect().width;
                });
                var gap = parseFloat(window.getComputedStyle(row).columnGap) || 0;
                var total = widths.reduce(function (sum, width) { return sum + width; }, 0);
                singleLineWidth = Math.max(singleLineWidth, total + gap * (widths.length - 1) + cellPadding);
                twoLineWidth = Math.max(twoLineWidth, Math.max.apply(null, widths) + cellPadding);
                canStack = canStack || widths.length > 1;
            });

            var stacked = canStack && singleLineWidth > viewport.clientWidth / 3;
            table.classList.toggle('is-actions-stacked', stacked);
            table.style.setProperty('--assistant-actions-width', Math.ceil(stacked ? twoLineWidth : singleLineWidth) + 'px');
        }

        var frame;
        function schedule() {
            window.cancelAnimationFrame(frame);
            frame = window.requestAnimationFrame(measure);
        }

        var observer = typeof ResizeObserver === 'function' ? new ResizeObserver(schedule) : null;
        if (observer) {
            observer.observe(viewport);
            groups.forEach(function (group) { observer.observe(group); });
        } else {
            window.addEventListener('resize', schedule);
        }
        stopActionMeasurement = function () {
            window.cancelAnimationFrame(frame);
            if (observer) {
                observer.disconnect();
            } else {
                window.removeEventListener('resize', schedule);
            }
        };
        measure();
    }

    function initialize(root) {
        var scope = root || document;
        var table = scope.matches && scope.matches('.assistant-domain-stores-table')
            ? scope
            : scope.querySelector('.assistant-domain-stores-table');

        if (!table) {
            return;
        }

        table.querySelectorAll('thead th[data-column-key]').forEach(function (header) {
            initializeResizeHandle(table, header);
        });
        initializeActionColumn(table);
    }

    window.ErpAssistantDomainStoreColumnResize = { initialize: initialize };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { initialize(); });
    } else {
        initialize();
    }
})();
