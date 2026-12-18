<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Scopes\NurseryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrderController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $source = $request->string('source')->trim()->toString();
        $status = $request->string('status')->trim()->toString();
        $nurseryId = $request->integer('nursery_id');
        $search = $request->string('search')->trim()->toString();
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $query = Booking::withoutGlobalScope(NurseryScope::class)
            ->with([
                'nursery:id,name,slug,phone',
                'customer' => fn ($customers) => $customers->withoutGlobalScope(NurseryScope::class)->select(['id', 'name', 'phone']),
                'lines' => fn ($lines) => $lines->withoutGlobalScope(NurseryScope::class)->select(['id', 'booking_id', 'item_description', 'quantity', 'rate', 'line_total']),
            ])
            ->withSum(['payments' => fn ($payments) => $payments->withoutGlobalScope(NurseryScope::class)], 'amount')
            ->orderByDesc('booking_date')
            ->orderByDesc('id');

        if (in_array($source, ['online', 'manual'], true)) {
            $query->where('source', $source);
        }

        if (in_array($status, ['new', 'confirmed', 'delivered', 'cancelled'], true)) {
            $query->where('status', $status);
        }

        if ($nurseryId > 0) {
            $query->where('nursery_id', $nurseryId);
        }

        if ($search !== '') {
            $query->where(function (Builder $bookings) use ($search): void {
                $bookings->where('order_number', 'like', '%'.$search.'%')
                    ->orWhereHas('customer', fn (Builder $customers): Builder => $customers
                        ->withoutGlobalScope(NurseryScope::class)
                        ->whereRaw('LOWER(name) LIKE LOWER(?)', ['%'.$search.'%'])
                        ->orWhere('phone', 'like', '%'.$search.'%'));
            });
        }

        return BookingResource::collection($query->paginate($perPage));
    }
}
