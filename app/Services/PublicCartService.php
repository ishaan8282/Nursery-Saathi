<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PublicCartService
{
    private const string SESSION_KEY = 'cart_session_token';

    public function currentSessionToken(Request $request): ?string
    {
        $token = $request->session()->get(self::SESSION_KEY);

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function resolvePublicNursery(string $slug): Nursery
    {
        return Nursery::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();
    }

    public function findCart(Request $request, Nursery $nursery): ?Cart
    {
        $user = $request->user();

        if ($user instanceof User && $user->isCustomer()) {
            $token = $this->currentSessionToken($request);

            if ($token !== null) {
                $this->mergeGuestCartsForUser($token, $user, $nursery->id);
            }

            return Cart::query()
                ->where('nursery_id', $nursery->id)
                ->where('user_id', $user->id)
                ->where(function ($query): void {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->first();
        }

        $token = $this->currentSessionToken($request);

        if ($token === null) {
            return null;
        }

        return Cart::query()
            ->where('nursery_id', $nursery->id)
            ->whereNull('user_id')
            ->where('session_token', $token)
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->first();
    }

    public function findOrCreateCart(Request $request, Nursery $nursery): Cart
    {
        $user = $request->user();

        if ($user instanceof User && $user->isCustomer()) {
            $token = $this->currentSessionToken($request);

            if ($token !== null) {
                $this->mergeGuestCartsForUser($token, $user, $nursery->id);
            }

            $cart = Cart::query()->firstOrCreate(
                ['nursery_id' => $nursery->id, 'user_id' => $user->id],
                ['expires_at' => now()->addDays(30)],
            );

            $cart->forceFill(['expires_at' => now()->addDays(30)])->save();

            return $cart;
        }

        $token = $this->currentSessionToken($request);

        if ($token === null || ! Str::isUuid($token)) {
            $token = (string) Str::uuid();
            $request->session()->put(self::SESSION_KEY, $token);
        }

        $cart = Cart::query()->firstOrCreate(
            ['nursery_id' => $nursery->id, 'session_token' => $token],
            ['user_id' => null, 'expires_at' => now()->addDays(14)],
        );

        $cart->forceFill(['expires_at' => now()->addDays(14)])->save();

        return $cart;
    }

    public function mergeGuestCartsForUser(?string $guestSessionToken, User $user, ?int $nurseryId = null): void
    {
        if ($guestSessionToken === null || $guestSessionToken === '' || ! $user->isCustomer()) {
            return;
        }

        $guestCarts = Cart::query()
            ->with('items')
            ->whereNull('user_id')
            ->where('session_token', $guestSessionToken)
            ->when($nurseryId !== null, fn ($query) => $query->where('nursery_id', $nurseryId))
            ->get();

        foreach ($guestCarts as $guestCart) {
            DB::transaction(function () use ($guestCart, $user): void {
                $userCart = Cart::query()->firstOrCreate(
                    ['nursery_id' => $guestCart->nursery_id, 'user_id' => $user->id],
                    ['expires_at' => now()->addDays(30)],
                );

                foreach ($guestCart->items as $guestItem) {
                    $nurseryItem = NurseryItem::publiclyAvailableForNursery($guestCart->nursery_id)
                        ->find($guestItem->nursery_item_id);

                    if (! $nurseryItem instanceof NurseryItem) {
                        continue;
                    }

                    $available = $nurseryItem->availableStock();
                    $existing = $userCart->items()->where('nursery_item_id', $nurseryItem->id)->first();
                    $mergedQuantity = min($available, ($existing?->quantity ?? 0) + $guestItem->quantity);

                    if ($mergedQuantity < 1) {
                        continue;
                    }

                    if ($existing !== null) {
                        $existing->update(['quantity' => $mergedQuantity]);
                    } else {
                        $userCart->items()->create([
                            'nursery_item_id' => $nurseryItem->id,
                            'quantity' => $mergedQuantity,
                        ]);
                    }
                }

                $guestCart->delete();
            });
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function serialize(?Cart $cart, Nursery $nursery): array
    {
        $itemsPayload = [];
        $subtotalCents = 0;
        $itemsCount = 0;
        $hasUnavailableItems = false;

        if ($cart !== null) {
            $cartItems = $cart->items()
                ->with(['item' => function ($query): void {
                    $query->withoutGlobalScope(NurseryScope::class)
                        ->with(['variety' => function ($varieties): void {
                            $varieties->with(['nurserySettings' => fn ($settings) => $settings->withoutGlobalScope(NurseryScope::class)]);
                        }]);
                }])
                ->orderBy('id')
                ->get();

            foreach ($cartItems as $cartItem) {
                $nurseryItem = $cartItem->item;

                if (! $nurseryItem instanceof NurseryItem || $nurseryItem->nursery_id !== $nursery->id) {
                    continue;
                }

                $variety = $nurseryItem->variety;
                $nurserySetting = $variety?->nurserySettings
                    ->firstWhere('nursery_id', $nursery->id);

                $isEnabled = $nurseryItem->is_active
                    && $variety !== null
                    && $variety->is_active
                    && ($nurserySetting?->is_active ?? false);

                $availableStock = $isEnabled ? $nurseryItem->availableStock() : 0;
                $isAvailable = $isEnabled && $availableStock >= $cartItem->quantity;

                if (! $isAvailable) {
                    $hasUnavailableItems = true;
                }

                $unitPriceCents = (int) round((float) $nurseryItem->price * 100);
                $lineTotalCents = $unitPriceCents * $cartItem->quantity;
                $subtotalCents += $lineTotalCents;
                $itemsCount += $cartItem->quantity;

                $itemsPayload[] = [
                    'id' => $cartItem->id,
                    'nursery_item_id' => $nurseryItem->id,
                    'quantity' => $cartItem->quantity,
                    'available_stock' => $availableStock,
                    'is_available' => $isAvailable,
                    'unit_price' => $nurseryItem->price,
                    'line_total' => number_format($lineTotalCents / 100, 2, '.', ''),
                    'variety_name' => $variety?->name ?? 'Item',
                    'fruit_type' => $variety?->fruit_type ?? '',
                    'type' => $nurseryItem->type,
                    'age_label' => $nurseryItem->type === 'plant'
                        ? ($nurseryItem->age_from === $nurseryItem->age_to ? "{$nurseryItem->age_from} year" : "{$nurseryItem->age_from}-{$nurseryItem->age_to} years")
                        : null,
                    'unit' => $nurseryItem->type === 'plant' ? 'plant' : 'stick',
                    'image_url' => $nurseryItem->image_url ?? ($nurseryItem->image_path === null ? null : Storage::disk('public')->url($nurseryItem->image_path)),
                ];
            }
        }

        return [
            'items' => $itemsPayload,
            'items_count' => $itemsCount,
            'subtotal' => number_format($subtotalCents / 100, 2, '.', ''),
            'delivery_fee' => number_format((float) $nursery->delivery_fee, 2, '.', ''),
            'has_unavailable_items' => $hasUnavailableItems,
            'store' => [
                'online_orders_enabled' => $nursery->online_orders_enabled,
                'cod_enabled' => $nursery->cod_enabled,
                'pickup_enabled' => $nursery->pickup_enabled,
                'delivery_enabled' => $nursery->delivery_enabled,
                'delivery_fee' => number_format((float) $nursery->delivery_fee, 2, '.', ''),
                'razorpay_enabled' => $nursery->razorpay_enabled && $nursery->razorpay_key_id !== null && $nursery->razorpay_key_secret !== null,
                'offers' => app(CheckoutDiscountService::class)->publicNurseryOffers($nursery),
            ],
        ];
    }
}
