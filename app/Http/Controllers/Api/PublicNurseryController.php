<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicNurseryItemResource;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicNurseryController extends Controller
{
    public function show(Request $request, string $slug): JsonResponse
    {
        $nursery = Nursery::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $items = NurseryItem::withoutGlobalScope(NurseryScope::class)
            ->with(['variety:id,fruit_type,name,is_active'])
            ->where('nursery_id', $nursery->id)
            ->where('is_active', true)
            ->whereRaw('stock - reserved_stock > 0')
            ->whereHas('variety.nurserySettings', fn (Builder $settings): Builder => $settings
                ->withoutGlobalScope(NurseryScope::class)
                ->where('nursery_id', $nursery->id)
                ->where('is_active', true))
            ->orderBy('type')
            ->orderBy('variety_id')
            ->orderBy('age_from')
            ->orderBy('id')
            ->paginate(12);

        return response()->json([
            'data' => [
                'nursery' => [
                    'name' => $nursery->name,
                    'slug' => $nursery->slug,
                    'phone' => $nursery->phone,
                    'address' => $nursery->address,
                ],
                'items' => PublicNurseryItemResource::collection($items->items())->resolve($request),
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
