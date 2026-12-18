<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\AddToCartRequest;
use App\Http\Requests\Public\UpdateCartItemRequest;
use App\Models\CartItem;
use App\Models\NurseryItem;
use App\Services\PublicCartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PublicCartController extends Controller
{
    public function __construct(public PublicCartService $cartService) {}

    public function show(Request $request, string $slug): JsonResponse
    {
        $nursery = $this->cartService->resolvePublicNursery($slug);
        $cart = $this->cartService->findCart($request, $nursery);

        return response()->json([
            'data' => $this->cartService->serialize($cart, $nursery),
        ]);
    }

    public function addItem(AddToCartRequest $request, string $slug): JsonResponse
    {
        $nursery = $this->cartService->resolvePublicNursery($slug);

        if (! $nursery->online_orders_enabled) {
            throw ValidationException::withMessages([
                'cart' => 'Online ordering is currently disabled for this nursery.',
            ]);
        }

        $data = $request->validated();
        $item = NurseryItem::publiclyAvailableForNursery($nursery->id)
            ->with('variety:id,fruit_type,name')
            ->find($data['nursery_item_id']);

        if (! $item instanceof NurseryItem) {
            throw ValidationException::withMessages([
                'nursery_item_id' => 'This item is currently unavailable.',
            ]);
        }

        $cart = $this->cartService->findOrCreateCart($request, $nursery);

        /** @var CartItem|null $existing */
        $existing = $cart->items()->where('nursery_item_id', $item->id)->first();
        $newQuantity = ($existing?->quantity ?? 0) + (int) $data['quantity'];
        $available = $item->availableStock();

        if ($newQuantity > $available) {
            throw ValidationException::withMessages([
                'quantity' => "{$item->describe()}: only {$available} available.",
            ]);
        }

        if ($existing !== null) {
            $existing->update(['quantity' => $newQuantity]);
        } else {
            $cart->items()->create([
                'nursery_item_id' => $item->id,
                'quantity' => $newQuantity,
            ]);
        }

        return response()->json([
            'data' => $this->cartService->serialize($cart, $nursery),
        ], 201);
    }

    public function updateItem(UpdateCartItemRequest $request, string $slug, int $cartItemId): JsonResponse
    {
        $nursery = $this->cartService->resolvePublicNursery($slug);
        $cart = $this->cartService->findCart($request, $nursery);
        abort_if($cart === null, 404);

        /** @var CartItem $cartItem */
        $cartItem = $cart->items()->findOrFail($cartItemId);
        $quantity = (int) $request->validated('quantity');

        if ($quantity === 0) {
            $cartItem->delete();

            return response()->json([
                'data' => $this->cartService->serialize($cart, $nursery),
            ]);
        }

        $item = NurseryItem::publiclyAvailableForNursery($nursery->id)
            ->with('variety:id,fruit_type,name')
            ->find($cartItem->nursery_item_id);

        if (! $item instanceof NurseryItem) {
            throw ValidationException::withMessages([
                'quantity' => 'This item is no longer available. Please remove it from your cart.',
            ]);
        }

        $available = $item->availableStock();

        if ($quantity > $available) {
            throw ValidationException::withMessages([
                'quantity' => "{$item->describe()}: only {$available} available.",
            ]);
        }

        $cartItem->update(['quantity' => $quantity]);

        return response()->json([
            'data' => $this->cartService->serialize($cart, $nursery),
        ]);
    }

    public function removeItem(Request $request, string $slug, int $cartItemId): JsonResponse
    {
        $nursery = $this->cartService->resolvePublicNursery($slug);
        $cart = $this->cartService->findCart($request, $nursery);
        abort_if($cart === null, 404);

        $cartItem = $cart->items()->findOrFail($cartItemId);
        $cartItem->delete();

        return response()->json([
            'data' => $this->cartService->serialize($cart, $nursery),
        ]);
    }

    public function clear(Request $request, string $slug): JsonResponse
    {
        $nursery = $this->cartService->resolvePublicNursery($slug);
        $cart = $this->cartService->findCart($request, $nursery);

        if ($cart !== null) {
            $cart->items()->delete();
        }

        return response()->json([
            'data' => $this->cartService->serialize($cart, $nursery),
        ]);
    }
}
