<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CartController extends Controller
{
    public const MAX_QUANTITY = 9999;

    public function store(Request $request, string $product): RedirectResponse
    {
        $item = Product::query()->visibleOnStorefront()->findOrFail($product);
        $itemKey = 'cart.'.$item->id;
        $quantity = $request->session()->get($itemKey, 0);

        if ($quantity >= self::MAX_QUANTITY) {
            return back()->withFragment('cart')->withErrors(['quantity' => 'This product has reached the maximum cart quantity.'], 'cart');
        }

        $request->session()->put($itemKey, $quantity + 1);

        return back()->withFragment('cart')->with('cartStatus', $item->name.' added to your cart.');
    }

    public function update(Request $request, string $product): RedirectResponse
    {
        $itemKey = 'cart.'.$product;
        abort_unless($request->session()->has($itemKey) && Product::query()->visibleOnStorefront()->whereKey($product)->exists(), 404);

        $validator = Validator::make($request->only('quantity'), [
            'quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY],
        ]);

        if ($validator->fails()) {
            return back()->withFragment('cart')->withErrors($validator, 'cart');
        }

        $request->session()->put($itemKey, (int) $validator->validated()['quantity']);

        return back()->withFragment('cart')->with('cartStatus', 'Cart quantity updated.');
    }

    public function destroy(Request $request, string $product): RedirectResponse
    {
        $request->session()->forget('cart.'.$product);

        return back()->withFragment('cart')->with('cartStatus', 'Item removed from your cart.');
    }
}
