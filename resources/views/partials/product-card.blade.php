<article class="product-card">
    <div class="product-card__media">
        @if ($product['image'])
            <img src="{{ $product['image'] }}" alt="" loading="lazy">
        @endif
        @if ($product['label'])
            <span class="product-card__badge">{{ $product['label'] }}</span>
        @endif
    </div>
    <div class="product-card__info">
        <span class="product-card__category">{{ $product['category'] }}</span>
        <h3>{{ $product['name'] }}</h3>
        @if ($product['description'] !== '')
            <p>{{ $product['description'] }}</p>
        @endif
        <div class="product-card__price">
            <strong>KSh {{ number_format($product['price']) }}</strong>
            @if ($product['oldPrice'] > $product['price'])
                <del>KSh {{ number_format($product['oldPrice']) }}</del>
            @endif
        </div>
        <a class="product-card__quote" href="#quote" data-quote-product="{{ $product['name'] }}" data-quote-category="{{ $product['category'] }}" aria-label="Request a quote for {{ $product['name'] }}">
            Request a quote <span aria-hidden="true">↗</span>
        </a>
    </div>
</article>
