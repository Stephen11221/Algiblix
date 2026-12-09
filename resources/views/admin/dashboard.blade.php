@extends('admin.layout')

@section('title', 'Overview')
@section('breadcrumb', 'Overview')

@section('content')
    <div class="admin-page-heading">
        <div><span class="admin-eyebrow">HERE’S THE BIG PICTURE</span><h1>Good morning, {{ auth()->user()->name }}<span>.</span></h1><p>A quick look at how your store is doing.</p></div>
        <a class="admin-button admin-button--dark" href="{{ route('admin.products.create') }}">Add a product <span>+</span></a>
    </div>

    <div class="admin-stat-grid">
        <article class="admin-stat-card"><span class="admin-stat-card__label">ALL PRODUCTS <span>↗</span></span><strong>{{ number_format($productCount) }}</strong><small>{{ number_format($activeProductCount) }} live on the storefront</small></article>
        <article class="admin-stat-card"><span class="admin-stat-card__label">CATEGORIES <span>▤</span></span><strong>{{ number_format($categoryCount) }}</strong><small>Organise your good finds</small></article>
        <article class="admin-stat-card admin-stat-card--warm"><span class="admin-stat-card__label">LOW STOCK <span>!</span></span><strong>{{ number_format($lowStockCount) }}</strong><small>Products with 3 or fewer in stock</small></article>
    </div>

    <div class="admin-dashboard-grid">
        <section class="admin-panel">
            <div class="admin-panel__heading"><div><span class="admin-eyebrow">THE LATEST</span><h2>Recently added</h2></div><a class="admin-link" href="{{ route('admin.products.index') }}">All products →</a></div>
            @if ($recentProducts->isEmpty())
                <div class="admin-empty"><strong>No products yet.</strong><p>Add a product to get your storefront started.</p><a class="admin-link" href="{{ route('admin.products.create') }}">Add your first product →</a></div>
            @else
                <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>PRODUCT</th><th>CATEGORY</th><th>PRICE</th><th>STATUS</th></tr></thead><tbody>
                    @foreach ($recentProducts as $product)
                        <tr><td><a class="admin-product-name" href="{{ route('admin.products.edit', $product) }}">{{ $product->name }}</a></td><td>{{ $product->category->name }}</td><td>KSh {{ number_format($product->price) }}</td><td><span @class(['admin-status', 'admin-status--active' => $product->is_active, 'admin-status--inactive' => ! $product->is_active])>{{ $product->is_active ? 'Live' : 'Hidden' }}</span></td></tr>
                    @endforeach
                </tbody></table></div>
            @endif
        </section>

        <aside class="admin-quick-panel">
            <span class="admin-eyebrow">MAKE IT HAPPEN</span><h2>Quick actions<span>.</span></h2>
            <a href="{{ route('admin.products.create') }}"><span class="admin-quick-icon">＋</span><span><strong>Add a product</strong><small>Put something new on the shelf</small></span><span class="admin-quick-arrow">→</span></a>
            <a href="{{ route('admin.categories.create') }}"><span class="admin-quick-icon">▤</span><span><strong>Create a category</strong><small>Give your products a home</small></span><span class="admin-quick-arrow">→</span></a>
            <a href="{{ route('home') }}" target="_blank" rel="noopener"><span class="admin-quick-icon">↗</span><span><strong>See your storefront</strong><small>Check how it looks to customers</small></span><span class="admin-quick-arrow">→</span></a>
        </aside>
    </div>
@endsection
