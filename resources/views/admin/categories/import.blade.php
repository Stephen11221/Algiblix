@extends('admin.layout')

@section('title', 'Import categories')
@section('breadcrumb')
    <a href="{{ route('admin.categories.index') }}">Categories</a> / Import CSV
@endsection

@section('content')
    <div class="admin-page-heading">
        <div><span class="admin-eyebrow">A PLACE FOR EVERYTHING</span><h1>Import categories<span>.</span></h1><p>Upload a CSV exported from Excel to add or update categories.</p></div>
        <a class="admin-button admin-button--template" href="{{ route('admin.categories.import.template') }}">Download Excel template <span>↓</span></a>
    </div>

    @if ($errors->any())
        <div class="admin-alert admin-alert--error" role="alert">
            <strong>We couldn’t import this file:</strong>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form class="admin-panel admin-edit-form" method="POST" enctype="multipart/form-data" action="{{ route('admin.categories.import.store') }}">
        @csrf
        <div class="admin-form-grid">
            <label class="admin-field admin-field--wide" for="categories-file">CSV file <span>*</span>
                <input id="categories-file" name="file" type="file" accept=".csv,text/csv" required>
                <small class="admin-field-hint">Maximum file size: 5 MB. Export your Excel sheet as a comma-separated CSV file.</small>
            </label>
            <div class="admin-field admin-field--wide">
                <strong>Required column</strong>
                <small class="admin-field-hint">name</small>
                <strong>Optional columns</strong>
                <small class="admin-field-hint">description, image_url, sort_order, is_active</small>
                <small class="admin-field-hint">Category names generate their URL slug. Names that generate duplicate slugs are rejected. Boolean values can be 1/0, true/false, yes/no, or on/off.</small>
                <small class="admin-field-hint">Existing categories with a matching name are updated. The whole file is rejected if any row is invalid. Blank optional cells leave existing values unchanged.</small>
            </div>
            <div class="admin-field admin-field--wide">
                <strong>Example</strong>
                <code>name,description,image_url,sort_order,is_active<br>Accessories,Everyday tech essentials,,9,1</code>
            </div>
        </div>
        <div class="admin-form-actions">
            <a class="admin-button admin-button--light" href="{{ route('admin.categories.index') }}">Cancel</a>
            <button class="admin-button admin-button--dark" type="submit">Import categories <span>→</span></button>
        </div>
    </form>
@endsection
