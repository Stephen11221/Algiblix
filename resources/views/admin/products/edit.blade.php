@extends('admin.layout')

@section('title', 'Edit product')
@section('breadcrumb')
    <a href="{{ route('admin.products.index') }}">Products</a> / Edit product
@endsection

@section('content')
    <div class="admin-page-heading"><div><span class="admin-eyebrow">MAKE IT JUST RIGHT</span><h1>Edit product<span>.</span></h1><p>Update {{ $product->name }}.</p></div></div>
    @if ($product->excluded_from_incomplete)
        <div class="admin-panel admin-edit-form">
            <p>This product was excluded from incomplete review. Missing content has not been filled automatically.</p>
            <form method="POST" action="{{ route('admin.products.incomplete.restore-review', $product) }}">
                @csrf
                @method('PATCH')
                <button class="admin-button admin-button--light" type="submit">Return to incomplete review</button>
            </form>
        </div>
    @endif
    <details class="admin-panel admin-edit-form mb-4" @if ($errors->imagePrompt->any()) open @endif>
        <summary class="cursor-pointer font-bold">Edit shared ChatGPT image prompt</summary>
        <form method="POST" action="{{ route('admin.products.image-prompt.update') }}" class="mt-4">
            @csrf
            @method('PUT')
            <label class="admin-field">Image prompt
                <textarea name="image_prompt" rows="5" maxlength="4000" required>{{ old('image_prompt', $imagePrompt) }}</textarea>
                <small class="admin-field-hint">This prompt applies to all products. Include {product_name} where the product name should appear.</small>
                @error('image_prompt', 'imagePrompt')<small class="admin-field-error">{{ $message }}</small>@enderror
            </label>
            <div class="admin-form-actions"><button class="admin-button admin-button--dark" type="submit">Save prompt</button></div>
        </form>
    </details>
    @include('admin.products.form')
@endsection
