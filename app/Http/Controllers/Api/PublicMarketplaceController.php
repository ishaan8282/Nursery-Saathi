<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicMarketplaceItemResource;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use App\Models\Variety;
use App\Services\CheckoutDiscountService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicMarketplaceController extends Controller
{
    public function __construct(public CheckoutDiscountService $discountService) {}

    public function index(Request $request): JsonResponse
    {
        $type = $request->string('type')->trim()->toString();
        $fruitType = $request->string('fruit_type')->trim()->toString();
        $search = $request->string('search')->trim()->toString();
        $nurseryId = $request->integer('nursery_id');
        $fulfillment = $request->string('fulfillment')->trim()->toString();
        $sort = $request->string('sort')->trim()->toString();
        $perPage = min(max($request->integer('per_page', 12), 1), 48);

        $baseQuery = $this->baseAvailableQuery();

        $typeCounts = (clone $baseQuery)
            ->selectRaw('nursery_items.type as item_type')
            ->selectRaw('COUNT(*) as item_count')
            ->groupBy('nursery_items.type')
            ->pluck('item_count', 'item_type');

        $nurseryCounts = (clone $baseQuery)
            ->selectRaw('nursery_items.nursery_id')
            ->selectRaw('COUNT(*) as items_count')
            ->groupBy('nursery_items.nursery_id')
            ->pluck('items_count', 'nursery_id');

        $activeNurseries = Nursery::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Nursery $nursery): array => [
                'id' => $nursery->id,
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
                'live_items_count' => (int) ($nurseryCounts[$nursery->id] ?? 0),
            ])
            ->values();

        $fruitTypes = (clone $baseQuery)
            ->when(in_array($type, ['plant', 'budwood'], true), fn (Builder $query): Builder => $query->where('nursery_items.type', $type))
            ->join('varieties', 'nursery_items.variety_id', '=', 'varieties.id')
            ->select('varieties.fruit_type')
            ->distinct()
            ->orderBy('varieties.fruit_type')
            ->pluck('varieties.fruit_type');

        $itemsQuery = (clone $baseQuery)
            ->with(['variety:id,fruit_type,name,is_active', 'nursery'])
            ->when(in_array($type, ['plant', 'budwood'], true), fn (Builder $query): Builder => $query->where('nursery_items.type', $type))
            ->when($fruitType !== '' && $fruitType !== 'all', fn (Builder $query): Builder => $query->whereHas('variety', fn (Builder $varieties): Builder => $varieties->where('varieties.fruit_type', $fruitType)))
            ->when($nurseryId > 0, fn (Builder $query): Builder => $query->where('nursery_items.nursery_id', $nurseryId))
            ->when($fulfillment === 'delivery', fn (Builder $query): Builder => $query->whereHas('nursery', fn (Builder $nurseries): Builder => $nurseries->where('delivery_enabled', true)))
            ->when($fulfillment === 'pickup', fn (Builder $query): Builder => $query->whereHas('nursery', fn (Builder $nurseries): Builder => $nurseries->where('pickup_enabled', true)))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = '%'.$search.'%';
                $query->where(function (Builder $inner) use ($pattern): void {
                    $inner->whereHas('variety', fn (Builder $varieties): Builder => $varieties
                        ->whereRaw('LOWER(varieties.name) LIKE LOWER(?)', [$pattern])
                        ->orWhereRaw('LOWER(varieties.fruit_type) LIKE LOWER(?)', [$pattern]))
                        ->orWhereHas('nursery', fn (Builder $nurseries): Builder => $nurseries
                            ->whereRaw('LOWER(nurseries.name) LIKE LOWER(?)', [$pattern])
                            ->orWhereRaw('LOWER(COALESCE(nurseries.address, \'\')) LIKE LOWER(?)', [$pattern]));
                });
            });

        if ($sort === 'price_desc') {
            $itemsQuery->orderByDesc('nursery_items.price')->orderByDesc('nursery_items.id');
        } elseif ($sort === 'latest') {
            $itemsQuery->orderByDesc('nursery_items.id');
        } else {
            $itemsQuery->orderBy('nursery_items.price')->orderBy('nursery_items.id');
        }

        $items = $itemsQuery->paginate($perPage);
        $pageItems = collect($items->items());

        if ($pageItems->isNotEmpty()) {
            $varietyIds = $pageItems->pluck('variety_id')->unique()->values();
            $comparisonStats = (clone $baseQuery)
                ->whereIn('nursery_items.variety_id', $varietyIds)
                ->selectRaw('nursery_items.variety_id, nursery_items.type, COUNT(DISTINCT nursery_items.nursery_id) as sellers_count, MIN(nursery_items.price) as min_price')
                ->groupBy('nursery_items.variety_id', 'nursery_items.type')
                ->get()
                ->keyBy(fn (object $row): string => $row->variety_id.':'.$row->type);

            foreach ($pageItems as $item) {
                $stat = $comparisonStats->get($item->variety_id.':'.$item->type);
                $item->setAttribute('comparison_sellers_count', $stat?->sellers_count ?? 1);
                $item->setAttribute('comparison_min_price', $stat?->min_price ?? $item->price);
            }
        }

        return response()->json([
            'data' => [
                'items' => PublicMarketplaceItemResource::collection($pageItems)->resolve($request),
                'nurseries' => $activeNurseries,
                'filters' => [
                    'type_counts' => [
                        'plant' => (int) ($typeCounts['plant'] ?? 0),
                        'budwood' => (int) ($typeCounts['budwood'] ?? 0),
                    ],
                    'fruit_types' => $fruitTypes,
                ],
            ],
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function offers(Request $request, int $varietyId): JsonResponse
    {
        $variety = Variety::query()
            ->where('is_active', true)
            ->findOrFail($varietyId);

        $type = $request->string('type')->trim()->toString();

        $offers = $this->baseAvailableQuery()
            ->with(['variety:id,fruit_type,name,is_active', 'nursery'])
            ->where('nursery_items.variety_id', $variety->id)
            ->when(in_array($type, ['plant', 'budwood'], true), fn (Builder $query): Builder => $query->where('nursery_items.type', $type))
            ->orderBy('nursery_items.price')
            ->orderByRaw('(nursery_items.stock - nursery_items.reserved_stock) DESC')
            ->get();

        return response()->json([
            'data' => [
                'variety' => [
                    'id' => $variety->id,
                    'fruit_type' => $variety->fruit_type,
                    'name' => $variety->name,
                ],
                'offers' => PublicMarketplaceItemResource::collection($offers)->resolve($request),
            ],
        ]);
    }

    private function baseAvailableQuery(): Builder
    {
        return NurseryItem::withoutGlobalScope(NurseryScope::class)
            ->where('nursery_items.is_active', true)
            ->whereRaw('nursery_items.stock - nursery_items.reserved_stock > 0')
            ->whereHas('nursery', fn (Builder $nurseries): Builder => $nurseries->where('nurseries.is_active', true))
            ->whereHas('variety', fn (Builder $varieties): Builder => $varieties->where('varieties.is_active', true))
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('nursery_varieties')
                    ->whereColumn('nursery_varieties.nursery_id', 'nursery_items.nursery_id')
                    ->whereColumn('nursery_varieties.variety_id', 'nursery_items.variety_id')
                    ->where('nursery_varieties.is_active', true);
            });
    }
}
