@extends('admin.layout')

@section('title', 'Archived products')
@section('breadcrumb', 'Archive')

@section('content')
    <div class="admin-page-heading">
        <div><span class="admin-eyebrow">DELETED PRODUCTS</span><h1>Archive<span>.</span></h1><p>Archived products are hidden from your store until you restore them.</p></div>
    </div>
    <section class="admin-panel">
        <div class="admin-toolbar admin-toolbar--catalog-actions">
            <a class="admin-link" href="{{ route('admin.products.index') }}">← Back to products</a>
            @if ($products->total() > 0)
                <form method="POST" action="{{ route('admin.products.archive.restore-all') }}" data-confirm="Restore every archived product, including products outside the current search?">
                    @csrf
                    <button class="admin-button admin-button--light" type="submit">Restore all</button>
                </form>
            @endif
        </div>
        <form class="admin-toolbar" method="GET" action="{{ route('admin.products.archive') }}">
            <label class="admin-search"><span aria-hidden="true">⌕</span><input name="search" value="{{ $search }}" placeholder="Find an archived product..." aria-label="Search archived products"></label>
            <span class="admin-result-count">{{ $products->total() }} {{ Str::plural('product', $products->total()) }}</span>
            @if ($search !== '')<a class="admin-link" href="{{ route('admin.products.archive') }}">Clear</a>@endif
        </form>
        @if ($products->isEmpty())
            <div class="admin-empty"><strong>{{ $search !== '' ? 'No products found.' : 'The archive is empty.' }}</strong><p>{{ $search !== '' ? 'Try another search.' : 'Deleted products will appear here.' }}</p></div>
        @else
            <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>PRODUCT</th><th>CATEGORY</th><th>PRICE</th><th>ARCHIVED</th><th></th></tr></thead><tbody>
                @foreach ($products as $product)
                    <tr>
                        <td><div class="admin-product-cell">@if ($product->image)<img src="{{ $product->image }}" alt="" loading="lazy">@else<div class="admin-product-placeholder">✳</div>@endif<span class="admin-product-name">{{ $product->name }}</span></div></td>
                        <td>{{ $product->category->name }}</td><td>KSh {{ number_format($product->price) }}</td><td>{{ $product->deleted_at->format('j M Y') }}</td>
                        <td><div class="admin-row-actions"><form method="POST" action="{{ route('admin.products.archive.restore', $product) }}">@csrf<button type="submit" aria-label="Restore {{ $product->name }}">Restore</button></form></div></td>
                    </tr>
                @endforeach
            </tbody></table></div>
            <div class="admin-pagination">{{ $products->links() }}</div>
        @endif
    </section>
@endsection
