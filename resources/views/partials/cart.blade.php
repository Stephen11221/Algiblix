<dialog class="cart-drawer" id="cart" aria-labelledby="cart-title" data-cart-drawer>
    <div class="cart-drawer__header">
        <h2 id="cart-title">Your cart</h2>
        <button class="button button--outline cart-drawer__close" type="button" data-cart-close aria-label="Close cart"><span aria-hidden="true">×</span></button>
    </div>

    <div class="cart-drawer__content">
        @if ($status = session('cartStatus'))
            <p class="cart__notice" role="status">{{ $status }}</p>
        @endif
        @error('quantity', 'cart')
            <p class="cart__notice" role="alert">{{ $message }}</p>
        @enderror

        @if ($cartItems->isEmpty())
            <p class="cart__empty">Your cart is empty.</p>
        @else
            <ul class="cart__items">
                @foreach ($cartItems as $item)
                    <li class="cart__item">
                        <div class="cart__product">
                            <h3>{{ $item['name'] }}</h3>
                            <p>KSh {{ number_format($item['subtotal']) }}</p>
                        </div>
                        <div class="cart__controls">
                            <form method="POST" action="{{ route('cart.update', $item['id']) }}">
                                @csrf
                                @method('PATCH')
                                <label class="sr-only" for="quantity-{{ $item['id'] }}">Quantity for {{ $item['name'] }}</label>
                                <input id="quantity-{{ $item['id'] }}" name="quantity" type="number" min="1" max="{{ $maxQuantity }}" value="{{ $item['quantity'] }}" required>
                                <button class="button button--outline" type="submit">Update</button>
                            </form>
                            <form method="POST" action="{{ route('cart.destroy', $item['id']) }}">
                                @csrf
                                @method('DELETE')
                                <button class="button button--outline" type="submit" aria-label="Remove {{ $item['name'] }} from cart">Remove</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="cart__summary">
                <strong>Subtotal KSh {{ number_format($cartItems->sum('subtotal')) }}</strong>
                <a class="button button--amber" href="#quote" data-quote-cart="{{ $cartItems->map(fn ($item) => $item['quantity'].' × '.$item['name'])->implode("\n") }}">Request a quote for cart</a>
            </div>
        @endif

        <a class="text-link cart-drawer__continue" href="{{ route('catalog') }}">Continue shopping <span aria-hidden="true">→</span></a>
    </div>
</dialog>
