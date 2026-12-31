@extends('admin.layout')

@section('title', 'Products')
@section('breadcrumb', 'Products')

@section('content')
    <div class="admin-page-heading admin-page-heading--products">
        <div><span class="admin-eyebrow">YOUR CATALOGUE</span><h1>Products<span>.</span></h1><p>All the good things in your store, in one place.</p></div>
        <div class="admin-page-heading__actions">
            <a class="admin-button admin-button--template" href="{{ route('admin.catalog-import') }}">Import catalogue <span>⇧</span></a>
            <a class="admin-button admin-button--template" href="{{ route('admin.products.import.template') }}">Download Excel template <span>↓</span></a>
            <a class="admin-button admin-button--light" href="{{ route('admin.products.import') }}">Import CSV <span>↑</span></a>
            <a class="admin-button admin-button--dark" href="{{ route('admin.products.create') }}">Add a product <span>+</span></a>
        </div>
    </div>
    <section class="admin-panel">
        <div class="admin-toolbar admin-toolbar--catalog-actions">
            <a class="admin-link" href="{{ route('admin.products.incomplete') }}">Check incomplete products →</a>
            @if ($hasProducts)
                <form method="POST" action="{{ route('admin.products.destroy-all') }}" data-confirm="Delete every product in the catalogue, including hidden products and products outside the current search? They can be restored from the archive.">
                    @csrf
                    @method('DELETE')
                    <button class="admin-button admin-button--danger" type="submit">Delete all products</button>
                </form>
            @endif
        </div>
        <form class="admin-toolbar" method="POST" action="{{ route('admin.products.category-visibility.update') }}" data-confirm="Change visibility for all non-archived products in the selected category, including products outside the current search and page?">
            @csrf
            @method('PATCH')
            <label class="admin-field">Category for bulk visibility
                <select name="category_id" required>
                    <option value="">Select a category</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
                @error('category_id')<span class="admin-field-error">{{ $message }}</span>@enderror
                @error('is_active')<span class="admin-field-error">{{ $message }}</span>@enderror
                <small class="admin-field-hint">A product is visible only if its category is also active.</small>
            </label>
            <button class="admin-button admin-button--light" name="is_active" value="1" type="submit">Show all</button>
            <button class="admin-button admin-button--light" name="is_active" value="0" type="submit">Hide all</button>
        </form>
        <form class="admin-toolbar" method="GET" action="{{ route('admin.products.index') }}">
            <label class="admin-search"><span aria-hidden="true">⌕</span><input name="search" value="{{ $search }}" placeholder="Find a product..." aria-label="Search products"></label>
            <span class="admin-result-count">{{ $products->total() }} {{ Str::plural('product', $products->total()) }}</span>
            @if ($search !== '')<a class="admin-link" href="{{ route('admin.products.index') }}">Clear</a>@endif
        </form>
        @if ($products->isEmpty())
            <div class="admin-empty"><strong>{{ $search !== '' ? 'No products found.' : 'Your catalogue is ready for its first product.' }}</strong><p>{{ $search !== '' ? 'Try another search.' : 'Add a product and it will appear on your storefront.' }}</p>@if ($search === '')<a class="admin-link" href="{{ route('admin.products.create') }}">Add your first product →</a>@endif</div>
        @else
            <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>PRODUCT</th><th>CATEGORY</th><th>PRICE</th><th>STOCK</th><th>STATUS</th><th></th></tr></thead><tbody>
                @foreach ($products as $product)
                    <tr>
                        <td><div class="admin-product-cell">@if ($product->image)<img src="{{ $product->image }}" alt="" loading="lazy">@else<div class="admin-product-placeholder">✳</div>@endif<a class="admin-product-name" href="{{ route('admin.products.edit', $product) }}">{{ $product->name }}</a></div></td>
                        <td>{{ $product->category->name }}</td><td>KSh {{ number_format($product->price) }}</td><td>{{ number_format($product->stock_quantity) }}</td>
                        <td><span @class(['admin-status', 'admin-status--active' => $product->is_active, 'admin-status--inactive' => ! $product->is_active])>{{ $product->is_active ? 'Live' : 'Hidden' }}</span></td>
                        <td><div class="admin-row-actions"><a href="{{ route('admin.products.edit', $product) }}">Edit</a><form method="POST" action="{{ route('admin.products.destroy', $product) }}" data-confirm="Delete {{ $product->name }}? You can restore it from the archive.">@csrf @method('DELETE')<button type="submit">Delete</button></form></div></td>
                    </tr>
                @endforeach
            </tbody></table></div>
            <div class="admin-pagination">{{ $products->links() }}</div>
        @endif
    </section>
@endsection
