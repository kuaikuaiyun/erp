(function () {
    'use strict';

    const modal = document.getElementById('assistant-team-mapping-modal');
    if (!modal) return;

    const body = modal.querySelector('[data-team-mapping-body]');
    const feedback = modal.querySelector('[data-team-mapping-feedback]');
    const status = modal.querySelector('[data-team-mapping-status]');
    let busy = false;
    let selectedTeam = '';

    async function request(url, form) {
        if (busy) return;

        busy = true;
        feedback.hidden = true;
        status.textContent = modal.dataset.teamMappingLoading;
        status.hidden = false;
        body.setAttribute('aria-busy', 'true');
        body.inert = true;

        try {
            const response = await fetch(url, {
                method: form ? 'POST' : 'GET',
                headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
                body: form ? new FormData(form) : undefined
            });
            const isJson = (response.headers.get('content-type') || '').includes('application/json');
            const result = isJson ? await response.json() : await response.text();
            if (!response.ok) {
                const validationMessage = isJson && result.errors && Object.values(result.errors).flat()[0];
                feedback.textContent = validationMessage || modal.dataset.teamMappingError;
                feedback.hidden = false;
                return;
            }
            if (isJson && result.refresh) {
                window.location.reload();
                return;
            }

            const fragment = document.createElement('template');
            fragment.innerHTML = result;
            if (!fragment.content.querySelector('[data-team-mapping-content]')) {
                throw new Error();
            }
            body.replaceChildren(fragment.content);
            selectedTeam = body.querySelector('[data-team-mapping-picker]').value;
            if (window.ErpAssistantFilterMultiselect) {
                window.ErpAssistantFilterMultiselect.initialize(body);
            }
            return true;
        } catch {
            feedback.textContent = modal.dataset.teamMappingError;
            feedback.hidden = false;
        } finally {
            if (!form && !feedback.hidden) {
                const picker = body.querySelector('[data-team-mapping-picker]');
                if (picker && picker.value !== selectedTeam) {
                    picker.value = selectedTeam;
                    picker.dispatchEvent(new Event('change', {bubbles: true}));
                }
            }
            body.inert = false;
            body.removeAttribute('aria-busy');
            status.hidden = true;
            busy = false;
        }
    }

    async function load(team, focusSettings = false) {
        const url = new URL(modal.dataset.teamMappingUrl, window.location.href);
        if (team) url.searchParams.set('team', team);
        if (await request(url) && focusSettings) {
            const picker = body.querySelector('[data-team-mapping-picker]');
            const control = picker.nextElementSibling?.querySelector('summary') ?? picker;
            control.focus({preventScroll: true});
            control.scrollIntoView({block: 'nearest'});
        }
    }

    modal.addEventListener('submit', function (event) {
        event.preventDefault();
        request(event.target.getAttribute('action'), event.target);
    });
    modal.addEventListener('change', function (event) {
        if (event.target.matches('[data-team-mapping-picker]')) {
            load(event.target.value);
        } else if (event.target.matches('[name="company_ids[]"], select[name="region"]')) {
            body.querySelector('[data-team-mapping-preview]')?.remove();
        }
    });
    modal.addEventListener('click', function (event) {
        const button = event.target.closest('[data-team-mapping-select]');
        if (button) load(button.dataset.teamMappingSelect, true);
    });

    window.jQuery(modal).on('show.bs.modal', function () {
        load(modal.dataset.teamMappingInitial);
        modal.dataset.teamMappingInitial = '';
    });
    if (modal.dataset.teamMappingAutoload === '1') {
        window.jQuery(modal).modal('show');
    }
})();
