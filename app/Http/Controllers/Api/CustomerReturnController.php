<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Returns\StoreCustomerReturnRequest;
use App\Http\Resources\ReturnRequestResource;
use App\Models\Booking;
use App\Models\BookingLine;
use App\Models\ReturnRequest;
use App\Models\ReturnRequestItem;
use App\Models\Scopes\NurseryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerReturnController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $returns = ReturnRequest::withoutGlobalScope(NurseryScope::class)
            ->with([
                'booking' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)
                    ->with('nursery:id,name,slug,phone')
                    ->withSum(['payments' => fn ($p) => $p->withoutGlobalScope(NurseryScope::class)], 'amount')
                    ->withSum(['refunds' => fn ($r) => $r->withoutGlobalScope(NurseryScope::class)], 'amount'),
                'customer' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)->select(['id', 'name', 'phone']),
                'items.bookingLine' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
            ])
            ->whereHas('customer', fn (Builder $customers): Builder => $customers
                ->withoutGlobalScope(NurseryScope::class)
                ->where('user_id', $user->id))
            ->orderByDesc('id')
            ->paginate(10);

        return ReturnRequestResource::collection($returns);
    }

    public function store(StoreCustomerReturnRequest $request, int $bookingId): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $returnRequest = DB::transaction(function () use ($user, $bookingId, $data): ReturnRequest {
            $booking = Booking::withoutGlobalScope(NurseryScope::class)
                ->whereKey($bookingId)
                ->whereHas('customer', fn (Builder $customers): Builder => $customers
                    ->withoutGlobalScope(NurseryScope::class)
                    ->where('user_id', $user->id))
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->status !== 'delivered') {
                throw ValidationException::withMessages([
                    'booking' => 'Return requests can only be submitted for delivered orders.',
                ]);
            }

            $lines = BookingLine::withoutGlobalScope(NurseryScope::class)
                ->where('booking_id', $booking->id)
                ->get()
                ->keyBy('id');

            $existingReturned = ReturnRequestItem::query()
                ->whereHas('returnRequest', fn (Builder $query): Builder => $query
                    ->withoutGlobalScope(NurseryScope::class)
                    ->where('booking_id', $booking->id)
                    ->where('status', '!=', 'rejected'))
                ->selectRaw('booking_line_id, SUM(quantity) as total_qty')
                ->groupBy('booking_line_id')
                ->pluck('total_qty', 'booking_line_id');

            $requestedRefundCents = 0;
            $preparedLines = [];

            foreach ($data['items'] as $index => $entry) {
                $lineId = (int) $entry['booking_line_id'];
                $qty = (int) $entry['quantity'];
                $line = $lines->get($lineId);

                if (! $line instanceof BookingLine) {
                    throw ValidationException::withMessages([
                        "items.{$index}.booking_line_id" => 'Selected item does not belong to this order.',
                    ]);
                }

                $alreadyReturned = (int) ($existingReturned[$lineId] ?? 0);
                $returnable = max(0, $line->quantity - $alreadyReturned);

                if ($qty > $returnable) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => "{$line->item_description}: only {$returnable} unit(s) remain returnable.",
                    ]);
                }

                $lineRefundCents = (int) round((float) $line->rate * 100) * $qty;
                $requestedRefundCents += $lineRefundCents;
                $preparedLines[] = [
                    'booking_line_id' => $line->id,
                    'quantity' => $qty,
                    'line_refund_amount' => number_format($lineRefundCents / 100, 2, '.', ''),
                ];
            }

            $returnRequest = ReturnRequest::withoutGlobalScope(NurseryScope::class)->create([
                'return_number' => ReturnRequest::generateReturnNumber(),
                'nursery_id' => $booking->nursery_id,
                'booking_id' => $booking->id,
                'customer_id' => $booking->customer_id,
                'requested_by_user_id' => $user->id,
                'status' => 'requested',
                'reason' => $data['reason'],
                'customer_notes' => $data['customer_notes'] ?? null,
                'requested_refund_amount' => number_format($requestedRefundCents / 100, 2, '.', ''),
            ]);

            foreach ($preparedLines as $prepared) {
                $returnRequest->items()->create($prepared);
            }

            return $returnRequest;
        });

        $returnRequest->load([
            'booking' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)
                ->with('nursery:id,name,slug,phone')
                ->withSum(['payments' => fn ($p) => $p->withoutGlobalScope(NurseryScope::class)], 'amount')
                ->withSum(['refunds' => fn ($r) => $r->withoutGlobalScope(NurseryScope::class)], 'amount'),
            'customer' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)->select(['id', 'name', 'phone']),
            'items.bookingLine' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class),
        ]);

        return (new ReturnRequestResource($returnRequest))->response()->setStatusCode(201);
    }
}
