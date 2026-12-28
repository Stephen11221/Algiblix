@extends('admin.layout')

@section('title', 'Categories without images')
@section('breadcrumb')
    <a href="{{ route('admin.categories.index') }}">Categories</a> / Categories without images
@endsection

@section('content')
    <div class="admin-page-heading">
        <div>
            <h1>Categories without images</h1>
            <p>Add an image to a category to remove it from this list.</p>
        </div>
        <a class="admin-button admin-button--light" href="{{ route('admin.categories.index') }}">All categories</a>
    </div>

    <section class="admin-panel">
        @if ($categories->isEmpty())
            <div class="admin-empty"><strong>{{ $categories->currentPage() > 1 ? 'No categories without images on this page.' : 'All categories have images.' }}</strong></div>
        @else
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Category</th><th>Products</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($categories as $category)
                            <tr>
                                <td><a class="admin-product-name" href="{{ route('admin.categories.edit', $category) }}">{{ $category->name }}</a></td>
                                <td>{{ number_format($category->products_count) }}</td>
                                <td><span @class(['admin-status', 'admin-status--active' => $category->is_active, 'admin-status--inactive' => ! $category->is_active])>{{ $category->is_active ? 'Live' : 'Hidden' }}</span></td>
                                <td><div class="admin-row-actions"><a href="{{ route('admin.categories.edit', $category) }}">Edit</a></div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="admin-pagination">{{ $categories->links() }}</div>
        @endif
    </section>
@endsection
