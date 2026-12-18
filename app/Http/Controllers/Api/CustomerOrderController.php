<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\BookingLine;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use App\Services\CheckoutDiscountService;
use App\Services\RazorpayGatewayService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerOrderController extends Controller
{
    public function __construct(
        public RazorpayGatewayService $razorpayGateway,
        public CheckoutDiscountService $discountService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $nurserySlug = $request->string('nursery_slug')->trim()->toString();
        $status = $request->string('status')->trim()->toString();
        $search = $request->string('search')->trim()->toString();

        $orders = Booking::withoutGlobalScope(NurseryScope::class)
            ->with([
                'nursery:id,name,slug,phone,address',
                'customer' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)->select(['id', 'nursery_id', 'user_id', 'name', 'phone']),
                'lines' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)->select(['id', 'booking_id', 'item_description', 'quantity', 'rate', 'line_total']),
            ])
            ->withSum([
                'payments' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
            ], 'amount')
            ->withSum([
                'refunds' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
            ], 'amount')
            ->withSum([
                'refunds' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
            ], 'amount')
            ->whereHas('customer', fn (Builder $customers): Builder => $customers
                ->withoutGlobalScope(NurseryScope::class)
                ->where('user_id', $user->id))
            ->when($nurserySlug !== '', fn (Builder $query): Builder => $query->whereHas('nursery', fn (Builder $nurseries): Builder => $nurseries->where('slug', $nurserySlug)))
            ->when(in_array($status, ['new', 'confirmed', 'pending_payment', 'delivered', 'cancelled'], true), fn (Builder $query): Builder => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query): Builder => $query->where(function (Builder $inner) use ($search): void {
                $inner->where('order_number', 'like', '%'.$search.'%')
                    ->orWhereHas('nursery', fn (Builder $nurseries): Builder => $nurseries
                        ->whereRaw('LOWER(name) LIKE LOWER(?)', ['%'.$search.'%']));
            }))
            ->orderByDesc('booking_date')
            ->orderByDesc('id')
            ->paginate(10);

        return BookingResource::collection($orders);
    }

    public function show(Request $request, int $bookingId): BookingResource
    {
        $user = $request->user();

        $booking = Booking::withoutGlobalScope(NurseryScope::class)
            ->with([
                'nursery:id,name,slug,phone,address',
                'customer' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)->select(['id', 'nursery_id', 'user_id', 'name', 'phone']),
                'lines' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
                'payments' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
            ])
            ->withSum([
                'payments' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
            ], 'amount')
            ->withSum([
                'refunds' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
            ], 'amount')
            ->withSum([
                'refunds' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
            ], 'amount')
            ->whereKey($bookingId)
            ->whereHas('customer', fn (Builder $customers): Builder => $customers
                ->withoutGlobalScope(NurseryScope::class)
                ->where('user_id', $user->id))
            ->firstOrFail();

        return new BookingResource($booking);
    }

    public function cancel(Request $request, int $bookingId): BookingResource
    {
        $user = $request->user();

        $booking = DB::transaction(function () use ($user, $bookingId): Booking {
            $lockedBooking = Booking::withoutGlobalScope(NurseryScope::class)
                ->whereKey($bookingId)
                ->whereHas('customer', fn (Builder $customers): Builder => $customers
                    ->withoutGlobalScope(NurseryScope::class)
                    ->where('user_id', $user->id))
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedBooking->status, ['new', 'confirmed', 'pending_payment'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'This order can no longer be cancelled.',
                ]);
            }

            $paidAmount = (float) $lockedBooking->payments()
                ->withoutGlobalScope(NurseryScope::class)
                ->sum('amount');
            $refundedAmount = (float) $lockedBooking->refunds()
                ->withoutGlobalScope(NurseryScope::class)
                ->sum('amount');
            $remainingPaid = max(0, $paidAmount - $refundedAmount);

            if ($remainingPaid > 0) {
                if ($lockedBooking->payment_method !== 'razorpay') {
                    throw ValidationException::withMessages([
                        'status' => 'Please contact the nursery to process a refund for this paid order.',
                    ]);
                }

                $this->razorpayGateway->issueRefund(
                    $lockedBooking,
                    $remainingPaid,
                    'razorpay',
                    $user->id,
                    null,
                    'Customer cancelled order before delivery',
                );
            }

            if (in_array($lockedBooking->status, ['confirmed', 'pending_payment'], true)) {
                $lines = BookingLine::withoutGlobalScope(NurseryScope::class)
                    ->where('booking_id', $lockedBooking->id)
                    ->orderBy('nursery_item_id')
                    ->get();

                foreach ($lines as $line) {
                    $item = NurseryItem::withoutGlobalScope(NurseryScope::class)
                        ->whereKey($line->nursery_item_id)
                        ->lockForUpdate()
                        ->first();

                    if ($item instanceof NurseryItem) {
                        $item->reserved_stock = max(0, $item->reserved_stock - $line->quantity);
                        $item->save();
                    }
                }
            }

            $this->discountService->releaseBookingCoupon($lockedBooking);

            $lockedBooking->update(['status' => 'cancelled']);

            return $lockedBooking;
        });

        $booking->load([
            'nursery:id,name,slug,phone,address',
            'customer' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)->select(['id', 'nursery_id', 'user_id', 'name', 'phone']),
            'lines' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
        ])->loadSum([
            'payments' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
        ], 'amount')->loadSum([
            'refunds' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
        ], 'amount');

        return new BookingResource($booking);
    }
}
