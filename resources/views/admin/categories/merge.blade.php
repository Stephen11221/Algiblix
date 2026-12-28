@extends('admin.layout')

@section('title', 'Merge categories')
@section('breadcrumb')
    <a href="{{ route('admin.categories.duplicates') }}">Possible duplicates</a> / Merge categories
@endsection

@section('content')
    <div class="admin-page-heading">
        <div>
            <h1>Merge categories</h1>
            <p>Choose the category to keep. Products from the other category will be moved into it.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="admin-alert admin-alert--error" role="alert">
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form class="admin-panel admin-edit-form" method="POST" action="{{ route('admin.categories.merge') }}">
        @csrf
        <input type="hidden" name="first_id" value="{{ $first->id }}">
        <input type="hidden" name="second_id" value="{{ $second->id }}">
        <fieldset class="admin-check-grid">
            <legend>Category to keep</legend>
            @foreach ([$first, $second] as $category)
                <label class="admin-check">
                    <input type="radio" name="keep_id" value="{{ $category->id }}" @checked((string) old('keep_id', $recommended) === (string) $category->id) required>
                    <span><strong>{{ $category->name }} @if ($category->id === $recommended) (suggested) @endif</strong><small>{{ number_format($category->products_count) }} {{ Str::plural('product', $category->products_count) }} · {{ $category->image ? 'Has image' : 'No image' }} · {{ $category->is_active ? 'Live' : 'Hidden' }}</small></span>
                </label>
            @endforeach
        </fieldset>
        <p>The other category and its details will be deleted. Its uploaded image files will be retained. This cannot be undone.</p>
        <div class="admin-form-actions">
            <a class="admin-button admin-button--light" href="{{ route('admin.categories.duplicates') }}">Cancel</a>
            <button class="admin-button admin-button--danger" type="submit">Confirm merge</button>
        </div>
    </form>
@endsection
