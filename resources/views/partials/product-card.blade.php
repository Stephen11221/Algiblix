@php
    $description = trim($product['description']);
    $details = $description !== '' ? $description : trim($product['specifications']);
    $preview = \Illuminate\Support\Str::limit($details, 100, '…', preserveWords: true);
    $productUrl = route('products.show', $product['id']);
@endphp
<article class="product-card">
    <a class="product-card__media" href="{{ $productUrl }}" aria-label="View {{ $product['name'] }}">
        @if ($product['image'])
            <img src="{{ $product['image'] }}" alt="" loading="lazy">
        @else
            <span class="product-card__placeholder">No image available</span>
        @endif
        @if ($product['label'])
            <span class="product-card__badge">{{ $product['label'] }}</span>
        @endif
    </a>
    <div class="product-card__info">
        <span class="product-card__category">{{ $product['category'] }}</span>
        <a class="button button--outline product-image-search" href="https://www.pinterest.com/search/pins/?q={{ rawurlencode($product['name']) }}" target="_blank" rel="noopener noreferrer" aria-label="Find images of {{ $product['name'] }} on Pinterest (opens in a new tab)">Find images on Pinterest ↗</a>
        <h3><a href="{{ $productUrl }}">{{ $product['name'] }}</a></h3>
        @if ($preview !== $details)
            <details class="product-card__description">
                <summary>
                    <span class="product-card__preview">{{ $preview }}</span>
                    <span class="product-card__expand">{{ $description !== '' ? 'Read full description' : 'Read specifications' }}</span>
                    <span class="product-card__collapse">{{ $description !== '' ? 'Hide description' : 'Hide specifications' }}</span>
                </summary>
                <p>{{ $details }}</p>
            </details>
        @elseif ($details !== '')
            <p>{{ $details }}</p>
        @endif
        @include('partials.product-purchase', ['product' => $product])
    </div>
</article>
