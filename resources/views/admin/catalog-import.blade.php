@extends('admin.layout')

@section('title', 'Import catalogue')
@section('breadcrumb')
    <a href="{{ route('admin.products.index') }}">Products</a> / Import catalogue
@endsection

@section('content')
    <div class="admin-page-heading">
        <div>
            <span class="admin-eyebrow">CATALOGUE IMPORT</span>
            <h1>Import catalogue<span>.</span></h1>
            <p>Upload an Excel catalogue or CSV, then add product images if needed.</p>
        </div>
        <a class="admin-button admin-button--template" href="{{ route('admin.catalog-import.image-template') }}">Download image template <span>↓</span></a>
    </div>

    @if (session('success'))
        <div class="admin-alert admin-alert--success" role="status">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="admin-alert admin-alert--error" role="alert">
            <strong>We couldn't complete the import:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form class="admin-panel admin-edit-form" method="POST" enctype="multipart/form-data" action="{{ route('admin.catalog-import.store') }}">
        @csrf
        <div class="admin-form-grid">
            <label class="admin-field admin-field--wide" for="catalog-file">
                Catalogue file <span>*</span>
                <input id="catalog-file" name="catalog" type="file" accept=".xlsx,.csv,text/csv" required>
                <small class="admin-field-hint">Upload an .xlsx workbook or CSV. Maximum 10 MB.</small>
            </label>

            <div class="admin-field admin-field--wide">
                <strong>Catalogue columns</strong>
                <small class="admin-field-hint">Product, Category, Price (KES), Stock, Specifications, Description</small>
                <small class="admin-field-hint">Existing products are matched by name and updated. New categories are created automatically.</small>
            </div>

            <label class="admin-field admin-field--wide" for="image-mapping">
                Image mapping CSV
                <input id="image-mapping" name="mapping" type="file" accept=".csv,text/csv">
                <small class="admin-field-hint">Optional. Download the image template, fill in image filenames, and upload it here.</small>
            </label>

            <label class="admin-field admin-field--wide" for="catalog-images">
                Product images
                <input id="catalog-images" name="images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple>
                <small class="admin-field-hint">Optional. Select the image files named in the image template. JPG, PNG, or WebP; maximum 2 MB each.</small>
            </label>
        </div>

        <div class="admin-form-actions">
            <a class="admin-button admin-button--light" href="{{ route('admin.products.index') }}">Cancel</a>
            <button class="admin-button admin-button--dark" type="submit">Import catalogue <span>→</span></button>
        </div>
    </form>
@endsection
