<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Items\ListNurseryItemsRequest;
use App\Http\Resources\PublicNurseryItemResource;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Services\CheckoutDiscountService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class PublicNurseryController extends Controller
{
    public function __construct(public CheckoutDiscountService $discountService) {}

    public function show(ListNurseryItemsRequest $request, string $slug): JsonResponse
    {
        $filters = $request->validated();
        $nursery = Nursery::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $availableItems = NurseryItem::publiclyAvailableForNursery($nursery->id)
            ->with(['variety:id,fruit_type,name,is_active']);

        $typeCounts = (clone $availableItems)
            ->selectRaw('nursery_items.type as item_type')
            ->selectRaw('COUNT(*) as item_count')
            ->groupBy('nursery_items.type')
            ->pluck('item_count', 'item_type');
        $fruitTypesQuery = (clone $availableItems);

        if (! empty($filters['type'])) {
            $fruitTypesQuery->where('nursery_items.type', $filters['type']);
        }

        $fruitTypes = $fruitTypesQuery
            ->join('varieties', 'nursery_items.variety_id', '=', 'varieties.id')
            ->select('varieties.fruit_type')
            ->distinct()
            ->orderBy('varieties.fruit_type')
            ->pluck('varieties.fruit_type');

        $itemsQuery = (clone $availableItems)
            ->when(! empty($filters['type']), fn (Builder $query): Builder => $query->where('nursery_items.type', $filters['type']))
            ->when(! empty($filters['fruit_type']), fn (Builder $query): Builder => $query->whereHas('variety', fn (Builder $varieties): Builder => $varieties->where('varieties.fruit_type', $filters['fruit_type'])))
            ->when(! empty($filters['search']), fn (Builder $query): Builder => $query->whereHas('variety', fn (Builder $varieties): Builder => $varieties->whereRaw('LOWER(varieties.name) LIKE LOWER(?)', ['%'.$filters['search'].'%'])))
            ->orderBy('nursery_items.type')
            ->orderBy('nursery_items.variety_id')
            ->orderBy('nursery_items.age_from')
            ->orderBy('nursery_items.id');

        $items = $itemsQuery->paginate($filters['per_page'] ?? 12);

        return response()->json([
            'data' => [
                'nursery' => [
                    'name' => $nursery->name,
                    'slug' => $nursery->slug,
                    'phone' => $nursery->phone,
                    'address' => $nursery->address,
                    'online_orders_enabled' => $nursery->online_orders_enabled,
                    'cod_enabled' => $nursery->cod_enabled,
                    'pickup_enabled' => $nursery->pickup_enabled,
                    'delivery_enabled' => $nursery->delivery_enabled,
                    'delivery_fee' => number_format((float) $nursery->delivery_fee, 2, '.', ''),
                    'razorpay_enabled' => $nursery->razorpay_enabled && $nursery->razorpay_key_id !== null && $nursery->razorpay_key_secret !== null,
                    'offers' => $this->discountService->publicNurseryOffers($nursery),
                ],
                'items' => PublicNurseryItemResource::collection($items->items())->resolve($request),
                'filters' => [
                    'type_counts' => [
                        'plant' => (int) ($typeCounts['plant'] ?? 0),
                        'budwood' => (int) ($typeCounts['budwood'] ?? 0),
                    ],
                    'fruit_types' => $fruitTypes,
                ],
            ],
            'links' => [
                'next' => $items->nextPageUrl(),
                'prev' => $items->previousPageUrl(),
            ],
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }
}
