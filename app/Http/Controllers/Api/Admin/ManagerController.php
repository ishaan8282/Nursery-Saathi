<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreManagerRequest;
use App\Http\Requests\Admin\UpdateManagerRequest;
use App\Http\Resources\UserResource;
use App\Models\Nursery;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ManagerController extends Controller
{
    public function index(Request $request, Nursery $nursery): AnonymousResourceCollection
    {
        $perPage = min(max($request->integer('per_page', 100), 1), 100);

        return UserResource::collection($nursery->managers()->orderBy('name')->orderBy('id')->paginate($perPage));
    }

    public function store(StoreManagerRequest $request, Nursery $nursery): JsonResponse
    {
        $manager = $nursery->managers()->create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => $request->validated('password'),
            'role' => AccountRole::Manager,
            'is_active' => true,
        ]);

        return (new UserResource($manager))->response()->setStatusCode(201);
    }

    public function update(UpdateManagerRequest $request, Nursery $nursery, User $manager): UserResource
    {
        $manager = $nursery->managers()->whereKey($manager->getKey())->firstOrFail();
        $data = $request->validated();

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        unset($data['password_confirmation']);
        $manager->update($data);

        return new UserResource($manager->refresh());
    }

    public function destroy(Nursery $nursery, User $manager): Response
    {
        abort_unless($manager->isManager() && $manager->nursery_id === $nursery->id, 404);

        $manager->update(['is_active' => false]);
        $manager->delete();

        return response()->noContent();
    }
}
