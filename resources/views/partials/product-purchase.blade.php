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
