document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-risk-domain-sort]');
    if (!button) return;

    const table = button.closest('table');
    const header = button.closest('th');
    const column = header.cellIndex;
    const descending = header.getAttribute('aria-sort') !== 'descending';
    const body = table.tBodies[0];
    const rows = Array.from(body.rows, (row) => {
        const value = row.cells[column].dataset.sortValue;
        if (!value) return {row, value: null};

        const [whole, fraction = ''] = value.split('.');
        return {row, value: BigInt(whole + fraction.padEnd(18, '0'))};
    });

    rows.sort((left, right) => {
        if (left.value === null || right.value === null) {
            return Number(left.value === null) - Number(right.value === null);
        }
        if (left.value === right.value) return 0;
        return (left.value < right.value ? -1 : 1) * (descending ? -1 : 1);
    });
    body.append(...rows.map(({row}) => row));

    for (const sortButton of table.querySelectorAll('[data-risk-domain-sort]')) {
        sortButton.closest('th').removeAttribute('aria-sort');
        sortButton.querySelector('i').className = 'fa fa-sort';
    }
    header.setAttribute('aria-sort', descending ? 'descending' : 'ascending');
    button.querySelector('i').className = descending ? 'fa fa-sort-desc' : 'fa fa-sort-asc';
});
