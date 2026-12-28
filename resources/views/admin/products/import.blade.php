@extends('admin.layout')

@section('title', 'Import products')
@section('breadcrumb')
    <a href="{{ route('admin.products.index') }}">Products</a> / Import CSV
@endsection

@section('content')
    <div class="admin-page-heading">
        <div><span class="admin-eyebrow">GROW YOUR CATALOGUE</span><h1>Import products<span>.</span></h1><p>Upload a CSV exported from Excel to add products or update selected product details.</p></div>
        <a class="admin-button admin-button--template" href="{{ route('admin.products.import.template') }}">Download Excel template <span>↓</span></a>
    </div>

    @if ($errors->any())
        <div class="admin-alert admin-alert--error" role="alert">
            <strong>We couldn’t import this file:</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form class="admin-panel admin-edit-form" method="POST" enctype="multipart/form-data" action="{{ route('admin.products.import.store') }}">
        @csrf
        <div class="admin-form-grid">
            <label class="admin-field admin-field--wide" for="products-file">CSV file <span>*</span>
                <input id="products-file" name="file" type="file" accept=".csv,text/csv" required>
                <small class="admin-field-hint">Maximum file size: 5 MB. Export your Excel sheet as a comma-separated CSV file.</small>
            </label>
            <div class="admin-field admin-field--wide">
                <strong>Product matching</strong>
                <small class="admin-field-hint">The name column matches products already in your catalogue. For existing products, include only the fields you want to update; blank cells leave existing values unchanged.</small>
                <strong>Columns</strong>
                <small class="admin-field-hint">name is required. New products also require category, price, and stock_quantity.</small>
                <small class="admin-field-hint">Update fields: category, price, stock_quantity, description, specifications, compare_at_price, badge, is_active, is_featured, is_new</small>
                <small class="admin-field-hint">New category names are created automatically. Prices and stock must be whole numbers without currency symbols or thousands separators. Boolean values can be 1/0, true/false, yes/no, or on/off.</small>
                <small class="admin-field-hint">The whole file is rejected if any row is invalid.</small>
            </div>
            <div class="admin-field admin-field--wide">
                <strong>Example: update specifications only</strong>
                <code>name,specifications<br>Wireless Keyboard,USB-C connection and rechargeable battery</code>
            </div>
        </div>
        <div class="admin-form-actions">
            <a class="admin-button admin-button--light" href="{{ route('admin.products.index') }}">Cancel</a>
            <button class="admin-button admin-button--dark" type="submit">Import products <span>→</span></button>
        </div>
    </form>
@endsection
