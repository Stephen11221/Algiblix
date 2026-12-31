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

    <div data-bulk-editor>
        <div class="admin-toolbar">
            <button class="admin-button admin-button--dark" type="button" data-save-all disabled>Save all changes</button>
            <span role="status" aria-live="polite" data-bulk-status></span>
        </div>
        <noscript><div class="admin-alert admin-alert--error">JavaScript is required to save changes on this page.</div></noscript>
        <p class="admin-field-hint">Only changed products are saved. Selecting 1–4 new images replaces that product's entire image set; leave the upload empty to keep it. PHP upload limits: {{ ini_get('upload_max_filesize') }} per file, {{ ini_get('post_max_size') }} per product. Other server limits may also apply. Replaced files are retained in storage.</p>

        @forelse ($products as $product)
            <form class="admin-panel admin-edit-form" method="POST" enctype="multipart/form-data" action="{{ route('admin.products.incomplete.bulk.update', [$category, $product]) }}" data-bulk-product>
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
