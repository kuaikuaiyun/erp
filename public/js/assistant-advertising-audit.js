(() => {
    const form = document.getElementById('bulk-review-form');
    if (!form) return;

    const all = form.querySelector('#select-all-pending');
    const boxes = [...form.querySelectorAll('.report-checkbox')];
    const exportLink = document.getElementById('audit-export');
    const exportUrl = exportLink.href;
    const exportLabel = exportLink.querySelector('span');
    const count = form.querySelector('#bulk-review-count');
    const approve = form.querySelector('#bulk-approve');
    const reject = form.querySelector('#bulk-reject');
    const panel = form.querySelector('#bulk-reject-box');
    const reason = form.querySelector('#bulk-review-reason');
    const confirmReject = form.querySelector('#confirm-bulk-reject');

    function cancel() {
        panel.hidden = true;
        reason.value = '';
    }

    function update() {
        const checked = boxes.filter(box => box.checked);
        const selected = checked.length;
        const url = new URL(exportUrl);
        checked.forEach(box => url.searchParams.append('report_ids[]', box.value));
        exportLink.href = url.href;
        exportLabel.textContent = selected ? `导出已选（${selected} 份）` : '导出当前数据';
        count.textContent = count.dataset.format.replace(':count', selected);
        all.disabled = boxes.length === 0;
        all.checked = selected > 0 && selected === boxes.length;
        all.indeterminate = selected > 0 && !all.checked;
        approve.disabled = reject.disabled = !selected;
        if (!selected) cancel();
    }

    function submit(button, decision) {
        const selected = boxes.filter(box => box.checked).length;
        if (!selected || !window.confirm(button.dataset.confirm.replace(':count', selected))) return;
        form.querySelector('#bulk-review-action').value = decision;
        reason.value = decision === 'approved' ? '' : reason.value.trim();
        form.submit();
    }

    all.addEventListener('change', () => {
        boxes.forEach(box => { box.checked = all.checked; });
        update();
    });
    boxes.forEach(box => box.addEventListener('change', update));
    window.addEventListener('pageshow', update);
    update();

    approve.addEventListener('click', () => submit(approve, 'approved'));
    reject.addEventListener('click', () => {
        panel.hidden = false;
        reason.focus();
    });
    form.querySelector('#cancel-bulk-reject').addEventListener('click', cancel);
    confirmReject.addEventListener('click', () => {
        if (!reason.value.trim()) {
            reason.value = '';
            reason.required = true;
            reason.reportValidity();
            return;
        }
        submit(confirmReject, 'rejected');
    });

    form.querySelectorAll('.audit-media button').forEach(button => {
        button.addEventListener('click', () => {
            const entries = document.getElementById(button.getAttribute('aria-controls'));
            entries.hidden = !entries.hidden;
            button.setAttribute('aria-expanded', String(!entries.hidden));
        });
    });
})();
