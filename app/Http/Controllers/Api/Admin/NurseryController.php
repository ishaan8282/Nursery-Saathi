<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListNurseriesRequest;
use App\Http\Requests\Admin\StoreNurseryRequest;
use App\Http\Requests\Admin\UpdateNurseryRequest;
use App\Http\Resources\NurseryResource;
use App\Models\Nursery;
use Illuminate\Http\JsonResponse;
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
        return new NurseryResource($nursery->loadCount('managers'));
    }

    public function destroy(Nursery $nursery): Response
    {
        $nursery->update(['is_active' => false]);
        $nursery->delete();

        return response()->noContent();
    }
}
