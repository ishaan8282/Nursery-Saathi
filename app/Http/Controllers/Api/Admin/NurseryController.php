<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListNurseriesRequest;
use App\Http\Requests\Admin\StoreNurseryRequest;
use App\Http\Requests\Admin\UpdateNurseryRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\NurseryItemResource;
use App\Http\Resources\NurseryResource;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class NurseryController extends Controller
{
    public function index(ListNurseriesRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = Nursery::query()->withCount('managers')->orderBy('name')->orderBy('id');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($query) use ($search): void {
                $query->whereRaw('LOWER(name) LIKE LOWER(?)', ['%'.$search.'%'])
                    ->orWhereRaw('LOWER(slug) LIKE LOWER(?)', ['%'.$search.'%']);
            });
        }

        if (array_key_exists('is_active', $filters)) {
            $query->where('is_active', $filters['is_active']);
        }

        return NurseryResource::collection($query->paginate($filters['per_page'] ?? 15));
    }

    public function store(StoreNurseryRequest $request): JsonResponse
    {
        $data = $request->validated();
        $manager = $data['manager'];
        unset($data['manager']);

        $nursery = DB::transaction(function () use ($data, $manager): Nursery {
            $nursery = Nursery::create($data);
            $nursery->managers()->create([
                'name' => $manager['name'],
                'email' => $manager['email'],
                'password' => $manager['password'],
                'role' => AccountRole::Manager,
                'is_active' => true,
            ]);

            return $nursery;
        });

        return (new NurseryResource($nursery->loadCount('managers')))->response()->setStatusCode(201);
    }

    public function update(UpdateNurseryRequest $request, Nursery $nursery): NurseryResource
    {
        $nursery->update($request->validated());

        return new NurseryResource($nursery->loadCount('managers'));
    }

    public function show(Nursery $nursery): NurseryResource
    {
        $nursery->loadCount('managers');

        $bookingsQuery = Booking::withoutGlobalScope(NurseryScope::class)->where('nursery_id', $nursery->id);
        $itemsQuery = NurseryItem::withoutGlobalScope(NurseryScope::class)->where('nursery_id', $nursery->id);

        return (new NurseryResource($nursery))->additional([
            'stats' => [
                'items_total' => (clone $itemsQuery)->count(),
                'active_items' => (clone $itemsQuery)->where('is_active', true)->count(),
                'bookings_total' => (clone $bookingsQuery)->count(),
                'online_orders_total' => (clone $bookingsQuery)->where('source', 'online')->count(),
                'customers_total' => Customer::withoutGlobalScope(NurseryScope::class)->where('nursery_id', $nursery->id)->count(),
                'delivered_revenue' => number_format((float) (clone $bookingsQuery)->where('status', 'delivered')->sum('total'), 2, '.', ''),
            ],
        ]);
    }

    public function items(Request $request, Nursery $nursery): AnonymousResourceCollection
    {
        $search = $request->string('search')->trim()->toString();
        $type = $request->string('type')->trim()->toString();
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $query = NurseryItem::withoutGlobalScope(NurseryScope::class)
            ->with('variety:id,fruit_type,name,is_active')
            ->where('nursery_id', $nursery->id)
            ->when(in_array($type, ['plant', 'budwood'], true), fn (Builder $items): Builder => $items->where('type', $type))
            ->when($search !== '', fn (Builder $items): Builder => $items->whereHas('variety', fn (Builder $varieties): Builder => $varieties
                ->whereRaw('LOWER(name) LIKE LOWER(?)', ['%'.$search.'%'])))
            ->orderByDesc('id');

        return NurseryItemResource::collection($query->paginate($perPage));
    }

    public function toggleItem(Request $request, Nursery $nursery, int $itemId): NurseryItemResource
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $item = NurseryItem::withoutGlobalScope(NurseryScope::class)
            ->where('nursery_id', $nursery->id)
            ->findOrFail($itemId);

        $item->update(['is_active' => (bool) $data['is_active']]);

        return new NurseryItemResource($item->load('variety'));
    }

    public function bookings(Request $request, Nursery $nursery): AnonymousResourceCollection
    {
        $source = $request->string('source')->trim()->toString();
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $query = Booking::withoutGlobalScope(NurseryScope::class)
            ->with([
                'customer' => fn ($customers) => $customers->withoutGlobalScope(NurseryScope::class)->select(['id', 'name', 'phone']),
                'lines' => fn ($lines) => $lines->withoutGlobalScope(NurseryScope::class)->select(['id', 'booking_id', 'item_description', 'quantity', 'rate', 'line_total']),
            ])
            ->withSum(['payments' => fn ($payments) => $payments->withoutGlobalScope(NurseryScope::class)], 'amount')
            ->where('nursery_id', $nursery->id)
            ->when(in_array($source, ['online', 'manual'], true), fn (Builder $bookings): Builder => $bookings->where('source', $source))
            ->orderByDesc('booking_date')
            ->orderByDesc('id');

        return BookingResource::collection($query->paginate($perPage));
    }

    public function destroy(Nursery $nursery): Response
    {
        $nursery->update(['is_active' => false]);
        $nursery->delete();

        return response()->noContent();
    }
}
