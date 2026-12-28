@extends('admin.layout')

@section('title', 'Incomplete products')
@section('breadcrumb', 'Incomplete products')

@section('content')
    <div class="admin-page-heading">
        <div>
            <h1>Incomplete products</h1>
            <p>Products appear here when they miss a content requirement. Fix the flagged fields to clear them from this list.</p>
            <p class="admin-incomplete-count">
                <strong>{{ number_format($incompleteCount) }}</strong>
                <span>incomplete {{ Str::plural('product', $incompleteCount) }} remaining</span>
            </p>
        </div>
        <div class="admin-page-heading__actions">
            <a class="admin-button admin-button--template" href="{{ route('admin.products.missing-specifications.export') }}">Download missing specifications <span>↓</span></a>
            <a class="admin-button admin-button--light" href="{{ route('admin.products.index') }}">All products</a>
        </div>
    </div>

    <section class="admin-panel">
        <div class="admin-toolbar admin-toolbar--catalog-actions">
            <details class="admin-collapse">
                <summary>Bulk delete options</summary>
                <form method="POST" action="{{ route('admin.products.destroy-incomplete') }}" data-confirm="Permanently delete all incomplete products, including hidden products and products outside the current search and page? This cannot be undone.">
                    @csrf
                    @method('DELETE')
                    <button class="admin-button admin-button--danger" type="submit">Delete all incomplete products</button>
                </form>
            </details>
        </div>
        <form class="admin-toolbar" method="GET" action="{{ route('admin.products.incomplete') }}">
            <label class="admin-search">
                <span aria-hidden="true">⌕</span>
                <input type="search" name="search" value="{{ $search }}" maxlength="120" placeholder="Find a product..." aria-label="Search incomplete products">
            </label>
            <button class="admin-button admin-button--light" type="submit">Search</button>
            @if ($search !== '')
                <a class="admin-link" href="{{ route('admin.products.incomplete') }}">Clear</a>
            @endif
        </form>

        @if ($products->isEmpty())
            <div class="admin-empty">
                <strong>{{ $search !== '' || $products->currentPage() > 1 ? 'No incomplete products found on this page.' : 'All products meet the content requirements.' }}</strong>
            </div>
        @else
            <div class="admin-table-wrap">
                <table class="admin-table admin-completeness">
                    <thead>
                        <tr>
                            <th scope="col">Product</th>
                            <th scope="col">Category</th>
                            <th scope="col">Specifications · 150–240 words</th>
                            <th scope="col">Description · 270–300 words</th>
                            <th scope="col">Images · 3–4</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $row)
                            @php($product = $row['product'])
                            <tr>
                                <td><a class="admin-product-name" href="{{ route('admin.products.edit', $product) }}">{{ $product->name }}</a></td>
                                <td>{{ $product->category->name }}</td>
                                @foreach ($row['checks'] as $field => $check)
                                    <td>
                                        <span @class(['admin-status', 'admin-status--active' => $check['passed'], 'admin-status--incomplete' => ! $check['passed']])>
                                            {{ $check['count'] }} {{ $field === 'images' ? Str::plural('image', $check['count']) : Str::plural('word', $check['count']) }} · {{ $check['passed'] ? 'Meets target' : 'Needs review' }}
                                        </span>
                                    </td>
                                @endforeach
                                <td>
                                    <div class="admin-row-actions">
                                        <a href="{{ route('admin.products.edit', $product) }}">Edit product</a>
                                        <form method="POST" action="{{ route('admin.products.destroy', $product) }}" data-confirm="Delete {{ $product->name }}? This can’t be undone.">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="return_to" value="incomplete">
                                            <input type="hidden" name="search" value="{{ $search }}">
                                            <button type="submit" aria-label="Delete {{ $product->name }}">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($products->hasPages())
            <div class="admin-pagination">{{ $products->links() }}</div>
        @endif
    </section>
@endsection
