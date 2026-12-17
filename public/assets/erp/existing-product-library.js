(() => {
    const page = document.querySelector('.existing-library-template');
    const filters = page?.querySelector('form.flt-filters');
    let results = page?.querySelector('[data-library-results]');
    if (!filters || !results || !window.fetch || !window.AbortController) return;

    let pending;
    function syncFilters(url) {
        filters.elements.keyword.value = url.searchParams.get('keyword') || '';
        filters.elements.per_page.value = url.searchParams.get('per_page') || '10';
        filters.querySelectorAll('[data-existing-library-single-picker]').forEach(picker => {
            const options = Array.from(picker.querySelectorAll('input[type="radio"]'));
            const selected = options.find(input => input.value === (url.searchParams.get(input.name) || '')) || options[0];
            selected.checked = true;
            selected.dispatchEvent(new Event('change'));
        });
    }

    async function load(url, push = true) {
        pending?.abort();
        const controller = pending = new AbortController();
        results.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, {
                signal: controller.signal,
                headers: {'X-Product-Library': 'results'},
            });
            if (!response.ok || response.redirected) throw new Error('Navigation required');
            const template = document.createElement('template');
            template.innerHTML = await response.text();
            if (controller.signal.aborted) return;
            const next = template.content.querySelector('[data-library-results]');
            if (!next) throw new Error('Missing results');

            // Keep the document URL in sync for refresh, sharing and browser navigation.
            if (push && url.href !== location.href) history.pushState(null, '', url);
            results.replaceWith(next);
            results = next;
            if (results.getBoundingClientRect().top < 0) results.scrollIntoView({block: 'start'});
        } catch (error) {
            if (!controller.signal.aborted) location.assign(url.href);
        } finally {
            if (pending === controller) results.removeAttribute('aria-busy');
        }
    }

    page.addEventListener('submit', event => {
        const form = event.target;
        if (form !== filters && !form.matches('.flt-pagination form')) return;
        const url = new URL(form.action);
        if (url.origin !== location.origin) return;
        event.preventDefault();
        url.search = new URLSearchParams(new FormData(form));
        if (form !== filters) syncFilters(url);
        load(url);
    });

    page.addEventListener('click', event => {
        const link = event.target.closest('.flt-pagination a, .flt-filter-actions a');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href);
        if (url.origin !== location.origin) return;
        event.preventDefault();
        if (link.classList.contains('is-disabled')) return;
        syncFilters(url);
        load(url);
    });

    window.addEventListener('popstate', () => {
        const url = new URL(location.href);
        syncFilters(url);
        load(url, false);
    });
})();
