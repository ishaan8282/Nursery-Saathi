<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListNurseryVarietiesRequest;
use App\Http\Requests\Admin\UpdateNurseryVarietyRequest;
use App\Http\Resources\NurseryVarietyResource;
use App\Models\Nursery;
use App\Models\NurseryVariety;
use App\Models\Scopes\NurseryScope;
use App\Models\Variety;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NurseryVarietyController extends Controller
{
    public function index(ListNurseryVarietiesRequest $request, Nursery $nursery): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = Variety::query()
            ->leftJoin('nursery_varieties as nursery_settings', function (JoinClause $join) use ($nursery): void {
                $join->on('nursery_settings.variety_id', '=', 'varieties.id')
                    ->where('nursery_settings.nursery_id', $nursery->id);
            })
            ->select('varieties.*', 'nursery_settings.is_active as nursery_is_active')
            ->withCount(['items as nursery_items_count' => fn (Builder $items): Builder => $items
                ->withoutGlobalScope(NurseryScope::class)
                ->where('nursery_id', $nursery->id)])
            ->orderBy('varieties.fruit_type')
            ->orderBy('varieties.name')
            ->orderBy('varieties.id');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(fn (Builder $varieties): Builder => $varieties
                ->whereRaw('LOWER(varieties.name) LIKE LOWER(?)', ['%'.$search.'%'])
                ->orWhereRaw('LOWER(varieties.fruit_type) LIKE LOWER(?)', ['%'.$search.'%']));
        }

        return NurseryVarietyResource::collection($query->paginate($filters['per_page'] ?? 30));
    }

    public function update(UpdateNurseryVarietyRequest $request, Nursery $nursery, Variety $variety): JsonResponse
    {
        $setting = NurseryVariety::withoutGlobalScope(NurseryScope::class)->updateOrCreate(
            ['nursery_id' => $nursery->id, 'variety_id' => $variety->id],
            ['is_active' => $request->validated('is_active')],
        );

        return response()->json([
            'data' => [
                'nursery_id' => $nursery->id,
                'variety_id' => $variety->id,
                'is_active' => $setting->is_active,
            ],
        ]);
    }
}
