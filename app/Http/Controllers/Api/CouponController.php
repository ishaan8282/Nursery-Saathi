<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Coupons\SaveCouponRequest;
use App\Models\Coupon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $coupons = Coupon::query()
            ->orderByDesc('id')
            ->get()
            ->map(fn (Coupon $coupon): array => $this->serialize($coupon))
            ->values();

        return response()->json([
            'data' => $coupons,
        ]);
    }

    public function store(SaveCouponRequest $request): JsonResponse
    {
        $data = $request->validated();

        $coupon = Coupon::create([
            'nursery_id' => $request->user()->nursery_id,
            'code' => $data['code'],
            'title' => isset($data['title']) ? trim((string) $data['title']) ?: null : null,
            'discount_type' => $data['discount_type'],
            'discount_value' => number_format((float) $data['discount_value'], 2, '.', ''),
            'max_discount_amount' => isset($data['max_discount_amount']) && $data['discount_type'] === 'percent'
                ? number_format((float) $data['max_discount_amount'], 2, '.', '')
                : null,
            'min_order_amount' => number_format((float) ($data['min_order_amount'] ?? 0), 2, '.', ''),
            'usage_limit' => $data['usage_limit'] ?? null,
            'per_user_limit' => $data['per_user_limit'] ?? null,
            'starts_at' => $data['starts_at'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        return response()->json([
            'data' => $this->serialize($coupon),
        ], 201);
    }

    public function update(SaveCouponRequest $request, Coupon $coupon): JsonResponse
    {
        $data = $request->validated();

        $coupon->update([
            'code' => $data['code'],
            'title' => isset($data['title']) ? trim((string) $data['title']) ?: null : null,
            'discount_type' => $data['discount_type'],
            'discount_value' => number_format((float) $data['discount_value'], 2, '.', ''),
            'max_discount_amount' => isset($data['max_discount_amount']) && $data['discount_type'] === 'percent'
                ? number_format((float) $data['max_discount_amount'], 2, '.', '')
                : null,
            'min_order_amount' => number_format((float) ($data['min_order_amount'] ?? 0), 2, '.', ''),
            'usage_limit' => $data['usage_limit'] ?? null,
            'per_user_limit' => $data['per_user_limit'] ?? null,
            'starts_at' => $data['starts_at'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? $coupon->is_active),
        ]);

        return response()->json([
            'data' => $this->serialize($coupon->fresh()),
        ]);
    }

    public function destroy(Coupon $coupon): JsonResponse
    {
        $coupon->delete();

        return response()->json(status: 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Coupon $coupon): array
    {
        return [
            'id' => $coupon->id,
            'code' => $coupon->code,
            'title' => $coupon->title,
            'discount_type' => $coupon->discount_type,
            'discount_value' => number_format((float) $coupon->discount_value, 2, '.', ''),
            'max_discount_amount' => $coupon->max_discount_amount !== null
                ? number_format((float) $coupon->max_discount_amount, 2, '.', '')
                : null,
            'min_order_amount' => number_format((float) $coupon->min_order_amount, 2, '.', ''),
            'usage_limit' => $coupon->usage_limit,
            'per_user_limit' => $coupon->per_user_limit,
            'used_count' => $coupon->used_count,
            'starts_at' => $coupon->starts_at?->toDateString(),
            'expires_at' => $coupon->expires_at?->toDateString(),
            'is_active' => $coupon->is_active,
            'offer_label' => $coupon->describeOffer(),
        ];
    }
}
