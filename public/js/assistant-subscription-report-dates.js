(function () {
    'use strict';

    const form = document.querySelector('[data-subscription-date-filter]');
    if (!form) return;

    const { date_range: range, date_from: from, date_to: to, timezone } = form.elements;
    const buttons = Array.from(form.querySelectorAll('[data-report-date-range]'));

    function highlight() {
        buttons.forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.reportDateRange === range.value));
        });
    }

    function setRange(key) {
        const offset = timezone.value;
        const offsetMinutes = (Number(offset.slice(1, 3)) * 60 + Number(offset.slice(4, 6)))
            * (offset.startsWith('-') ? -1 : 1);
        const localNow = new Date(Date.now() + offsetMinutes * 60_000);
        const year = localNow.getUTCFullYear();
        const month = localNow.getUTCMonth();
        const day = localNow.getUTCDate();
        const date = (targetMonth, targetDay) => new Date(Date.UTC(year, targetMonth, targetDay)).toISOString().slice(0, 10);
        const ranges = {
            today: [date(month, day), date(month, day)],
            yesterday: [date(month, day - 1), date(month, day - 1)],
            last_7_days: [date(month, day - 6), date(month, day)],
            last_15_days: [date(month, day - 14), date(month, day)],
            last_30_days: [date(month, day - 29), date(month, day)],
            this_month: [date(month, 1), date(month + 1, 0)],
            last_month: [date(month - 1, 1), date(month, 0)],
        };

        if (!Object.hasOwn(ranges, key)) return;
        range.value = key;
        [from.value, to.value] = ranges[key];
        highlight();
    }

    buttons.forEach(button => {
        button.addEventListener('click', () => setRange(button.dataset.reportDateRange));
    });

    [from, to].forEach(input => {
        input.addEventListener('change', () => {
            range.value = 'custom';
            highlight();
        });
    });

    timezone.addEventListener('change', () => setRange(range.value));
})();
