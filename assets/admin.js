(() => {
    'use strict';

    const messages = window.afaAdminMessages || {};
    const admin = document.querySelector('.afa-admin');

    if (admin) {
        admin.classList.add('afa-admin--enhanced');
    }

    const reviewErrors = document.querySelector('#afa-review-errors');

    if (reviewErrors) {
        reviewErrors.focus();
    }

    document.querySelectorAll('form[data-afa-inventory-form]').forEach((form) => {
        const rows = Array.from(form.querySelectorAll('[data-afa-row-checkbox]')).filter((checkbox) => ! checkbox.disabled);
        const selectAll = form.querySelector('[data-afa-select-all]');
        const operation = form.querySelector('select[name="bulk_operation"]');
        const submit = form.querySelector('[data-afa-bulk-submit]');
        const status = form.querySelector('[data-afa-selection-status]');

        const updateSelection = () => {
            const selected = rows.filter((checkbox) => checkbox.checked).length;

            if (selectAll) {
                selectAll.checked = rows.length > 0 && selected === rows.length;
                selectAll.indeterminate = selected > 0 && selected < rows.length;
                selectAll.disabled = rows.length === 0;
            }

            if (submit) {
                submit.disabled = selected === 0 || ! operation || ! operation.value;
            }

            if (status) {
                status.textContent = (messages.selected || 'Selected: %d').replace('%d', selected);
            }
        };

        if (selectAll) {
            selectAll.addEventListener('change', () => {
                rows.forEach((checkbox) => {
                    checkbox.checked = selectAll.checked;
                });
                updateSelection();
            });
        }

        rows.forEach((checkbox) => checkbox.addEventListener('change', updateSelection));

        if (operation) {
            operation.addEventListener('change', updateSelection);
        }

        updateSelection();
    });

    document.querySelectorAll('[data-afa-receipt-file]').forEach((input) => {
        const form = input.closest('form');
        const target = form && form.querySelector(input.getAttribute('data-afa-receipt-target'));
        const feedback = form && form.querySelector('[data-afa-receipt-feedback]');

        if (! target || ! feedback) {
            return;
        }

        const showFeedback = (message, error) => {
            feedback.hidden = false;
            feedback.textContent = message;
            feedback.classList.toggle('afa-receipt-feedback--error', error);
            feedback.classList.toggle('afa-receipt-feedback--success', ! error);
            input.setAttribute('aria-invalid', error ? 'true' : 'false');
        };

        input.addEventListener('change', async () => {
            const file = input.files[0];

            if (! file) {
                return;
            }

            if (file.size > 65536) {
                showFeedback(messages.receiptTooLarge || 'The receipt must be 64 KiB or smaller. The existing text has been kept.', true);
                return;
            }

            let contents;

            try {
                contents = await file.text();
            } catch (error) {
                if (input.files[0] === file) {
                    showFeedback(messages.receiptUnreadable || 'The file could not be read. Paste the receipt below instead.', true);
                }
                return;
            }

            if (input.files[0] !== file) {
                return;
            }

            try {
                const receipt = JSON.parse(contents);

                if (! receipt || typeof receipt !== 'object' || Array.isArray(receipt)) {
                    throw new Error('The receipt must be a JSON object.');
                }
            } catch (error) {
                showFeedback(messages.receiptInvalid || 'Choose a valid JSON object receipt. The existing text has been kept.', true);
                return;
            }

            target.value = contents;
            target.dispatchEvent(new Event('input', { bubbles: true }));
            target.dispatchEvent(new Event('change', { bubbles: true }));
            showFeedback(messages.receiptLoaded || 'Receipt loaded. Save the verification record to validate it.', false);
        });
    });

    document.querySelectorAll('form[data-afa-prompt-form]').forEach((form) => {
        const preview = document.querySelector('[data-afa-prompt-preview]');
        const siteName = form.querySelector('#afa-site-name');
        const description = form.querySelector('#afa-banner-description');
        const grantLabel = form.querySelector('#afa-grant-button-label');
        const denyLabel = form.querySelector('#afa-deny-button-label');

        if (! preview || ! siteName || ! description || ! grantLabel || ! denyLabel) {
            return;
        }

        const previewDescription = preview.querySelector('[data-afa-preview-description]');
        const previewGrant = preview.querySelector('[data-afa-preview-grant]');
        const previewDeny = preview.querySelector('[data-afa-preview-deny]');
        const template = preview.getAttribute('data-afa-default-description');
        const defaultSiteName = preview.getAttribute('data-afa-default-site-name');

        if (! previewDescription || ! previewGrant || ! previewDeny || ! template) {
            return;
        }

        const updatePreview = () => {
            const name = siteName.value.trim() || defaultSiteName || siteName.placeholder;
            previewDescription.textContent = description.value.trim() || template.replace('%s', () => name);
            previewGrant.textContent = grantLabel.value.trim() || grantLabel.placeholder;
            previewDeny.textContent = denyLabel.value.trim() || denyLabel.placeholder;
        };

        [siteName, description, grantLabel, denyLabel].forEach((input) => input.addEventListener('input', updatePreview));
        updatePreview();
    });

    document.querySelectorAll('form[data-afa-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.getAttribute('data-afa-confirm');

            if (message && ! window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
})();
