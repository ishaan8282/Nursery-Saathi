<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Items\ListNurseryItemsRequest;
use App\Http\Resources\PublicNurseryItemResource;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class PublicNurseryController extends Controller
{
    public function show(ListNurseryItemsRequest $request, string $slug): JsonResponse
    {
        $filters = $request->validated();
        $nursery = Nursery::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $availableItems = NurseryItem::withoutGlobalScope(NurseryScope::class)
            ->with(['variety:id,fruit_type,name,is_active'])
            ->where('nursery_items.nursery_id', $nursery->id)
            ->where('nursery_items.is_active', true)
            ->whereRaw('nursery_items.stock - nursery_items.reserved_stock > 0')
            ->whereHas('variety', fn (Builder $varieties): Builder => $varieties
                ->where('varieties.is_active', true)
                ->whereHas('nurserySettings', fn (Builder $settings): Builder => $settings
                    ->withoutGlobalScope(NurseryScope::class)
                    ->where('nursery_varieties.nursery_id', $nursery->id)
                    ->where('nursery_varieties.is_active', true)));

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
