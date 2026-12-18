<?php

namespace App\Http\Controllers\Api;

use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Public\CheckoutRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\UserResource;
use App\Models\Booking;
use App\Models\BookingLine;
use App\Models\Customer;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use App\Services\CheckoutDiscountService;
use App\Services\PublicCartService;
use App\Services\RazorpayGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublicCheckoutController extends Controller
{
    public function __construct(
        public PublicCartService $cartService,
        public RazorpayGatewayService $razorpayGateway,
        public CheckoutDiscountService $discountService,
    ) {}

    public function preview(Request $request, string $slug): JsonResponse
    {
        $nursery = $this->cartService->resolvePublicNursery($slug);
        $data = $request->validate([
            'fulfillment_type' => ['required', 'in:pickup,delivery'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'create_account' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();

        if ($user instanceof User && ! $user->isCustomer()) {
            abort(403, 'Please use a customer account or guest checkout.');
        }

        $cart = $this->cartService->findCart($request, $nursery);
        $serializedCart = $this->cartService->serialize($cart, $nursery);
        $subtotalCents = (int) round((float) $serializedCart['subtotal'] * 100);
        $deliveryFeeCents = $data['fulfillment_type'] === 'delivery'
            ? (int) round((float) $nursery->delivery_fee * 100)
            : 0;

        $assumeNewAccount = ! $user instanceof User && (bool) ($data['create_account'] ?? false);

        $discount = $this->discountService->resolveDiscount(
            $nursery,
            $subtotalCents,
            $user instanceof User ? $user : null,
            $data['coupon_code'] ?? null,
            $assumeNewAccount,
            false,
        );

        $totalCents = max(0, $subtotalCents - $discount['discount_cents'] + $deliveryFeeCents);

        return response()->json([
            'data' => [
                'subtotal' => number_format($subtotalCents / 100, 2, '.', ''),
                'delivery_fee' => number_format($deliveryFeeCents / 100, 2, '.', ''),
                'discount_amount' => number_format($discount['discount_cents'] / 100, 2, '.', ''),
                'discount_type' => $discount['discount_type'],
                'discount_label' => $discount['discount_label'],
                'coupon_code' => $discount['coupon']?->code,
                'coupon_error' => $discount['coupon_error'],
                'welcome_eligible' => $discount['welcome_eligible'],
                'welcome_discount_amount' => number_format($discount['welcome_discount_cents'] / 100, 2, '.', ''),
                'total' => number_format($totalCents / 100, 2, '.', ''),
                'offers' => $this->discountService->publicNurseryOffers($nursery),
            ],
        ]);
    }

    public function store(CheckoutRequest $request, string $slug): JsonResponse
    {
        $nursery = $this->cartService->resolvePublicNursery($slug);

        if (! $nursery->online_orders_enabled) {
            throw ValidationException::withMessages([
                'checkout' => 'Online checkout is currently disabled for this nursery.',
            ]);
        }

        $user = $request->user();

        if ($user instanceof User && ! $user->isCustomer()) {
            abort(403, 'Please use a customer account or guest checkout.');
        }

        $data = $request->validated();

        if ($data['fulfillment_type'] === 'pickup' && ! $nursery->pickup_enabled) {
            throw ValidationException::withMessages([
                'fulfillment_type' => 'Self-pickup is not available for this nursery.',
            ]);
        }

        if ($data['fulfillment_type'] === 'delivery' && ! $nursery->delivery_enabled) {
            throw ValidationException::withMessages([
                'fulfillment_type' => 'Home delivery is not available for this nursery.',
            ]);
        }

        if ($data['payment_method'] === 'cod' && ! $nursery->cod_enabled) {
            throw ValidationException::withMessages([
                'payment_method' => 'Cash on Delivery / Pay at Nursery is not available for this nursery.',
            ]);
        }

        if ($data['payment_method'] === 'razorpay' && (! $nursery->razorpay_enabled || ! $nursery->razorpay_key_id || ! $nursery->razorpay_key_secret)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Online Razorpay payment is currently unavailable for this nursery.',
            ]);
        }

        $cart = $this->cartService->findCart($request, $nursery);

        if ($cart === null) {
            throw ValidationException::withMessages([
                'cart' => 'Your cart is empty.',
            ]);
        }

        $guestSessionToken = $this->cartService->currentSessionToken($request);
        $isRazorpay = $data['payment_method'] === 'razorpay';
        $creatingAccount = ! $user instanceof User && $request->boolean('create_account');

        [$booking, $customer, $createdUser] = DB::transaction(function () use ($cart, $nursery, $data, $user, $isRazorpay, $creatingAccount): array {
            $cartItems = $cart->items()->orderBy('nursery_item_id')->get();

            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => 'Your cart is empty.',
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
                        'cart' => 'Some items in your cart are no longer available.',
                    ]);
                }

                $variety = $item->variety;
                $nurserySetting = $variety?->nurserySettings->firstWhere('nursery_id', $nursery->id);

                if (! $item->is_active || $variety === null || ! $variety->is_active || ! ($nurserySetting?->is_active ?? false)) {
                    throw ValidationException::withMessages([
                        'cart' => "{$item->describe()} is currently inactive. Please remove it from your cart.",
                    ]);
                }

                $available = $item->availableStock();

                if ($cartItem->quantity > $available) {
                    throw ValidationException::withMessages([
                        'cart' => "{$item->describe()}: only {$available} available, but your cart has {$cartItem->quantity}.",
                    ]);
                }

                $rateCents = (int) round((float) $item->price * 100);
                $subtotalCents += $rateCents * $cartItem->quantity;
            }

            $shippingAddress = $data['fulfillment_type'] === 'delivery'
                ? trim((string) $data['shipping_address'])
                : null;

            $createdUser = null;
            $activeUser = $user instanceof User ? $user : null;

            if ($creatingAccount) {
                $createdUser = User::query()->create([
                    'nursery_id' => null,
                    'name' => trim($data['customer_name']),
                    'phone' => $data['customer_phone'],
                    'email' => $data['customer_email'] ?? null,
                    'default_address' => $shippingAddress,
                    'password' => $data['password'],
                    'role' => AccountRole::Customer,
                    'is_active' => true,
                ]);

                Customer::withoutGlobalScope(NurseryScope::class)
                    ->whereNull('user_id')
                    ->where('phone', $createdUser->phone)
                    ->update(['user_id' => $createdUser->id]);

                $activeUser = $createdUser;
            }

            $discount = $this->discountService->resolveDiscount(
                $nursery,
                $subtotalCents,
                $activeUser,
                $data['coupon_code'] ?? null,
                false,
                true,
            );

            if (! empty($data['coupon_code']) && $discount['coupon_error'] !== null) {
                throw ValidationException::withMessages([
                    'coupon_code' => $discount['coupon_error'],
                ]);
            }

            $deliveryFeeCents = $data['fulfillment_type'] === 'delivery'
                ? (int) round((float) $nursery->delivery_fee * 100)
                : 0;
            $totalCents = max(0, $subtotalCents - $discount['discount_cents'] + $deliveryFeeCents);

            if ($totalCents > 999_999_999_999) {
                throw ValidationException::withMessages([
                    'cart' => 'Order total exceeds the maximum allowed limit.',
                ]);
            }

            if ($activeUser instanceof User) {
                if ($shippingAddress !== null && ($activeUser->default_address === null || trim($activeUser->default_address) === '')) {
                    $activeUser->update(['default_address' => $shippingAddress]);
                }

                $customer = $this->resolveCustomerForAccount($nursery->id, $activeUser, $data['customer_name'], $data['customer_phone'], $shippingAddress);
            } else {
                $customer = $this->resolveCustomerForGuest($nursery->id, $data['customer_name'], $data['customer_phone'], $shippingAddress);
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
                'subtotal' => number_format($subtotalCents / 100, 2, '.', ''),
                'discount_amount' => number_format($discount['discount_cents'] / 100, 2, '.', ''),
                'discount_type' => $discount['discount_type'],
                'coupon_id' => $discount['coupon']?->id,
                'coupon_code' => $discount['coupon']?->code,
                'shipping_address' => $shippingAddress,
                'guest_email' => ! $activeUser instanceof User ? ($data['customer_email'] ?? null) : null,
                'payment_method' => $data['payment_method'],
                'payment_status' => $isRazorpay ? 'pending' : 'unpaid',
                'expires_at' => $isRazorpay ? now()->addMinutes(15) : null,
                'total' => number_format($totalCents / 100, 2, '.', ''),
            ]);

            if ($discount['coupon'] !== null) {
                $discount['coupon']->increment('used_count');
            }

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

            return [$booking, $customer, $createdUser];
        });

        if ($createdUser instanceof User) {
            Auth::guard('web')->login($createdUser);
            $request->session()->regenerate();
            $this->cartService->mergeGuestCartsForUser($guestSessionToken, $createdUser);
        } elseif (! $user instanceof User) {
            $guestBookingIds = array_values(array_unique([
                ...array_map('intval', (array) $request->session()->get('guest_booking_ids', [])),
                $booking->id,
            ]));
            $request->session()->put('guest_booking_ids', $guestBookingIds);
        }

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

        if ($createdUser instanceof User) {
            $additional['user'] = (new UserResource($createdUser))->resolve($request);
        }

        if ($isRazorpay) {
            $additional['razorpay'] = $this->razorpayGateway->checkoutPayload($nursery, $booking, $customer);
        }

        return (new BookingResource($booking))
            ->additional($additional)
            ->response()
            ->setStatusCode(201);
    }

    private function resolveCustomerForAccount(
        int $nurseryId,
        User $user,
        string $customerName,
        string $customerPhone,
        ?string $shippingAddress,
    ): Customer {
        $customer = Customer::withoutGlobalScope(NurseryScope::class)
            ->where('nursery_id', $nurseryId)
            ->where('user_id', $user->id)
            ->first();

        if ($customer === null) {
            $phoneCustomer = Customer::withoutGlobalScope(NurseryScope::class)
                ->where('nursery_id', $nurseryId)
                ->where('phone', $customerPhone)
                ->first();

            if ($phoneCustomer !== null && $phoneCustomer->user_id !== null && $phoneCustomer->user_id !== $user->id) {
                throw ValidationException::withMessages([
                    'customer_phone' => 'This phone number is linked to another account at this nursery.',
                ]);
            }

            if ($phoneCustomer !== null) {
                $phoneCustomer->update([
                    'user_id' => $user->id,
                    'name' => trim($customerName),
                    'address' => $shippingAddress ?? $phoneCustomer->address,
                ]);

                return $phoneCustomer;
            }

            return Customer::withoutGlobalScope(NurseryScope::class)->create([
                'nursery_id' => $nurseryId,
                'user_id' => $user->id,
                'name' => trim($customerName),
                'phone' => $customerPhone,
                'address' => $shippingAddress,
            ]);
        }

        if ($shippingAddress !== null && ($customer->address === null || trim($customer->address) === '')) {
            $customer->update(['address' => $shippingAddress]);
        }

        return $customer;
    }

    private function resolveCustomerForGuest(
        int $nurseryId,
        string $customerName,
        string $customerPhone,
        ?string $shippingAddress,
    ): Customer {
        $phoneCustomer = Customer::withoutGlobalScope(NurseryScope::class)
            ->where('nursery_id', $nurseryId)
            ->where('phone', $customerPhone)
            ->first();

        if ($phoneCustomer instanceof Customer) {
            if ($phoneCustomer->user_id === null) {
                $phoneCustomer->update([
                    'name' => trim($customerName),
                    'address' => $shippingAddress ?? $phoneCustomer->address,
                ]);
            }

            return $phoneCustomer;
        }

        return Customer::withoutGlobalScope(NurseryScope::class)->create([
            'nursery_id' => $nurseryId,
            'user_id' => null,
            'name' => trim($customerName),
            'phone' => $customerPhone,
            'address' => $shippingAddress,
        ]);
    }
}
