@extends('admin.layout')

@section('title', 'Store branding')
@section('breadcrumb', 'Store branding')

@section('content')
    <div class="admin-page-heading">
        <div><span class="admin-eyebrow">STOREFRONT</span><h1>Store branding<span>.</span></h1><p>Change the name and logo customers see on the storefront.</p></div>
    </div>
    @if ($errors->any())
        <div class="admin-alert admin-alert--error" role="alert">Please check the highlighted fields and try again.</div>
    @endif
    <form class="admin-panel admin-edit-form" method="POST" enctype="multipart/form-data" action="{{ route('admin.branding.update') }}">
        @csrf
        @method('PUT')
        <div class="admin-form-grid">
            <label class="admin-field admin-field--wide">Store name <input name="store_name" value="{{ old('store_name', $storeName) }}" maxlength="80"><small class="admin-field-hint">Optional when a logo is uploaded; otherwise a store name is required.</small>@error('store_name')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
            <label class="admin-field">Logo size (%) <span>*</span><input name="logo_size" type="number" min="50" max="200" step="1" value="{{ old('logo_size', $logoSize) }}" required><small class="admin-field-hint">50–200%; 100% is the default. The logo may be limited on smaller screens.</small>@error('logo_size')<small class="admin-field-error">{{ $message }}</small>@enderror</label>
            <div class="admin-field admin-field--wide">
                <label for="store-logo">Store logo</label>
                @if ($logoPath)
                    <img class="admin-image-preview" src="{{ Storage::disk('public')->url($logoPath) }}" alt="Current store logo">
                    <label class="admin-check admin-image-remove"><input name="remove_logo" type="checkbox" value="1" @checked(old('remove_logo'))><span>Remove current logo</span></label>
                @endif
                <input id="store-logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp">
                <small class="admin-field-hint">JPG, PNG, or WebP; maximum 2 MB and 4,000 × 4,000 pixels. Uploading a logo replaces the current logo.</small>
                @error('logo')<small class="admin-field-error">{{ $message }}</small>@enderror
            </div>
        </div>
        <div class="admin-form-actions"><button class="admin-button admin-button--dark" type="submit">Save branding <span>→</span></button></div>
    </form>
@endsection
