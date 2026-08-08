(() => {
    'use strict';

    const selectAll = document.querySelector('[data-afa-select-all]');

    if (selectAll) {
        selectAll.addEventListener('change', () => {
            document.querySelectorAll('[data-afa-row-checkbox]').forEach((checkbox) => {
                checkbox.checked = selectAll.checked;
            });
        });
    }

    document.querySelectorAll('form[data-afa-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.getAttribute('data-afa-confirm');

            if (message && ! window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
})();
