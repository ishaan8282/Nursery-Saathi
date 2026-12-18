<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\UserResource;
use App\Models\Booking;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $role = $request->string('role')->trim()->toString();
        $search = $request->string('search')->trim()->toString();
        $status = $request->string('is_active')->trim()->toString();
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $query = User::query()
            ->with('nursery:id,name,slug')
            ->withCount('customerProfiles')
            ->orderByDesc('id');

        if (in_array($role, [AccountRole::SuperAdmin->value, AccountRole::Manager->value, AccountRole::Customer->value], true)) {
            $query->where('role', $role);
        }

        if ($status === 'true' || $status === '1') {
            $query->where('is_active', true);
        } elseif ($status === 'false' || $status === '0') {
            $query->where('is_active', false);
        }

        if ($search !== '') {
            $query->where(function (Builder $users) use ($search): void {
                $users->whereRaw('LOWER(name) LIKE LOWER(?)', ['%'.$search.'%'])
                    ->orWhereRaw('LOWER(email) LIKE LOWER(?)', ['%'.$search.'%'])
                    ->orWhere('phone', 'like', '%'.$search.'%');
            });
        }

        return UserResource::collection($query->paginate($perPage));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->create([
            'nursery_id' => $data['nursery_id'] ?? null,
            'name' => trim($data['name']),
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'role' => $data['role'],
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        return (new UserResource($user->load('nursery:id,name,slug')->loadCount('customerProfiles')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(User $user): JsonResponse
    {
        $user->load('nursery:id,name,slug')->loadCount('customerProfiles');

        $orders = [];

        if ($user->isCustomer()) {
            $bookings = Booking::withoutGlobalScope(NurseryScope::class)
                ->with([
                    'nursery:id,name,slug,phone',
                    'lines' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)->select(['id', 'booking_id', 'item_description', 'quantity', 'rate', 'line_total']),
                ])
                ->withSum(['payments' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)], 'amount')
                ->whereHas('customer', fn (Builder $customers): Builder => $customers
                    ->withoutGlobalScope(NurseryScope::class)
                    ->where('user_id', $user->id))
                ->orderByDesc('booking_date')
                ->orderByDesc('id')
                ->limit(15)
                ->get();

            $orders = BookingResource::collection($bookings)->resolve();
        }

        return response()->json([
            'data' => [
                'user' => (new UserResource($user))->resolve(),
                'orders' => $orders,
            ],
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $data = $request->validated();

        if ($user->id === $request->user()->id && ! (bool) $data['is_active']) {
            throw ValidationException::withMessages([
                'is_active' => 'Aap apna khud ka Super Admin account suspend nahi kar sakte.',
            ]);
        }

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        unset($data['password_confirmation']);
        $user->update($data);

        return new UserResource($user->fresh()->load('nursery:id,name,slug')->loadCount('customerProfiles'));
    }
}
