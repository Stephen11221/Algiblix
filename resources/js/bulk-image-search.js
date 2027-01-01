const search = document.querySelector('[data-image-search]');

if (search) {
    const choices = Array.from(document.querySelectorAll('[data-search-product]'));
    const selectAll = search.querySelector('[data-select-search-products]');
    const status = search.querySelector('[data-search-status]');
    const output = search.querySelector('[data-search-prompt]');

    const updatePrompt = () => {
        const selected = choices.filter((choice) => choice.checked);
        const firstBatch = choices.slice(0, 60);
        const checkedInBatch = firstBatch.filter((choice) => choice.checked).length;
        selectAll.checked = firstBatch.length > 0 && checkedInBatch === firstBatch.length;
        selectAll.indeterminate = checkedInBatch > 0 && checkedInBatch < firstBatch.length;

        if (selected.length === 0 || selected.length > 60) {
            output.value = '';
            status.textContent = `${selected.length} products selected. Select between 1 and 60 products.`;
            return false;
        }
        const details = selected.map((choice) => {
            const form = document.querySelector(`[data-product-id="${choice.dataset.searchProduct}"]`);
            const value = (name) => form.elements.namedItem(name).value.trim();
            return `Product ID: ${choice.dataset.searchProduct}\nName: ${value('name')}\nSKU: ${value('sku')}\nBrand: ${value('brand')}\nModel: ${value('model_number')}\nSpecifications: ${value('specifications')}`;
        });
        output.value = `Find four accurate, legally reusable images for each of the ${selected.length} ${selected.length === 1 ? 'product' : 'products'} below (up to ${selected.length * 4} images total). Verify the exact model and avoid promotional banners and watermarks. Do not invent a match; report unavailable images instead. Include source and licence information in manifest.csv. Create a ZIP no larger than 2 MB with up to four JPG, PNG or WebP images directly inside each product-ID folder. Replace ID with the numeric product ID exactly. Filenames may be chosen freely; images are sorted alphabetically ignoring case, and the first becomes the main image. Do not add any other folders. Provide the ZIP for download, or explicitly say if you cannot create it.\n\n${details.join('\n\n')}`;
        status.textContent = `${selected.length} ${selected.length === 1 ? 'product' : 'products'} selected. Review all results before importing.`;
        return true;
    };

    selectAll.addEventListener('change', () => {
        choices.forEach((choice, index) => { choice.checked = selectAll.checked && index < 60; });
        updatePrompt();
    });

    choices.forEach((choice) => {
        choice.addEventListener('change', updatePrompt);
        const form = document.querySelector(`[data-product-id="${choice.dataset.searchProduct}"]`);
        form.addEventListener('input', () => {
            if (choice.checked) updatePrompt();
        });
    });

    search.querySelector('[data-prepare-search]').addEventListener('click', () => {
        if (updatePrompt()) {
            output.focus();
            output.select();
        }
    });

    updatePrompt();
}
