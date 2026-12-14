<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateVarietyRequest;
use App\Http\Requests\Catalog\ListVarietiesRequest;
use App\Http\Requests\Catalog\StoreVarietyRequest;
use App\Http\Resources\VarietyResource;
use App\Models\Variety;
use Illuminate\Database\Eloquent\Builder;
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
            $query->where('is_active', true);
        } elseif (array_key_exists('is_active', $filters)) {
            $query->where('is_active', $filters['is_active']);
        }

        if (! empty($filters['fruit_type'])) {
            $query->where('fruit_type', $filters['fruit_type']);
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(fn (Builder $builder) => $builder
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('fruit_type', 'like', '%'.$search.'%'));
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
}
