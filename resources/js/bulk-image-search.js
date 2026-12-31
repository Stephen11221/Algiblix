const search = document.querySelector('[data-image-search]');

if (search) {
    const choices = Array.from(document.querySelectorAll('[data-search-product]'));
    const selectAll = search.querySelector('[data-select-search-products]');
    const status = search.querySelector('[data-search-status]');
    const output = search.querySelector('[data-search-prompt]');

    selectAll.addEventListener('change', () => {
        choices.forEach((choice, index) => { choice.checked = selectAll.checked && index < 60; });
        status.textContent = selectAll.checked && choices.length > 60 ? 'Selected the first 60 products.' : '';
    });

    search.querySelector('[data-prepare-search]').addEventListener('click', () => {
        const selected = choices.filter((choice) => choice.checked);
        if (selected.length === 0 || selected.length > 60) {
            status.textContent = 'Select between 1 and 60 products.';
            return;
        }
        const details = selected.map((choice) => {
            const form = document.querySelector(`[data-product-id="${choice.dataset.searchProduct}"]`);
            const value = (name) => form.elements.namedItem(name).value.trim();
            return `Product ID: ${choice.dataset.searchProduct}\nName: ${value('name')}\nSKU: ${value('sku')}\nBrand: ${value('brand')}\nModel: ${value('model_number')}\nSpecifications: ${value('specifications')}`;
        });
        output.value = `Find four accurate, legally reusable images for each product below. Verify the exact model and avoid promotional banners and watermarks. Do not invent a match; report unavailable images instead. Include source and licence information in manifest.csv. Create a ZIP no larger than 2 MB with images at the root paths product-ID/01.jpg, product-ID/02.jpg, product-ID/03.jpg and product-ID/04.jpg (PNG or WebP may be used). Replace ID with the numeric product ID exactly. Do not add any other folders. Provide the ZIP for download, or explicitly say if you cannot create it.\n\n${details.join('\n\n')}`;
        status.textContent = `Prompt ready for ${selected.length} products. Copy it and review all results before importing.`;
        output.focus();
        output.select();
    });
}
