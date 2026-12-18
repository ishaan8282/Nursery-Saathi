<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\AccountRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Http\Resources\NurseryResource;
use App\Models\Booking;
use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function index(): JsonResponse
    {
        $nurseriesTotal = Nursery::query()->count();
        $nurseriesActive = Nursery::query()->where('is_active', true)->count();

        $roleCounts = User::query()
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        $bookingsQuery = Booking::withoutGlobalScope(NurseryScope::class);
        $bookingsTotal = (clone $bookingsQuery)->count();
        $onlineOrdersTotal = (clone $bookingsQuery)->where('source', 'online')->count();
        $deliveredRevenue = (float) (clone $bookingsQuery)->where('status', 'delivered')->sum('total');
        $onlineOrdersValue = (float) (clone $bookingsQuery)
            ->where('source', 'online')
            ->where('status', '!=', 'cancelled')
            ->sum('total');

        $activeItemsTotal = NurseryItem::withoutGlobalScope(NurseryScope::class)
            ->where('is_active', true)
            ->count();

        $recentOnlineOrders = Booking::withoutGlobalScope(NurseryScope::class)
            ->with([
                'nursery:id,name,slug,phone',
                'customer' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)->select(['id', 'name', 'phone']),
                'lines' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)->select(['id', 'booking_id', 'item_description', 'quantity', 'rate', 'line_total']),
            ])
            ->withSum(['payments' => fn ($query) => $query->withoutGlobalScope(NurseryScope::class)], 'amount')
            ->where('source', 'online')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $recentNurseries = Nursery::query()
            ->withCount('managers')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return response()->json([
            'data' => [
                'summary' => [
                    'nurseries_total' => $nurseriesTotal,
                    'nurseries_active' => $nurseriesActive,
                    'nurseries_paused' => max(0, $nurseriesTotal - $nurseriesActive),
                    'customers_total' => (int) ($roleCounts[AccountRole::Customer->value] ?? 0),
                    'managers_total' => (int) ($roleCounts[AccountRole::Manager->value] ?? 0),
                    'super_admins_total' => (int) ($roleCounts[AccountRole::SuperAdmin->value] ?? 0),
                    'bookings_total' => $bookingsTotal,
                    'online_orders_total' => $onlineOrdersTotal,
                    'delivered_revenue' => number_format($deliveredRevenue, 2, '.', ''),
                    'online_orders_value' => number_format($onlineOrdersValue, 2, '.', ''),
                    'active_items_total' => $activeItemsTotal,
                ],
                'recent_online_orders' => BookingResource::collection($recentOnlineOrders)->resolve(),
                'recent_nurseries' => NurseryResource::collection($recentNurseries)->resolve(),
            ],
        ]);
    }
}
