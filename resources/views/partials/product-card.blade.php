@php
    $description = trim($product['description']);
    $details = $description !== '' ? $description : trim($product['specifications']);
    $preview = \Illuminate\Support\Str::limit($details, 100, '…', preserveWords: true);
@endphp
<article class="product-card">
    <div class="product-card__media">
        @if ($product['image'])
            <img src="{{ $product['image'] }}" alt="" loading="lazy">
        @else
            <span class="product-card__placeholder">No image available</span>
        @endif
        @if ($product['label'])
            <span class="product-card__badge">{{ $product['label'] }}</span>
        @endif
    </div>
    <div class="product-card__info">
        <span class="product-card__category">{{ $product['category'] }}</span>
        <h3>{{ $product['name'] }}</h3>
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
        <div class="product-card__price">
            <strong>KSh {{ number_format($product['price']) }}</strong>
            @if ($product['oldPrice'] > $product['price'])
                <del>KSh {{ number_format($product['oldPrice']) }}</del>
            @endif
        </div>
        <form method="POST" action="{{ route('cart.store', $product['id']) }}">
            @csrf
            <button class="button button--amber product-card__add" type="submit" aria-label="Add to cart, {{ $product['name'] }}">Add to cart</button>
        </form>
        <a class="product-card__quote" href="#quote" data-quote-product="{{ $product['name'] }}" data-quote-category="{{ $product['category'] }}" aria-label="Request a quote for {{ $product['name'] }}">
            Request a quote <span aria-hidden="true">↗</span>
        </a>
    </div>
</article>
