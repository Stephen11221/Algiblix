@if ($errors->any())
    <div class="admin-alert admin-alert--error" role="alert">Please check the highlighted fields and try again.</div>
@endif
<form class="admin-panel admin-edit-form" method="POST" enctype="multipart/form-data" action="{{ $product->exists ? route('admin.products.update', $product) : route('admin.products.store') }}">
    @csrf
    @if ($product->exists) @method('PUT') @endif
    <div class="admin-form-grid">
        @if ($product->exists)
            @php
                $imagePrompt = <<<PROMPT
                Generate exactly **four separate, high-resolution product images** of the {$product->name}.

                First, research the exact product model and use reliable manufacturer or retailer reference images to ensure visual accuracy.

                Generate four independent images, one at a time:

                1. **Image 1:** Front view.
                2. **Image 2:** Back view.
                3. **Image 3:** Side view.
                4. **Image 4:** Angled 45-degree view.
                **Mandatory requirements:**

                - Generate four separate, individually downloadable image files.
                - Each image must show only one complete product from one viewing angle.
                - Never combine multiple views into a collage, grid, contact sheet or composite.
                - Use a pure white background (#FFFFFF).
                - Use a square 1:1 aspect ratio.
                - Use high-resolution output, preferably 2048 × 2048 pixels or higher, where supported.
                - Use professional e-commerce studio lighting.
                - Maintain identical product design, colour, branding, materials and proportions across all four images.
                - Preserve verified button placement and physical features.
                - Do not invent unverified product features.
                - Do not include watermarks, promotional text, packaging or additional accessories.
                - Keep the product centred and fully visible with sufficient white space.
                - Generate each image independently using a separate image-generation operation.
                - Do not stop after generating the first image. Continue until all four images are generated.
                - If four independent images cannot be generated, explicitly state the limitation instead of combining them.
                Start researching and generating immediately without asking questions.

                Identify the images as AI-generated outside the images themselves and disclose any uncertainty regarding the product's actual appearance.
                PROMPT;
            @endphp
            <div class="admin-field--wide flex flex-wrap gap-2">
                <a class="admin-button admin-button--light" href="https://www.pinterest.com/search/pins/?q={{ rawurlencode($product->name) }}" target="_blank" rel="noopener noreferrer" aria-label="Find images of {{ $product->name }} on Pinterest (opens in a new tab)">Find images on Pinterest ↗</a>
                <a class="admin-button admin-button--light" href="https://chatgpt.com/?q={{ rawurlencode($imagePrompt) }}" target="_blank" rel="noopener noreferrer" aria-label="Request 4 images of {{ $product->name }} with ChatGPT (opens in a new tab)">Search with ChatGPT ↗</a>
            </div>
        @endif
        <label class="admin-field admin-field--wide">Product name <span>*</span><input name="name" value="{{ old('name', $product->name) }}" maxlength="255" required>@error('name')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field">Category <span>*</span><select name="category_id" required><option value="">Choose a category</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>{{ $category->name }}</option>@endforeach</select>@error('category_id')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field">Price (KSh) <span>*</span><input name="price" type="number" min="0" step="1" value="{{ old('price', $product->price) }}" required>@error('price')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field">Compare-at price (KSh)<input name="compare_at_price" type="number" min="0" step="1" value="{{ old('compare_at_price', $product->compare_at_price) }}">@error('compare_at_price')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field">Stock quantity <span>*</span><input name="stock_quantity" type="number" min="0" step="1" value="{{ old('stock_quantity', $product->stock_quantity ?? 0) }}" required>@error('stock_quantity')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <div class="admin-field admin-field--wide">
            <strong>Four-image product set</strong>
            <small class="admin-field-hint">Add one main image below, then choose up to three additional images.</small>
            <label for="product-image">Main product image (1 of 4)</label>
            @if ($product->image)
                <img class="admin-image-preview" src="{{ $product->image }}" alt="Current image for {{ $product->name }}">
                <label class="admin-check admin-image-remove"><input name="remove_image" type="checkbox" value="1" @checked(old('remove_image'))><span>Remove current image</span></label>
            @endif
            <input id="product-image" name="image" type="file" accept="image/jpeg,image/png,image/webp">
            <small class="admin-field-hint">JPG, PNG, or WebP. Maximum 20 MB and 6,000 × 6,000 pixels; images will be stored in public storage.</small>
            @error('image')<small class="admin-field-error">{{ $message }}</small>@enderror
        </div>
        <label class="admin-field admin-field--wide">Or use an image URL<input name="image_url" type="url" value="{{ old('image_url', $product->image_url) }}" placeholder="https://example.com/product.jpg">@error('image_url')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <div class="admin-field admin-field--wide">
            <label for="product-images">Upload a complete set of images</label>
            <input id="product-images" name="product_images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
            <small class="admin-field-hint">Select 1–4 images at once, maximum 20 MB and 6,000 × 6,000 pixels each. The first image becomes the main image; the remaining images become additional images.</small>
            @error('product_images')<small class="admin-field-error">{{ $message }}</small>@enderror
            @foreach ($errors->get('product_images.*') as $fileErrors)
                @foreach ($fileErrors as $message)
                    <small class="admin-field-error">{{ $message }}</small>
                @endforeach
            @endforeach
        </div>
        <div class="admin-field admin-field--wide">
            <label for="gallery-images">Additional product images (2–4)</label>
            @if ($product->gallery_image_paths)
                <div class="admin-product-gallery">
                    @foreach ($product->gallery_image_paths as $path)
                        <label>
                            <img class="admin-image-preview" src="{{ Storage::disk('public')->url($path) }}" alt="Product image {{ $loop->iteration + 1 }}">
                            <span><input name="remove_gallery_images[]" type="checkbox" value="{{ $path }}" @checked(in_array($path, (array) old('remove_gallery_images', []), true))> Remove image {{ $loop->iteration + 1 }}</span>
                        </label>
                    @endforeach
                </div>
            @endif
            <input id="gallery-images" name="gallery_images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
            <small class="admin-field-hint">Upload up to 3 additional images, 20 MB each and 6,000 × 6,000 pixels maximum. The main image counts toward the 3–4 required images.</small>
            @error('gallery_images')<small class="admin-field-error">{{ $message }}</small>@enderror
            @foreach ($errors->get('gallery_images.*') as $fileErrors)
                @foreach ($fileErrors as $message)
                    <small class="admin-field-error">{{ $message }}</small>
                @endforeach
            @endforeach
        </div>
        <label class="admin-field">Badge<input name="badge" value="{{ old('badge', $product->badge) }}" maxlength="50" placeholder="e.g. Best seller">@error('badge')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field admin-field--wide">Specifications<textarea name="specifications" rows="6" maxlength="10000">{{ old('specifications', $product->specifications) }}</textarea><small class="admin-field-hint">150–240 words for a complete product.</small>@error('specifications')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field admin-field--wide">Description<textarea name="description" rows="8" maxlength="10000">{{ old('description', $product->description) }}</textarea><small class="admin-field-hint">270–300 words for a complete product.</small>@error('description')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
    </div>
    <div class="admin-check-grid">
        <label class="admin-check"><input name="is_active" type="checkbox" value="1" @checked(old('is_active', $product->is_active ?? true))><span><strong>Visible on storefront</strong><small>Customers can find and buy this product.</small></span></label>
        <label class="admin-check"><input name="is_featured" type="checkbox" value="1" @checked(old('is_featured', $product->is_featured ?? false))><span><strong>Featured pick</strong><small>Show it in Promoted products on the homepage.</small></span></label>
        <label class="admin-check"><input name="is_new" type="checkbox" value="1" @checked(old('is_new', $product->is_new ?? false))><span><strong>New arrival</strong><small>Show it in the new arrivals row.</small></span></label>
    </div>
    <div class="admin-form-actions"><a class="admin-button admin-button--light" href="{{ route('admin.products.index') }}">Cancel</a><button class="admin-button admin-button--dark" type="submit">{{ $product->exists ? 'Save changes' : 'Add product' }} <span>→</span></button></div>
</form>
