@extends('admin.layout')

@section('title', 'Categories')
@section('breadcrumb', 'Categories')

@section('content')
    <div class="admin-page-heading">
        <div><span class="admin-eyebrow">A PLACE FOR EVERYTHING</span><h1>Categories<span>.</span></h1><p>Keep your products easy to find.</p></div>
        <div class="admin-page-heading__actions">
            <a class="admin-button admin-button--light" href="{{ route('admin.categories.without-images') }}">Categories without images</a>
            <a class="admin-button admin-button--light" href="{{ route('admin.categories.duplicates') }}">Review possible duplicates</a>
            <a class="admin-button admin-button--template" href="{{ route('admin.categories.import.template') }}">Download Excel template <span>↓</span></a>
            <a class="admin-button admin-button--light" href="{{ route('admin.categories.import') }}">Import CSV <span>↑</span></a>
            <a class="admin-button admin-button--dark" href="{{ route('admin.categories.create') }}">Add a category <span>+</span></a>
        </div>
    </div>
    <section class="admin-panel">
        @if ($categories->total() > 0)
            <div class="admin-toolbar admin-toolbar--catalog-actions">
                <span class="admin-result-count">Categories with products are kept.</span>
                <form method="POST" action="{{ route('admin.categories.destroy-empty') }}" data-confirm="Permanently delete every empty category, including categories on other pages? Categories with products will be kept.">
                    @csrf
                    @method('DELETE')
                    <button class="admin-button admin-button--danger" type="submit">Delete all empty categories</button>
                </form>
            </div>
        @endif
        @if ($categories->isEmpty())
            <div class="admin-empty"><strong>No categories yet.</strong><p>Create a category before adding products.</p><a class="admin-link" href="{{ route('admin.categories.create') }}">Create your first category →</a></div>
        @else
            <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>CATEGORY</th><th>DESCRIPTION</th><th>PRODUCTS</th><th>STATUS</th><th>ORDER</th><th></th></tr></thead><tbody>
                @foreach ($categories as $category)
                    <tr>
                        <td><div class="admin-product-cell">@if ($category->image)<img src="{{ $category->image }}" alt="" loading="lazy">@else<div class="admin-product-placeholder">✳</div>@endif<a class="admin-product-name" href="{{ route('admin.categories.edit', $category) }}">{{ $category->name }}</a></div></td>
                        <td>{{ $category->description ?: '—' }}</td><td>{{ number_format($category->products_count) }}</td>
                        <td><span @class(['admin-status', 'admin-status--active' => $category->is_active, 'admin-status--inactive' => ! $category->is_active])>{{ $category->is_active ? 'Live' : 'Hidden' }}</span></td>
                        <td>{{ $category->sort_order }}</td>
                        <td><div class="admin-row-actions"><a href="{{ route('admin.categories.edit', $category) }}">Edit</a><form method="POST" action="{{ route('admin.categories.destroy', $category) }}" data-confirm="Delete {{ $category->name }}? Categories with products can’t be deleted.">@csrf @method('DELETE')<button type="submit">Delete</button></form></div></td>
                    </tr>
                @endforeach
            </tbody></table></div>
            <div class="admin-pagination">{{ $categories->links() }}</div>
        @endif
    </section>
@endsection
