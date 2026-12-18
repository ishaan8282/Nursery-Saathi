<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Nursery;
use App\Models\Scopes\NurseryScope;
use App\Services\PublicCartService;
use App\Services\RazorpayGatewayService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RazorpayPaymentController extends Controller
{
    public function __construct(
        public PublicCartService $cartService,
        public RazorpayGatewayService $razorpayGateway,
    ) {}

    public function verify(Request $request, string $slug): BookingResource
    {
        $nursery = $this->cartService->resolvePublicNursery($slug);
        $data = $request->validate([
            'booking_id' => ['required', 'integer', 'min:1'],
            'razorpay_order_id' => ['required', 'string', 'max:120'],
            'razorpay_payment_id' => ['required', 'string', 'max:120'],
            'razorpay_signature' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();

        $booking = Booking::withoutGlobalScope(NurseryScope::class)
            ->whereKey($data['booking_id'])
            ->where('nursery_id', $nursery->id)
            ->whereHas('customer', fn (Builder $customers): Builder => $customers
                ->withoutGlobalScope(NurseryScope::class)
                ->where('user_id', $user->id))
            ->firstOrFail();

        if ($booking->gateway_order_id !== $data['razorpay_order_id']) {
            throw ValidationException::withMessages([
                'razorpay_order_id' => 'Order ID match nahi kar rahi hai.',
            ]);
        }

        if (! $this->razorpayGateway->verifyCheckoutSignature(
            $nursery,
            $data['razorpay_order_id'],
            $data['razorpay_payment_id'],
            $data['razorpay_signature'],
        )) {
            throw ValidationException::withMessages([
                'razorpay_signature' => 'Payment signature verify nahi ho payi.',
            ]);
        }

        $this->razorpayGateway->recordCapturedPayment(
            $booking,
            $data['razorpay_order_id'],
            $data['razorpay_payment_id'],
            $data,
            'Razorpay checkout verified payment',
        );

        $booking->refresh()->load([
            'nursery:id,name,slug,phone,address',
            'customer' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
            'lines' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
        ])->loadSum([
            'payments' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
        ], 'amount');

        return new BookingResource($booking);
    }

    public function retry(Request $request, int $bookingId): JsonResponse
    {
        $user = $request->user();

        $booking = Booking::withoutGlobalScope(NurseryScope::class)
            ->with([
                'nursery',
                'customer' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
                'lines' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
            ])
            ->withSum([
                'payments' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
            ], 'amount')
            ->whereKey($bookingId)
            ->whereHas('customer', fn (Builder $customers): Builder => $customers
                ->withoutGlobalScope(NurseryScope::class)
                ->where('user_id', $user->id))
            ->firstOrFail();

        if ($booking->status !== 'pending_payment' || $booking->payment_method !== 'razorpay') {
            throw ValidationException::withMessages([
                'booking' => 'Is order par online payment pending nahi hai.',
            ]);
        }

        if ($booking->expires_at !== null && $booking->expires_at->isPast()) {
            throw ValidationException::withMessages([
                'booking' => 'Is order ka payment time expire ho chuka hai. Naya order place karein.',
            ]);
        }

        /** @var Nursery $nursery */
        $nursery = $booking->nursery;
        /** @var Customer $customer */
        $customer = $booking->customer;

        if (! $booking->gateway_order_id) {
            $razorpayOrder = $this->razorpayGateway->createOrder($nursery, $booking);
            $booking->update(['gateway_order_id' => $razorpayOrder['id']]);
        }

        return (new BookingResource($booking))
            ->additional([
                'razorpay' => $this->razorpayGateway->checkoutPayload($nursery, $booking, $customer),
            ])
            ->response();
    }
}
