document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm ?? 'Are you sure?')) {
            event.preventDefault();
        }
    });
});

const duplicateResults = document.querySelector('[data-duplicate-results]');
const duplicateError = document.querySelector('[data-duplicate-error]');

if (duplicateResults && duplicateError) {
    let timer;
    let inFlight = false;

    const refreshDuplicates = async () => {
        if (document.hidden || inFlight) {
            return;
        }

        inFlight = true;

        try {
            const response = await fetch(duplicateResults.dataset.refreshUrl, {
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store',
            });

            if (!response.ok || response.redirected) {
                throw new Error('Duplicate category refresh failed');
            }

            const html = await response.text();

            if (duplicateResults.innerHTML.trim() !== html.trim()) {
                duplicateResults.innerHTML = html;
            }

            duplicateError.hidden = true;
        } catch (error) {
            console.error('Unable to refresh duplicate categories:', error);
            duplicateError.hidden = false;
        } finally {
            inFlight = false;
            if (!document.hidden) {
                clearTimeout(timer);
                timer = setTimeout(refreshDuplicates, 1000);
            }
        }
    };

    document.addEventListener('visibilitychange', () => {
        clearTimeout(timer);

        if (!document.hidden && !inFlight) {
            timer = setTimeout(refreshDuplicates, 1000);
        }
    });

    timer = setTimeout(refreshDuplicates, 1000);
}
