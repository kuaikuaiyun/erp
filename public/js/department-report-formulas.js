(() => {
    const root = document.getElementById('ds-content');
    if (!root?.querySelector('th[data-formula]')) return;

    const tip = document.createElement('div');
    tip.id = 'report-calculation-tip';
    tip.setAttribute('role', 'tooltip');
    tip.hidden = true;
    document.body.append(tip);
    let active, pinned;

    function close() {
        active?.removeAttribute('aria-describedby');
        active = pinned = null;
        tip.hidden = true;
    }

    function show(button) {
        if (active === button) return;
        close();
        active = button;
        const cell = button.parentElement;
        const table = cell.closest('table');
        const header = table.tHead.rows[0].cells[cell.cellIndex];
        const title = document.createElement('strong');
        title.textContent = table.caption.textContent.split(' · ')[0] + ' · ' + button.dataset.label;
        tip.replaceChildren(title, header.dataset.formula);
        tip.hidden = false;
        button.setAttribute('aria-describedby', tip.id);
        const box = button.getBoundingClientRect();
        const x = box.left + (box.width - tip.offsetWidth) / 2;
        const y = box.top - tip.offsetHeight - 8;
        tip.style.left = Math.max(10, Math.min(x, document.documentElement.clientWidth - tip.offsetWidth - 10)) + 'px';
        tip.style.top = Math.max(10, Math.min(y >= 10 ? y : box.bottom + 8, innerHeight - tip.offsetHeight - 10)) + 'px';
    }

    for (const header of root.querySelectorAll('th[data-formula]')) {
        const label = header.textContent.trim();
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'ds-formula';
        button.dataset.label = label;
        button.setAttribute('aria-label', label + '计算公式');
        // 手机卡片使用伪元素显示标题，避免下载图片时把标题混入数字。
        for (const row of header.closest('table').rows) {
            const cell = row.cells[header.cellIndex];
            if (cell.tagName !== 'TD') continue;
            cell.classList.add('ds-has-formula');
            cell.prepend(button.cloneNode());
        }
        button.textContent = label;
        header.replaceChildren(button);
    }

    root.addEventListener('mouseover', event => {
        const button = event.target.closest('.ds-formula');
        if (button && !pinned) show(button);
    });
    root.addEventListener('mouseout', event => {
        if (!pinned && event.target === active) close();
    });
    root.addEventListener('focusin', event => {
        if (event.target.matches('.ds-formula')) show(event.target);
    });
    root.addEventListener('focusout', event => {
        if (event.target === active) close();
    });
    document.addEventListener('click', event => {
        const button = event.target.closest('.ds-formula');
        if (!button || button === pinned) return close();
        show(button);
        pinned = button;
    });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
    window.addEventListener('scroll', close, true);
    window.addEventListener('resize', close);
})();
