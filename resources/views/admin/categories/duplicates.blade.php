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
        <a class="admin-button admin-button--light" href="{{ route('admin.categories.index') }}">All categories</a>
    </div>
    <p class="admin-alert admin-alert--error" role="alert" data-duplicate-error hidden>Could not refresh duplicate categories. Check your connection or sign in again.</p>
    <section class="admin-panel" data-duplicate-results data-refresh-url="{{ route('admin.categories.duplicates', ['results' => 1]) }}">
        @include('admin.categories.duplicate-results', ['matches' => $matches])
    </section>
@endsection
