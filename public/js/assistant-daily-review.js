(() => {
    const page = document.querySelector('.dr-page');
    if (!page) return;

    page.querySelectorAll('.dr-tab input').forEach(input => {
        input.addEventListener('change', () => input.form.requestSubmit());
    });
    page.querySelectorAll('.mark-processing-form').forEach(form => {
        form.addEventListener('submit', event => {
            if (!window.confirm(form.querySelector('[data-confirm]').dataset.confirm)) event.preventDefault();
        });
    });

    const context = document.createElement('p');
    context.className = 'dr-context';
    document.getElementById('dailyResponseModalTitle').after(context);
    page.addEventListener('click', event => {
        const button = event.target.closest('.daily-response-trigger');
        if (button) context.textContent = button.form.dataset.context;
    });

    const observer = new ResizeObserver(entries => {
        for (const {target} of entries) {
            const toggle = target.nextElementSibling;
            if (toggle.getAttribute('aria-expanded') === 'false') {
                toggle.hidden = target.scrollHeight <= target.clientHeight + 1;
            }
        }
    });
    page.querySelectorAll('.dr-text').forEach(text => {
        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'dr-toggle';
        toggle.hidden = true;
        text.after(toggle);
        function expand(open) {
            text.classList.toggle('dr-folded', !open);
            toggle.setAttribute('aria-expanded', String(open));
            toggle.textContent = open ? page.dataset.collapse : page.dataset.expand;
        }
        expand(false);
        toggle.addEventListener('click', () => expand(text.classList.contains('dr-folded')));
        observer.observe(text);
    });
})();
