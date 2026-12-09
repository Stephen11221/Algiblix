@if ($errors->any())
    <div class="admin-alert admin-alert--error" role="alert">Please check the highlighted fields and try again.</div>
@endif
<form class="admin-panel admin-edit-form" method="POST" enctype="multipart/form-data" action="{{ $category->exists ? route('admin.categories.update', $category) : route('admin.categories.store') }}">
    @csrf
    @if ($category->exists) @method('PUT') @endif
    <div class="admin-form-grid">
        <label class="admin-field admin-field--wide">Category name <span>*</span><input name="name" value="{{ old('name', $category->name) }}" maxlength="255" required>@error('name')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field admin-field--wide">Short description<textarea name="description" rows="3" maxlength="160" placeholder="A short line shown beneath the category name">{{ old('description', $category->description) }}</textarea>@error('description')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <div class="admin-field admin-field--wide">
            <label for="category-image">Category image</label>
            @if ($category->image)
                <img class="admin-image-preview" src="{{ $category->image }}" alt="Current image for {{ $category->name }}">
                @if ($category->image_path)
                    <label class="admin-check admin-image-remove"><input name="remove_image" type="checkbox" value="1"><span>Remove current image</span></label>
                @endif
            @endif
            <input id="category-image" name="image" type="file" accept="image/jpeg,image/png,image/webp">
            <small class="admin-field-hint">JPG, PNG, or WebP. Maximum 2 MB; images will be stored in public storage.</small>
            @error('image')<small class="admin-field-error">{{ $message }}</small>@enderror
        </div>
        <label class="admin-field admin-field--wide">Or use an image URL<input name="image_url" type="url" value="{{ old('image_url', $category->image_url) }}" placeholder="https://example.com/category.jpg">@error('image_url')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field">Sort order <span>*</span><input name="sort_order" type="number" min="0" max="65535" step="1" value="{{ old('sort_order', $category->sort_order ?? 0) }}" required>@error('sort_order')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
    </div>
    <div class="admin-check-grid">
        <label class="admin-check"><input name="is_active" type="checkbox" value="1" @checked(old('is_active', $category->is_active ?? true))><span><strong>Visible on storefront</strong><small>Active categories appear in the public shop.</small></span></label>
    </div>
    <div class="admin-form-actions"><a class="admin-button admin-button--light" href="{{ route('admin.categories.index') }}">Cancel</a><button class="admin-button admin-button--dark" type="submit">{{ $category->exists ? 'Save changes' : 'Add category' }} <span>→</span></button></div>
</form>
