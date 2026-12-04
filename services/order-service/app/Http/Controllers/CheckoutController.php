<?php

namespace App\Http\Controllers;

use App\Support\Checkout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CheckoutController extends Controller
{
    public function store(Request $request, Checkout $checkout): JsonResponse
    {
        $address = $request->validate([
            'shipping_address' => ['required', 'array'],
            'shipping_address.name' => ['required', 'string', 'max:120'],
            'shipping_address.line1' => ['required', 'string', 'max:200'],
            'shipping_address.line2' => ['nullable', 'string', 'max:200'],
            'shipping_address.city' => ['required', 'string', 'max:100'],
            'shipping_address.state' => ['nullable', 'string', 'max:100'],
            'shipping_address.postal_code' => ['nullable', 'string', 'max:20'],
            'shipping_address.country' => ['required', Rule::in(array_keys(config('checkout.country_currency')))],
            'shipping_address.phone' => ['required', 'string', 'regex:/^\+\d{10,15}$/'],
        ], [
            'shipping_address.country.in' => 'We do not ship to that country yet.',
            'shipping_address.phone.regex' => 'Use the international format, for example +2348012345678.',
        ])['shipping_address'];

        $result = $checkout->place($request->user(), $address);

        return response()->json(['message' => 'Order created. Complete payment to confirm it.', 'data' => $result], 201);
    }
}
