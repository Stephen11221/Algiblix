@extends('admin.layout')

@section('title', 'Incomplete products')
@section('breadcrumb', 'Incomplete products')

@section('content')
    <div class="admin-page-heading">
        <div>
            <h1>Incomplete products</h1>
            <p>Products appear here when they miss a content requirement. Fix the flagged fields or publish and exclude them from review. Excluded products can be returned to review from their edit page.</p>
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
                <form method="POST" action="{{ route('admin.products.destroy-incomplete') }}" data-confirm="Delete all incomplete products, including hidden products and products outside the current search and page? They can be restored from the archive.">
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
            <label class="admin-field">Category
                <select name="category_id">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }} ({{ number_format($categoryCounts[$category->id] ?? 0) }} incomplete)</option>
                    @endforeach
                </select>
                <small class="admin-field-hint">Category counts include all incomplete products, regardless of search.</small>
            </label>
            <label class="admin-field">Brand
                <select name="brand">
                    <option value="">All brands</option>
                    @foreach ($brands as $option)
                        <option value="{{ $option }}" @selected($brand === $option)>{{ $option }}</option>
                    @endforeach
                </select>
            </label>
            <label class="admin-field">Image status
                <select name="image_status">
                    <option value="">All image statuses</option>
                    <option value="missing" @selected($imageStatus === 'missing')>No images</option>
                    <option value="incomplete" @selected($imageStatus === 'incomplete')>Needs review</option>
                    <option value="complete" @selected($imageStatus === 'complete')>Meets image target</option>
                </select>
            </label>
            <button class="admin-button admin-button--light" type="submit">Filter</button>
            @if ($search !== '' || $categoryId !== null || $brand !== '' || $imageStatus !== '')
                <a class="admin-link" href="{{ route('admin.products.incomplete') }}">Clear</a>
            @endif
            @if ($categoryId !== null)
                <a class="admin-button admin-button--light" href="{{ route('admin.products.incomplete.bulk.edit', $categoryId) }}">Edit category products</a>
            @endif
        </form>

        @if ($products->isEmpty())
            <div class="admin-empty">
                <strong>{{ $search !== '' || $categoryId !== null || $brand !== '' || $imageStatus !== '' || $products->currentPage() > 1 ? 'No incomplete products found on this page.' : 'No products need incomplete review.' }}</strong>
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
                            @php($editUrl = route('admin.products.edit', ['product' => $product, 'return_to' => 'incomplete', 'return_category_id' => $categoryId, 'return_search' => $search, 'return_brand' => $brand, 'return_image_status' => $imageStatus]))
                            <tr>
                                <td><a class="admin-product-name" href="{{ $editUrl }}">{{ $product->name }}</a></td>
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
                                        <a href="{{ $editUrl }}">Edit product</a>
                                        <form method="POST" action="{{ route('admin.products.incomplete.publish', ['product' => $product, 'return_to' => 'incomplete', 'return_category_id' => $categoryId, 'return_search' => $search, 'return_brand' => $brand, 'return_image_status' => $imageStatus]) }}" data-confirm="Publish {{ $product->name }} and exclude it from incomplete review, even if content is missing?">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" aria-label="Publish {{ $product->name }} and exclude from incomplete review">Publish &amp; remove</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.products.destroy', $product) }}" data-confirm="Delete {{ $product->name }}? You can restore it from the archive.">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="return_to" value="incomplete">
                                            <input type="hidden" name="search" value="{{ $search }}">
                                            <input type="hidden" name="brand" value="{{ $brand }}">
                                            <input type="hidden" name="image_status" value="{{ $imageStatus }}">
                                            @if ($categoryId !== null)<input type="hidden" name="category_id" value="{{ $categoryId }}">@endif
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
