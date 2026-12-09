@if ($errors->any())
    <div class="admin-alert admin-alert--error" role="alert">Please check the highlighted fields and try again.</div>
@endif
<form class="admin-panel admin-edit-form" method="POST" enctype="multipart/form-data" action="{{ $slide->exists ? route('admin.slides.update', $slide) : route('admin.slides.store') }}">
    @csrf
    @if ($slide->exists) @method('PUT') @endif
    <div class="admin-form-grid">
        <label class="admin-field admin-field--wide">Small heading <span>*</span><input name="eyebrow" value="{{ old('eyebrow', $slide->eyebrow) }}" maxlength="120" required>@error('eyebrow')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field admin-field--wide">Main heading <span>*</span><input name="title" value="{{ old('title', $slide->title) }}" maxlength="255" required>@error('title')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field admin-field--wide">Description<textarea name="description" rows="3" maxlength="500" placeholder="A short message to customers">{{ old('description', $slide->description) }}</textarea>@error('description')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field">Button label <span>*</span><input name="button_text" value="{{ old('button_text', $slide->button_text) }}" maxlength="80" required>@error('button_text')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field">Button destination <span>*</span><input name="button_url" value="{{ old('button_url', $slide->button_url) }}" maxlength="2048" placeholder="#categories or https://example.com" required>@error('button_url')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <div class="admin-field admin-field--wide">
            <label for="slide-image">Slide image</label>
            @if ($slide->image)
                <img class="admin-image-preview admin-slide-preview" src="{{ $slide->image }}" alt="Current image for {{ $slide->title }}">
                <label class="admin-check admin-image-remove"><input name="remove_image" type="checkbox" value="1"><span>Remove current image</span></label>
            @endif
            <input id="slide-image" name="image" type="file" accept="image/jpeg,image/png,image/webp">
            <small class="admin-field-hint">JPG, PNG, or WebP. Maximum 2 MB; use a wide image for the best result.</small>
            @error('image')<small class="admin-field-error">{{ $message }}</small>@enderror
        </div>
        <label class="admin-field admin-field--wide">Or use an image URL<input name="image_url" type="url" value="{{ old('image_url', $slide->image_url) }}" placeholder="https://example.com/slide.jpg">@error('image_url')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
        <label class="admin-field">Display order <span>*</span><input name="sort_order" type="number" min="0" max="65535" step="1" value="{{ old('sort_order', $slide->sort_order ?? 0) }}" required>@error('sort_order')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
    </div>
    <div class="admin-check-grid">
        <label class="admin-check"><input name="is_active" type="checkbox" value="1" @checked(old('is_active', $slide->is_active ?? true))><span><strong>Show on storefront</strong><small>Active slides are included in the homepage slider.</small></span></label>
    </div>
    <div class="admin-form-actions"><a class="admin-button admin-button--light" href="{{ route('admin.slides.index') }}">Cancel</a><button class="admin-button admin-button--dark" type="submit">{{ $slide->exists ? 'Save changes' : 'Add slide' }} <span>→</span></button></div>
</form>
