<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\CheckoutRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\BookingLine;
use App\Models\Customer;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use App\Services\PublicCartService;
use App\Services\RazorpayGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublicCheckoutController extends Controller
{
    public function __construct(
        public PublicCartService $cartService,
        public RazorpayGatewayService $razorpayGateway,
    ) {}

    public function store(CheckoutRequest $request, string $slug): JsonResponse
    {
        $nursery = $this->cartService->resolvePublicNursery($slug);

        if (! $nursery->online_orders_enabled) {
            throw ValidationException::withMessages([
                'checkout' => 'Is nursery par online checkout abhi band hai.',
            ]);
        }

        $data = $request->validated();

        if ($data['fulfillment_type'] === 'pickup' && ! $nursery->pickup_enabled) {
            throw ValidationException::withMessages([
                'fulfillment_type' => 'Is nursery par self-pickup available nahi hai.',
            ]);
        }

        if ($data['fulfillment_type'] === 'delivery' && ! $nursery->delivery_enabled) {
            throw ValidationException::withMessages([
                'fulfillment_type' => 'Is nursery par home delivery available nahi hai.',
            ]);
        }

        if ($data['payment_method'] === 'cod' && ! $nursery->cod_enabled) {
            throw ValidationException::withMessages([
                'payment_method' => 'Is nursery par Cash on Delivery / Pay at Nursery available nahi hai.',
            ]);
        }

        if ($data['payment_method'] === 'razorpay' && (! $nursery->razorpay_enabled || ! $nursery->razorpay_key_id || ! $nursery->razorpay_key_secret)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Is nursery par online Razorpay payment abhi available nahi hai.',
            ]);
        }

        $cart = $this->cartService->findCart($request, $nursery);

        if ($cart === null) {
            throw ValidationException::withMessages([
                'cart' => 'Aapka cart khali hai.',
            ]);
        }

        /** @var User $user */
        $user = $request->user();
        $isRazorpay = $data['payment_method'] === 'razorpay';

        [$booking, $customer] = DB::transaction(function () use ($cart, $nursery, $data, $user, $isRazorpay): array {
            $cartItems = $cart->items()->orderBy('nursery_item_id')->get();

            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => 'Aapka cart khali hai.',
                ]);
            }

            $itemIds = $cartItems->pluck('nursery_item_id')->values();
            $lockedItems = NurseryItem::withoutGlobalScope(NurseryScope::class)
                ->with(['variety' => function ($varieties): void {
                    $varieties->with(['nurserySettings' => fn ($settings) => $settings->withoutGlobalScope(NurseryScope::class)]);
                }])
                ->where('nursery_id', $nursery->id)
                ->whereKey($itemIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $subtotalCents = 0;

            foreach ($cartItems as $cartItem) {
                $item = $lockedItems->get($cartItem->nursery_item_id);

                if (! $item instanceof NurseryItem) {
                    throw ValidationException::withMessages([
                        'cart' => 'Cart mein kuch items ab available nahi hain.',
                    ]);
                }

                $variety = $item->variety;
                $nurserySetting = $variety?->nurserySettings->firstWhere('nursery_id', $nursery->id);

                if (! $item->is_active || $variety === null || ! $variety->is_active || ! ($nurserySetting?->is_active ?? false)) {
                    throw ValidationException::withMessages([
                        'cart' => "{$item->describe()} abhi inactive hai. Isse cart se hata dein.",
                    ]);
                }

                $available = $item->availableStock();

                if ($cartItem->quantity > $available) {
                    throw ValidationException::withMessages([
                        'cart' => "{$item->describe()}: sirf {$available} available hain, aapke cart mein {$cartItem->quantity} hain.",
                    ]);
                }

                $rateCents = (int) round((float) $item->price * 100);
                $subtotalCents += $rateCents * $cartItem->quantity;
            }

            $deliveryFeeCents = $data['fulfillment_type'] === 'delivery'
                ? (int) round((float) $nursery->delivery_fee * 100)
                : 0;
            $totalCents = $subtotalCents + $deliveryFeeCents;

            if ($totalCents > 999_999_999_999) {
                throw ValidationException::withMessages([
                    'cart' => 'Order total limit se zyada hai.',
                ]);
            }

            $shippingAddress = $data['fulfillment_type'] === 'delivery'
                ? trim((string) $data['shipping_address'])
                : null;

            if ($shippingAddress !== null && ($user->default_address === null || trim($user->default_address) === '')) {
                $user->update(['default_address' => $shippingAddress]);
            }

            $customer = Customer::withoutGlobalScope(NurseryScope::class)
                ->where('nursery_id', $nursery->id)
                ->where('user_id', $user->id)
                ->first();

            if ($customer === null) {
                $phoneCustomer = Customer::withoutGlobalScope(NurseryScope::class)
                    ->where('nursery_id', $nursery->id)
                    ->where('phone', $data['customer_phone'])
                    ->first();

                if ($phoneCustomer !== null && $phoneCustomer->user_id !== null && $phoneCustomer->user_id !== $user->id) {
                    throw ValidationException::withMessages([
                        'customer_phone' => 'Yeh phone number is nursery mein kisi aur account se linked hai.',
                    ]);
                }

                if ($phoneCustomer !== null) {
                    $phoneCustomer->update([
                        'user_id' => $user->id,
                        'name' => trim($data['customer_name']),
                        'address' => $shippingAddress ?? $phoneCustomer->address,
                    ]);
                    $customer = $phoneCustomer;
                } else {
                    $customer = Customer::withoutGlobalScope(NurseryScope::class)->create([
                        'nursery_id' => $nursery->id,
                        'user_id' => $user->id,
                        'name' => trim($data['customer_name']),
                        'phone' => $data['customer_phone'],
                        'address' => $shippingAddress,
                    ]);
                }
            } elseif ($shippingAddress !== null && ($customer->address === null || trim($customer->address) === '')) {
                $customer->update(['address' => $shippingAddress]);
            }

            $booking = Booking::withoutGlobalScope(NurseryScope::class)->create([
                'order_number' => Booking::generateOrderNumber(),
                'nursery_id' => $nursery->id,
                'customer_id' => $customer->id,
                'created_by_user_id' => null,
                'booking_date' => now()->toDateString(),
                'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
                'requirement_notes' => $data['requirement_notes'] ?? null,
                'status' => $isRazorpay ? 'pending_payment' : 'confirmed',
                'source' => 'online',
                'fulfillment_type' => $data['fulfillment_type'],
                'delivery_fee' => number_format($deliveryFeeCents / 100, 2, '.', ''),
                'shipping_address' => $shippingAddress,
                'payment_method' => $data['payment_method'],
                'payment_status' => $isRazorpay ? 'pending' : 'unpaid',
                'expires_at' => $isRazorpay ? now()->addMinutes(15) : null,
                'total' => number_format($totalCents / 100, 2, '.', ''),
            ]);

            foreach ($cartItems as $cartItem) {
                /** @var NurseryItem $item */
                $item = $lockedItems->get($cartItem->nursery_item_id);
                $rateCents = (int) round((float) $item->price * 100);
                $lineTotalCents = $rateCents * $cartItem->quantity;

                BookingLine::withoutGlobalScope(NurseryScope::class)->create([
                    'nursery_id' => $nursery->id,
                    'booking_id' => $booking->id,
                    'nursery_item_id' => $item->id,
                    'item_description' => $item->describe(),
                    'quantity' => $cartItem->quantity,
                    'rate' => $item->price,
                    'line_total' => number_format($lineTotalCents / 100, 2, '.', ''),
                ]);

                $item->reserved_stock += $cartItem->quantity;
                $item->save();
            }

            if ($isRazorpay) {
                $razorpayOrder = $this->razorpayGateway->createOrder($nursery, $booking);
                $booking->update(['gateway_order_id' => $razorpayOrder['id']]);
            }

            $cart->items()->delete();

            return [$booking, $customer];
        });

        $booking->load([
            'customer' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
            'lines' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
        ])->loadSum([
            'payments' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
        ], 'amount');

        $additional = [
            'nursery' => [
                'name' => $nursery->name,
                'slug' => $nursery->slug,
                'phone' => $nursery->phone,
                'address' => $nursery->address,
            ],
        ];

        if ($isRazorpay) {
            $additional['razorpay'] = $this->razorpayGateway->checkoutPayload($nursery, $booking, $customer);
        }

        return (new BookingResource($booking))
            ->additional($additional)
            ->response()
            ->setStatusCode(201);
    }
}
