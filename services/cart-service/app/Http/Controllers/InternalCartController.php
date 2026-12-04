<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Support\CartView;
use Illuminate\Http\JsonResponse;

class InternalCartController extends Controller
{
    /** The buyer's cart for checkout. */
    public function show(int $userId, CartView $view): JsonResponse
    {
        return response()->json(['data' => $view->build(Cart::forUser($userId))]);
    }
}
