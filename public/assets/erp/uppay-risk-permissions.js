const permissionsDialog = document.querySelector('[data-risk-permissions-dialog]');

if (permissionsDialog && typeof permissionsDialog.showModal === 'function') {
    permissionsDialog.removeAttribute('open');
    permissionsDialog.showModal();

    permissionsDialog.addEventListener('click', (event) => {
        if (event.target.closest('[data-risk-permissions-close]')) {
            event.preventDefault();
            permissionsDialog.close();
        }
    });

    permissionsDialog.addEventListener('close', () => {
        const url = new URL(window.location.href);
        url.searchParams.delete('user_id');
        window.history.replaceState(window.history.state, '', url);
        const trigger = document.querySelector('[data-risk-permissions-trigger]');
        if (trigger) {
            trigger.closest('tr').classList.remove('risk-permissions-selected');
            trigger.focus();
        }
    });
}

document.querySelectorAll('[data-risk-scope-search]').forEach((search) => {
    const fieldset = search.closest('[data-risk-scope]');
    const options = fieldset.querySelectorAll('[data-risk-scope-option]');
    const empty = fieldset.querySelector('[data-risk-scope-empty]');

    search.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') event.preventDefault();
    });

    search.addEventListener('input', () => {
        const term = search.value.trim().toLowerCase();
        let hasMatch = false;

        options.forEach((option) => {
            const matches = option.textContent.toLowerCase().includes(term);
            option.hidden = !matches;
            hasMatch = hasMatch || matches;
        });

        empty.hidden = hasMatch;
    });
});

