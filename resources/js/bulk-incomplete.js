const editor = document.querySelector('[data-bulk-editor]');

if (editor) {
    const forms = Array.from(editor.querySelectorAll('[data-bulk-product]'));
    const button = editor.querySelector('[data-save-all]');
    const status = editor.querySelector('[data-bulk-status]');
    const dirty = new Set();
    const moved = new Set();
    let saving = false;

    button.disabled = forms.length === 0;

    forms.forEach((form) => {
        const images = form.querySelector('[name="images[]"]');
        const imageCount = form.querySelector('[name="image_count"]');
        const productStatus = form.querySelector('[data-product-status]');

        form.addEventListener('submit', (event) => event.preventDefault());
        form.addEventListener('input', () => {
            dirty.add(form);
            productStatus.textContent = 'Unsaved changes';
        });
        form.addEventListener('change', () => {
            imageCount.value = images.files.length;
            dirty.add(form);
            productStatus.textContent = 'Unsaved changes';
        });
    });

    window.addEventListener('beforeunload', (event) => {
        if (dirty.size > 0 || saving) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    button.addEventListener('click', async () => {
        const pending = forms.filter((form) => dirty.has(form) && !moved.has(form));
        if (pending.length === 0) {
            status.textContent = 'No changes to save.';
            return;
        }

        const requests = pending.map((form) => ({
            form,
            valid: form.reportValidity(),
            data: new FormData(form),
        }));
        saving = true;
        button.disabled = true;
        forms.forEach((form) => { form.querySelector('fieldset').disabled = true; });
        let saved = 0;
        let failed = 0;

        for (const [index, item] of requests.entries()) {
            const productStatus = item.form.querySelector('[data-product-status]');
            status.textContent = `Saving ${index + 1} of ${requests.length}…`;
            if (!item.valid) {
                productStatus.textContent = 'Please check the required fields.';
                failed++;
                continue;
            }

            const controller = new AbortController();
            const timeout = window.setTimeout(() => controller.abort(), 120000);
            try {
                const response = await fetch(item.form.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: item.data,
                    signal: controller.signal,
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok) {
                    const errors = result.errors ? Object.values(result.errors).flat().join(' ') : '';
                    productStatus.textContent = response.status === 413
                        ? 'The upload exceeds the server request size limit.'
                        : errors || result.message || `Save failed (HTTP ${response.status}).`;
                    failed++;
                    continue;
                }
                if (typeof result.version !== 'string' || typeof result.moved !== 'boolean') {
                    throw new Error('Unexpected response');
                }

                const images = item.form.querySelector('[name="images[]"]');
                const replacedImages = images.files.length > 0;
                item.form.querySelector('[name="version"]').value = result.version;
                item.form.querySelector('legend strong').textContent = item.form.querySelector('[name="name"]').value;
                images.value = '';
                item.form.querySelector('[name="image_count"]').value = '0';
                dirty.delete(item.form);
                if (result.moved) {
                    moved.add(item.form);
                }
                productStatus.textContent = result.moved
                    ? 'Saved and moved to another category. Reload to edit it again.'
                    : replacedImages ? 'Saved. Reload to see the new images.' : 'Saved.';
                saved++;
            } catch {
                productStatus.textContent = 'Could not confirm the save. Reload to check whether it completed before retrying.';
                failed++;
            } finally {
                window.clearTimeout(timeout);
            }
        }

        forms.forEach((form) => { form.querySelector('fieldset').disabled = moved.has(form); });
        saving = false;
        button.disabled = forms.every((form) => moved.has(form));
        status.textContent = `${saved} saved, ${failed} failed.${failed ? ' Review the failed products before retrying.' : ''}`;
    });
}
