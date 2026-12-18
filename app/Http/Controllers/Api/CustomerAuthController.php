<?php

namespace App\Http\Controllers\Api;

use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CustomerLoginRequest;
use App\Http\Requests\Auth\CustomerRegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\Customer;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use App\Services\PublicCartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CustomerAuthController extends Controller
{
    public function __construct(public PublicCartService $cartService) {}

    public function register(CustomerRegisterRequest $request): JsonResponse
    {
        $guestSessionToken = $this->cartService->currentSessionToken($request);
        $data = $request->validated();

        $user = User::query()->create([
            'nursery_id' => null,
            'name' => trim($data['name']),
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'password' => $data['password'],
            'role' => AccountRole::Customer,
            'is_active' => true,
        ]);

        // Link any prior walk-in/offline customer profiles that share this phone number.
        Customer::withoutGlobalScope(NurseryScope::class)
            ->whereNull('user_id')
            ->where('phone', $user->phone)
            ->update(['user_id' => $user->id]);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $this->cartService->mergeGuestCartsForUser($guestSessionToken, $user);

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function login(CustomerLoginRequest $request): UserResource
    {
        $guestSessionToken = $this->cartService->currentSessionToken($request);
        $login = $request->validated('login');
        $password = $request->validated('password');

        $query = User::query()->where('role', AccountRole::Customer);

        if (str_contains($login, '@')) {
            $query->where('email', mb_strtolower($login));
        } else {
            $query->where('phone', Customer::normalizePhone($login));
        }

        $user = $query->first();

        if (! $user instanceof User || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'login' => ['Invalid phone/email or password.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'login' => ['This account is currently inactive.'],
            ]);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $this->cartService->mergeGuestCartsForUser($guestSessionToken, $user);

        return new UserResource($user);
    }
}
