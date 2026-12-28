@extends('admin.layout')

@section('title', 'Possible duplicate categories')
@section('breadcrumb')
    <a href="{{ route('admin.categories.index') }}">Categories</a> / Possible duplicates
@endsection

@section('content')
    <div class="admin-page-heading">
        <div>
            <h1>Possible duplicate categories</h1>
            <p>Review similar names before making changes. No categories are merged automatically. Suggestions favor images, then product counts.</p>
        </div>
        <div class="admin-page-heading__actions">
            <a class="admin-button admin-button--light" href="{{ route('admin.categories.duplicates') }}">Refresh results</a>
            <a class="admin-button admin-button--light" href="{{ route('admin.categories.index') }}">All categories</a>
        </div>
    </div>
    <section class="admin-panel">
        @include('admin.categories.duplicate-results', ['matches' => $matches])
    </section>
@endsection
