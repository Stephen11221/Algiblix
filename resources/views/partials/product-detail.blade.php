@php
    $images = array_values(array_unique(array_filter([$product['image'], ...$product['gallery']])));
@endphp

<section class="product-detail shell" aria-labelledby="product-title">
    <nav class="product-detail__breadcrumb" aria-label="Product breadcrumb">
        <a class="text-link" href="{{ route('catalog') }}"><span aria-hidden="true">←</span> All products</a>
        <span aria-hidden="true">/</span>
        <a class="text-link" href="{{ route('catalog', ['category' => $product['categorySlug']]) }}">{{ $product['category'] }}</a>
    </nav>

    <div class="product-detail__layout">
        <div class="product-detail__gallery" data-product-gallery>
            <div class="product-detail__image">
                @if ($images !== [])
                    <img src="{{ $images[0] }}" alt="{{ $product['name'] }}" data-product-main-image>
                @else
                    <span class="product-card__placeholder">No image available</span>
                @endif
            </div>

            @if (count($images) > 1)
                <div class="product-detail__thumbnails" aria-label="Product photos" role="group">
                    @foreach ($images as $image)
                        <a href="{{ $image }}" data-product-thumbnail aria-label="View photo {{ $loop->iteration }}" @if ($loop->first) aria-current="true" @endif>
                            <img src="{{ $image }}" alt="{{ $product['name'] }}, photo {{ $loop->iteration }}" loading="lazy">
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="product-detail__summary">
            @if ($product['label'])
                <span class="product-detail__badge">{{ $product['label'] }}</span>
            @endif
            <a class="button button--outline product-image-search" href="https://www.pinterest.com/search/pins/?q={{ rawurlencode($product['name']) }}" target="_blank" rel="noopener noreferrer" aria-label="Find images of {{ $product['name'] }} on Pinterest (opens in a new tab)">Find images on Pinterest ↗</a>
            <h1 id="product-title">{{ $product['name'] }}</h1>
            <div class="product-detail__purchase">
                @include('partials.product-purchase', ['product' => $product])
            </div>

            @if (filled($product['description']))
                <section class="product-detail__copy" aria-labelledby="description-title">
                    <h2 id="description-title">Description</h2>
                    <p>{{ $product['description'] }}</p>
                </section>
            @endif

            @if (filled($product['specifications']))
                <section class="product-detail__copy" aria-labelledby="specifications-title">
                    <h2 id="specifications-title">Specifications</h2>
                    <p>{{ $product['specifications'] }}</p>
                </section>
            @endif
        </div>
    </div>
</section>
