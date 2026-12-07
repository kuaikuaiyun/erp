(function () {
    function enhance(root) {
        root.querySelectorAll('.daily-submission-template-page table.table > tbody > tr > td').forEach(function (cell) {
            if (cell.dataset.longContentReady === '1'
                || cell.hasAttribute('colspan')
                || cell.querySelector('form, button, input, select, textarea, table')) {
                return;
            }

            var text = (cell.textContent || '').trim();
            if (text.length < 50) return;

            cell.dataset.longContentReady = '1';
            var content = document.createElement('div');
            content.className = 'daily-long-content';
            while (cell.firstChild) content.appendChild(cell.firstChild);
            cell.appendChild(content);

            if (content.scrollHeight <= 104) return;

            cell.classList.add('daily-long-cell');
            content.classList.add('is-collapsed');
            var toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'daily-long-toggle';
            toggle.setAttribute('aria-expanded', 'false');
            toggle.textContent = '展开全文';
            toggle.addEventListener('click', function () {
                var collapsed = content.classList.toggle('is-collapsed');
                toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                toggle.textContent = collapsed ? '展开全文' : '收起内容';
            });
            cell.appendChild(toggle);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { enhance(document); });
    } else {
        enhance(document);
    }
})();
