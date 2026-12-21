(function () {
    'use strict';

    var minimumWidths = { base: 210, ownership: 224, payment: 156, terms: 182, audit: 174 };
    var maximumWidth = 680;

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
    }

    window.ErpAssistantDomainStoreColumnResize = { initialize: initialize };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { initialize(); });
    } else {
        initialize();
    }
})();
