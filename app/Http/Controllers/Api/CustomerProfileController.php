<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\UpdateCustomerPasswordRequest;
use App\Http\Requests\Customer\UpdateCustomerProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Nursery;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use App\Services\CheckoutDiscountService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerProfileController extends Controller
{
    public function __construct(public CheckoutDiscountService $discountService) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $bookingsQuery = Booking::withoutGlobalScope(NurseryScope::class)
            ->whereHas('customer', fn (Builder $customers): Builder => $customers
                ->withoutGlobalScope(NurseryScope::class)
                ->where('user_id', $user->id));

        $ordersCount = (clone $bookingsQuery)->count();
        $activeOrdersCount = (clone $bookingsQuery)->whereIn('status', ['new', 'confirmed'])->count();
        $deliveredOrdersCount = (clone $bookingsQuery)->where('status', 'delivered')->count();
        $totalSpent = (float) (clone $bookingsQuery)->where('status', '!=', 'cancelled')->sum('total');
        $nurseriesCount = Customer::withoutGlobalScope(NurseryScope::class)
            ->where('user_id', $user->id)
            ->count();
        $welcomeEligible = ! $this->discountService->hasPriorOnlineOrder($user);
        $nurseryOffers = Nursery::query()
            ->where('is_active', true)
            ->where('online_orders_enabled', true)
            ->orderBy('name')
            ->get()
            ->map(function (Nursery $nursery): ?array {
                $offers = $this->discountService->publicNurseryOffers($nursery);

                if (! $offers['welcome_discount']['enabled'] && $offers['coupons'] === []) {
                    return null;
                }

                return [
                    'nursery_name' => $nursery->name,
                    'nursery_slug' => $nursery->slug,
                    ...$offers,
                ];
            })
            ->filter()
            ->values();

        return response()->json([
            'data' => [
                'user' => (new UserResource($user))->resolve(),
                'stats' => [
                    'orders_count' => $ordersCount,
                    'active_orders_count' => $activeOrdersCount,
                    'delivered_orders_count' => $deliveredOrdersCount,
                    'total_spent' => number_format($totalSpent, 2, '.', ''),
                    'nurseries_count' => $nurseriesCount,
                ],
                'offers' => [
                    'welcome_eligible' => $welcomeEligible,
                    'nurseries' => $nurseryOffers,
                ],
            ],
        ]);
    }

    public function update(UpdateCustomerProfileRequest $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        $user->update([
            'name' => trim($data['name']),
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'village_city' => isset($data['village_city']) ? trim((string) $data['village_city']) ?: null : null,
            'default_address' => isset($data['default_address']) ? trim((string) $data['default_address']) ?: null : null,
        ]);

        // Keep linked nursery customer profiles' name/village/address synced when empty or matching user.
        Customer::withoutGlobalScope(NurseryScope::class)
            ->where('user_id', $user->id)
            ->get()
            ->each(function (Customer $profile) use ($user): void {
                $updates = ['name' => $user->name];

                if ($user->village_city !== null) {
                    $updates['village_city'] = $user->village_city;
                }

                if ($user->default_address !== null) {
                    $updates['address'] = $user->default_address;
                }

                $phoneConflict = Customer::withoutGlobalScope(NurseryScope::class)
                    ->where('nursery_id', $profile->nursery_id)
                    ->where('phone', $user->phone)
                    ->where('id', '!=', $profile->id)
                    ->exists();

                if (! $phoneConflict) {
                    $updates['phone'] = $user->phone;
                }

                $profile->update($updates);
            });

        return new UserResource($user->fresh());
    }

    public function updatePassword(UpdateCustomerPasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->update(['password' => $request->validated('password')]);

        return response()->json([
            'message' => 'Password updated successfully.',
        ]);
    }
}
