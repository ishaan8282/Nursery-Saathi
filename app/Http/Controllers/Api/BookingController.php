<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bookings\ListBookingsRequest;
use App\Http\Requests\Bookings\StoreBookingPaymentRequest;
use App\Http\Requests\Bookings\StoreBookingRequest;
use App\Http\Requests\Bookings\UpdateBookingStatusRequest;
use App\Http\Requests\Returns\IssueReturnRefundRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\BookingLine;
use App\Models\BookingPayment;
use App\Models\Customer;
use App\Models\NurseryItem;
use App\Services\CheckoutDiscountService;
use App\Services\RazorpayGatewayService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function __construct(public RazorpayGatewayService $razorpayGateway) {}

    public function index(ListBookingsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = Booking::query()
            ->with(['customer:id,name,phone', 'lines:id,booking_id,item_description,quantity,rate,line_total'])
            ->withSum('payments', 'amount')
            ->withSum('refunds', 'amount')
            ->orderByDesc('booking_date')
            ->orderByDesc('id');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->whereHas('customer', fn (Builder $customers): Builder => $customers
                ->whereRaw('LOWER(name) LIKE LOWER(?)', ['%'.$search.'%'])
                ->orWhereRaw('LOWER(phone) LIKE LOWER(?)', ['%'.$search.'%']));
        }

        return BookingResource::collection($query->paginate($filters['per_page'] ?? 20));
    }

    public function store(StoreBookingRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $booking = DB::transaction(function () use ($data, $user): Booking {
            $customer = Customer::query()->findOrFail($data['customer_id']);
            $itemIds = collect($data['lines'])->pluck('nursery_item_id')->sort()->values();
            $items = NurseryItem::query()
                ->with('variety:id,fruit_type,name')
                ->whereKey($itemIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            abort_unless($items->count() === $itemIds->count(), 404);
            abort_unless($items->every(fn (NurseryItem $item): bool => $item->is_active), 422, 'One or more stock items are inactive.');

            foreach ($data['lines'] as $lineIndex => $line) {
                $item = $items->get($line['nursery_item_id']);
                $available = $item->availableStock();

                if ($line['quantity'] > $available) {
                    $itemDescription = $item->describe();

                    throw ValidationException::withMessages([
                        "lines.{$lineIndex}.quantity" => "{$itemDescription}: stock {$item->stock}, reserved {$item->reserved_stock}, available {$available}; you requested {$line['quantity']}. Please reduce the quantity or update stock.",
                    ]);
                }
            }

            $booking = Booking::create([
                'nursery_id' => $user->nursery_id,
                'customer_id' => $customer->id,
                'created_by_user_id' => $user->id,
                'booking_date' => $data['booking_date'],
                'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
                'requirement_notes' => $data['requirement_notes'] ?? null,
                'status' => 'new',
                'total' => 0,
            ]);
            $totalCents = 0;

            foreach ($data['lines'] as $line) {
                $item = $items->get($line['nursery_item_id']);
                $rateCents = (int) round((float) $item->price * 100);
                $lineTotalCents = $rateCents * $line['quantity'];
                $totalCents += $lineTotalCents;

                BookingLine::create([
                    'nursery_id' => $user->nursery_id,
                    'booking_id' => $booking->id,
                    'nursery_item_id' => $item->id,
                    'item_description' => $item->describe(),
                    'quantity' => $line['quantity'],
                    'rate' => $item->price,
                    'line_total' => number_format($lineTotalCents / 100, 2, '.', ''),
                ]);
            }

            if ($totalCents > 999_999_999_999) {
                throw ValidationException::withMessages(['lines' => 'Booking total exceeds the maximum allowed limit.']);
            }

            $booking->update(['total' => number_format($totalCents / 100, 2, '.', '')]);

            return $booking;
        });

        return (new BookingResource($booking->load(['customer', 'lines'])->loadSum('payments', 'amount')))
            ->response()
            ->setStatusCode(201);
    }

    public function updateStatus(UpdateBookingStatusRequest $request, Booking $booking): BookingResource
    {
        $status = $request->validated('status');

        DB::transaction(function () use ($booking, $status): void {
            $booking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $lines = BookingLine::query()
                ->where('booking_id', $booking->id)
                ->orderBy('nursery_item_id')
                ->get();
            $items = collect();

            foreach ($lines as $line) {
                $item = NurseryItem::query()->whereKey($line->nursery_item_id)->lockForUpdate()->firstOrFail();
                $items->put($line->id, $item);
            }

            if ($status === 'confirmed') {
                abort_unless($booking->status === 'new', 422, 'Only new bookings can be confirmed.');

                foreach ($lines as $line) {
                    $item = $items->get($line->id);
                    $available = $item->stock - $item->reserved_stock;

                    if ($line->quantity > $available) {
                        throw ValidationException::withMessages([
                            'status' => "Only {$available} available for {$line->item_description}.",
                        ]);
                    }

                    $item->reserved_stock += $line->quantity;
                    $item->save();
                }
            } elseif ($status === 'delivered') {
                abort_unless($booking->status === 'confirmed', 422, 'Only confirmed bookings can be delivered.');

                foreach ($lines as $line) {
                    $item = $items->get($line->id);
                    if ($item->reserved_stock < $line->quantity || $item->stock < $line->quantity) {
                        throw ValidationException::withMessages(['status' => 'Reserved stock does not match booking quantity.']);
                    }

                    $item->reserved_stock -= $line->quantity;
                    $item->stock -= $line->quantity;
                    $item->save();
                }
            } else {
                abort_unless(in_array($booking->status, ['new', 'confirmed', 'pending_payment'], true), 422, 'This booking cannot be cancelled.');

                if (in_array($booking->status, ['confirmed', 'pending_payment'], true)) {
                    foreach ($lines as $line) {
                        $item = $items->get($line->id);
                        abort_if($item->reserved_stock < $line->quantity, 422, 'Reserved stock does not match booking quantity.');
                        $item->reserved_stock -= $line->quantity;
                        $item->save();
                    }
                }

                app(CheckoutDiscountService::class)->releaseBookingCoupon($booking);
            }

            $booking->update([
                'status' => $status,
                'delivered_at' => $status === 'delivered' ? now() : null,
            ]);
        });

        return new BookingResource($booking->fresh()
            ->load(['customer', 'lines', 'payments'])
            ->loadSum('payments', 'amount'));
    }

    public function storePayment(StoreBookingPaymentRequest $request, Booking $booking): JsonResponse
    {
        $payment = DB::transaction(function () use ($request, $booking): BookingPayment {
            $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->status === 'cancelled') {
                throw ValidationException::withMessages(['amount' => 'Payments cannot be recorded on a cancelled booking.']);
            }

            $data = $request->validated();
            $paidCents = (int) round((float) $lockedBooking->payments()->sum('amount') * 100);
            $totalCents = (int) round((float) $lockedBooking->total * 100);
            $amountCents = (int) round((float) $data['amount'] * 100);

            if ($amountCents > $totalCents - $paidCents) {
                throw ValidationException::withMessages(['amount' => 'Payment cannot exceed the booking due amount.']);
            }

            $payment = BookingPayment::create([
                ...$data,
                'nursery_id' => $lockedBooking->nursery_id,
                'booking_id' => $lockedBooking->id,
                'received_by_user_id' => $request->user()->id,
                'type' => 'payment',
                'status' => 'captured',
                'gateway' => 'manual',
            ]);

            $newPaidCents = $paidCents + $amountCents;
            $lockedBooking->update([
                'payment_status' => $newPaidCents >= $totalCents ? 'paid' : 'partial',
            ]);

            return $payment;
        });

        $booking->refresh()->load(['customer', 'lines', 'payments'])->loadSum('payments', 'amount')->loadSum('refunds', 'amount');

        return (new BookingResource($booking))->response()->setStatusCode(201);
    }

    public function storeRefund(IssueReturnRefundRequest $request, Booking $booking): JsonResponse
    {
        $data = $request->validated();

        $this->razorpayGateway->issueRefund(
            $booking,
            (float) $data['amount'],
            $data['method'],
            $request->user()->id,
            $data['reference'] ?? null,
            $data['notes'] ?? 'Manager issued refund',
        );

        $booking->refresh()->load(['customer', 'lines', 'payments'])->loadSum('payments', 'amount')->loadSum('refunds', 'amount');

        return (new BookingResource($booking))->response()->setStatusCode(201);
    }
}
