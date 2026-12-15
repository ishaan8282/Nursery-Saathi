<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateNurseryVarietyRequest;
use App\Http\Requests\Admin\UpdateVarietyRequest;
use App\Http\Requests\Catalog\ListVarietiesRequest;
use App\Http\Requests\Catalog\StoreVarietyRequest;
use App\Http\Resources\VarietyResource;
use App\Models\NurseryVariety;
use App\Models\Variety;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class VarietyController extends Controller
{
    public function fruitTypes(): JsonResponse
    {
        return response()->json([
            'data' => Variety::query()
                ->whereNotNull('fruit_type')
                ->distinct()
                ->orderBy('fruit_type')
                ->pluck('fruit_type'),
        ]);
    }

    public function index(ListVarietiesRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = Variety::query()->orderBy('fruit_type')->orderBy('name')->orderBy('id');

        if ($request->user()->isManager()) {
            $nurseryId = $request->user()->nursery_id;
            $query->where('varieties.is_active', true);
            $query->leftJoin('nursery_varieties as nursery_settings', function (JoinClause $join) use ($nurseryId): void {
                $join->on('nursery_settings.variety_id', '=', 'varieties.id')
                    ->where('nursery_settings.nursery_id', $nurseryId);
            })->select('varieties.*')
                ->addSelect('nursery_settings.is_active as nursery_is_active');

            if (($filters['nursery_status'] ?? null) === 'enabled') {
                $query->where(fn (Builder $varieties): Builder => $varieties
                    ->whereNull('nursery_settings.is_active')
                    ->orWhere('nursery_settings.is_active', true));
            } elseif (($filters['nursery_status'] ?? null) === 'disabled') {
                $query->where('nursery_settings.is_active', false);
            }
        } elseif (array_key_exists('is_active', $filters)) {
            $query->where('is_active', $filters['is_active']);
        }

        if (! empty($filters['fruit_type'])) {
            $query->whereRaw('LOWER(varieties.fruit_type) = LOWER(?)', [$filters['fruit_type']]);
        }

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);

            if ($search !== '') {
                $query->where(fn (Builder $varieties): Builder => $varieties
                    ->whereRaw('LOWER(varieties.name) LIKE LOWER(?)', ['%'.$search.'%'])
                    ->orWhereRaw('LOWER(varieties.fruit_type) LIKE LOWER(?)', ['%'.$search.'%']));
            }
        }

        return VarietyResource::collection($query->paginate($filters['per_page'] ?? 30));
    }

    public function store(StoreVarietyRequest $request): JsonResponse
    {
        $variety = Variety::create([
            'fruit_type' => $request->validated('fruit_type'),
            'name' => $request->validated('name'),
            'slug' => $request->validated('slug'),
            'created_by_user_id' => $request->user()->id,
            'is_active' => true,
        ]);

        return (new VarietyResource($variety))->response()->setStatusCode(201);
    }

    public function update(UpdateVarietyRequest $request, Variety $variety): VarietyResource
    {
        $variety->update($request->validated());

        return new VarietyResource($variety);
    }

    public function updateForManager(UpdateNurseryVarietyRequest $request, Variety $variety): JsonResponse
    {
        abort_unless($request->user()->nursery_id !== null, 403, 'Is manager account ke saath nursery link nahi hai.');

        $setting = NurseryVariety::query()->updateOrCreate(
            [
                'nursery_id' => $request->user()->nursery_id,
                'variety_id' => $variety->id,
            ],
            ['is_active' => $request->validated('is_active')],
        );

        return response()->json([
            'data' => [
                'variety_id' => $variety->id,
                'is_active' => $setting->is_active,
            ],
        ]);
    }
}
