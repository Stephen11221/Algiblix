@extends('admin.layout')

@section('title', 'Edit incomplete products')
@section('breadcrumb', 'Incomplete products')

@section('content')
    <div class="admin-page-heading">
        <div>
            <h1>Edit incomplete products: {{ $category->name }}</h1>
            <p>{{ $products->count() }} incomplete {{ Str::plural('product', $products->count()) }} in this category. Changes are saved product by product.</p>
        </div>
        <div class="admin-page-heading__actions">
            <a class="admin-button admin-button--light" href="{{ route('admin.products.incomplete', ['category_id' => $category->id]) }}">Back to incomplete products</a>
        </div>
    </div>

    <section class="admin-panel admin-edit-form" data-image-search>
        <h2>Search for product images with AI</h2>
        <p>The first 60 products are selected automatically. Adjust the selection below; the prompt updates automatically and can be copied into ChatGPT. Check every image and its licence before importing; AI can make mistakes. Product details are shared only when you paste them into ChatGPT.</p>
        <div class="admin-toolbar">
            <label class="admin-check"><input type="checkbox" data-select-search-products><span>Select first 60 products</span></label>
            <button type="button" class="admin-button admin-button--light" data-prepare-search>Select prompt to copy</button>
            <a class="admin-button admin-button--light" href="https://chatgpt.com/" target="_blank" rel="noopener noreferrer">Open ChatGPT ↗</a>
            <span data-search-status role="status" aria-live="polite">Loading prompt. If it does not appear, refresh the page or contact your administrator.</span>
        </div>
        <label class="admin-field">Prompt to copy
            <textarea rows="8" readonly data-search-prompt></textarea>
        </label>
    </section>

    <form class="admin-panel admin-edit-form" method="POST" enctype="multipart/form-data" action="{{ route('admin.products.incomplete.bulk.images', $category) }}" data-confirm="Import these reviewed images? The selected mode may replace existing images, and products receiving or reusing images may become public.">
        @csrf
        <h2>Import reviewed image ZIP</h2>
        <a class="admin-button admin-button--light" href="{{ route('admin.products.incomplete.bulk.images.example') }}">Download example ZIP</a>
        <p class="admin-field-hint">The example contains placeholder IDs and images. Read and remove its README, then replace the folders and pictures before uploading.</p>
        <p class="admin-field-hint">Maximum 2 MB and 301 files per ZIP, including the optional manifest; each image must be at most 6,000 × 6,000 pixels and 12 megapixels. Put up to four JPG, PNG or WebP images directly inside each product-ID folder; filenames may be chosen freely. Images are sorted alphabetically, ignoring case; the first is the main image when replacing. Existing matching images are reused without creating copies; unique images fill available slots in order and the rest are skipped. Products receiving or reusing images have visibility enabled and may become public. Hidden categories stay hidden; skipped products remain unchanged. Files must be reviewed before upload.</p>
        @if ($errors->any())<div class="admin-alert admin-alert--error" role="alert">@foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
        <label class="admin-field">ZIP file<input type="file" name="archive" accept=".zip,application/zip" required></label>
        <label class="admin-field">Existing images
            <select name="mode" required><option value="retain">Retain and add images</option><option value="replace">Replace image sets</option></select>
        </label>
        <label class="admin-check"><input type="checkbox" name="reviewed" value="1" required><span>I checked the product IDs, images and reuse licences.</span></label>
        <button class="admin-button admin-button--dark" type="submit">Import images</button>
    </form>

    <div data-bulk-editor>
        <div class="admin-toolbar">
            <button class="admin-button admin-button--dark" type="button" data-save-all disabled>Save all changes</button>
            <span role="status" aria-live="polite" data-bulk-status></span>
        </div>
        <noscript><div class="admin-alert admin-alert--error">JavaScript is required to save changes on this page.</div></noscript>
        <p class="admin-field-hint">Only changed products are saved. Selecting 1–4 new images replaces that product's entire image set; leave the upload empty to keep it. PHP upload limits: {{ ini_get('upload_max_filesize') }} per file, {{ ini_get('post_max_size') }} per product. Other server limits may also apply. Replaced files are retained in storage.</p>

        @forelse ($products as $product)
            <label class="admin-check"><input type="checkbox" data-search-product="{{ $product->id }}" @checked($loop->index < 60)><span>Select {{ $product->name }} for AI search</span></label>
            <form class="admin-panel admin-edit-form" method="POST" enctype="multipart/form-data" action="{{ route('admin.products.incomplete.bulk.update', [$category, $product]) }}" data-bulk-product data-product-id="{{ $product->id }}">
                @csrf
                <input type="hidden" name="version" value="{{ $product->bulkEditVersion() }}">
                <input type="hidden" name="image_count" value="0">
                <fieldset>
                    <legend><strong>{{ $product->name }}</strong></legend>
                    <div class="admin-form-grid">
                        <label class="admin-field admin-field--wide">Product name <span>*</span><input name="name" value="{{ $product->name }}" maxlength="255" required></label>
                        <label class="admin-field">SKU<input name="sku" value="{{ $product->sku }}" maxlength="255"></label>
                        <label class="admin-field">Brand<input name="brand" value="{{ $product->brand }}" maxlength="255"></label>
                        <label class="admin-field">Model number<input name="model_number" value="{{ $product->model_number }}" maxlength="255"></label>
                        <label class="admin-field">Category <span>*</span>
                            <select name="category_id" required>
                                @foreach ($categories as $option)
                                    <option value="{{ $option->id }}" @selected($option->id === (int) $product->category_id)>{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="admin-field admin-field--wide">Specifications
                            <textarea name="specifications" rows="6" maxlength="10000">{{ $product->specifications }}</textarea>
                            <small class="admin-field-hint">150–240 words for a complete product.</small>
                        </label>
                        <label class="admin-field admin-field--wide">Description
                            <textarea name="description" rows="8" maxlength="10000">{{ $product->description }}</textarea>
                            <small class="admin-field-hint">270–300 words for a complete product.</small>
                        </label>
                        <div class="admin-field admin-field--wide">
                            <span>Current images</span>
                            <div class="admin-product-gallery">
                                @if ($product->image)
                                    <img class="admin-image-preview" src="{{ $product->image }}" alt="Current main image for {{ $product->name }}">
                                @endif
                                @foreach ($product->gallery_image_paths ?? [] as $path)
                                    <img class="admin-image-preview" src="{{ Storage::disk('public')->url($path) }}" alt="Additional image for {{ $product->name }}">
                                @endforeach
                            </div>
                            <label for="images-{{ $product->id }}">Replace image set</label>
                            <input id="images-{{ $product->id }}" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
                            <small class="admin-field-hint">JPG, PNG or WebP; up to 4 images, 20 MB and 6,000 × 6,000 pixels each. The first is the main image.</small>
                        </div>
                    </div>
                </fieldset>
                <p role="status" aria-live="polite" data-product-status></p>
            </form>
        @empty
            <div class="admin-empty"><strong>No incomplete products in this category.</strong></div>
        @endforelse
    </div>
@endsection
