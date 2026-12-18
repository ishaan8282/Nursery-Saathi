<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Coupon;
use App\Models\Nursery;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class CheckoutDiscountService
{
    public function hasPriorOnlineOrder(?User $user): bool
    {
        if (! $user instanceof User || ! $user->isCustomer()) {
            return false;
        }

        return Booking::withoutGlobalScope(NurseryScope::class)
            ->where('source', 'online')
            ->where('status', '!=', 'cancelled')
            ->whereHas('customer', fn (Builder $customers): Builder => $customers
                ->withoutGlobalScope(NurseryScope::class)
                ->where('user_id', $user->id))
            ->exists();
    }

    /**
     * @return array{
     *     welcome_discount: array{enabled: bool, percent: string, max_amount: ?string, min_order: string, label: ?string},
     *     coupons: list<array{code: string, title: ?string, label: string, min_order_amount: string, expires_at: ?string}>
     * }
     */
    public function publicNurseryOffers(Nursery $nursery): array
    {
        $welcomeEnabled = $nursery->welcome_discount_enabled && (float) $nursery->welcome_discount_percent > 0;
        $percentText = rtrim(rtrim(number_format((float) $nursery->welcome_discount_percent, 2, '.', ''), '0'), '.');
        $welcomeLabel = null;

        if ($welcomeEnabled) {
            $welcomeLabel = "{$percentText}% off on 1st order";

            if ($nursery->welcome_discount_max_amount !== null) {
                $cap = number_format((float) $nursery->welcome_discount_max_amount, 0);
                $welcomeLabel .= " (up to ₹{$cap})";
            }
        }

        $now = now();

        $coupons = Coupon::withoutGlobalScope(NurseryScope::class)
            ->where('nursery_id', $nursery->id)
            ->where('is_active', true)
            ->where(fn (Builder $q): Builder => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q): Builder => $q->whereNull('expires_at')->orWhere('expires_at', '>=', $now))
            ->where(fn (Builder $q): Builder => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (Coupon $coupon): array => [
                'code' => $coupon->code,
                'title' => $coupon->title,
                'label' => $coupon->describeOffer(),
                'min_order_amount' => number_format((float) $coupon->min_order_amount, 2, '.', ''),
                'expires_at' => $coupon->expires_at?->toISOString(),
            ])
            ->values()
            ->all();

        return [
            'welcome_discount' => [
                'enabled' => $welcomeEnabled,
                'percent' => number_format((float) $nursery->welcome_discount_percent, 2, '.', ''),
                'max_amount' => $nursery->welcome_discount_max_amount !== null
                    ? number_format((float) $nursery->welcome_discount_max_amount, 2, '.', '')
                    : null,
                'min_order' => number_format((float) $nursery->welcome_discount_min_order, 2, '.', ''),
                'label' => $welcomeLabel,
            ],
            'coupons' => $coupons,
        ];
    }

    /**
     * @return array{
     *     discount_cents: int,
     *     discount_type: ?string,
     *     discount_label: ?string,
     *     coupon: ?Coupon,
     *     coupon_error: ?string,
     *     welcome_eligible: bool,
     *     welcome_discount_cents: int
     * }
     */
    public function resolveDiscount(
        Nursery $nursery,
        int $subtotalCents,
        ?User $user,
        ?string $couponCode = null,
        bool $assumeNewAccount = false,
        bool $lockCoupon = false,
    ): array {
        $isCustomerAccount = $user instanceof User && $user->isCustomer();
        $canUseAccountOffers = $isCustomerAccount || $assumeNewAccount;

        $welcomeEligible = false;
        $welcomeDiscountCents = 0;

        if ($canUseAccountOffers && $nursery->welcome_discount_enabled && (float) $nursery->welcome_discount_percent > 0) {
            $minOrderCents = (int) round((float) $nursery->welcome_discount_min_order * 100);
            $hasPriorOrder = $isCustomerAccount && $this->hasPriorOnlineOrder($user);

            if (! $hasPriorOrder && $subtotalCents >= $minOrderCents && $subtotalCents > 0) {
                $welcomeEligible = true;
                $welcomeDiscountCents = $this->calculateCappedPercentage(
                    $subtotalCents,
                    (float) $nursery->welcome_discount_percent,
                    $nursery->welcome_discount_max_amount,
                );
            }
        }

        $normalizedCode = $couponCode !== null ? Coupon::normalizeCode($couponCode) : '';

        if ($normalizedCode !== '') {
            if (! $canUseAccountOffers) {
                return [
                    'discount_cents' => 0,
                    'discount_type' => null,
                    'discount_label' => null,
                    'coupon' => null,
                    'coupon_error' => 'Coupon apply karne ke liye Sign In karein ya "Account bhi banayein" select karein.',
                    'welcome_eligible' => false,
                    'welcome_discount_cents' => 0,
                ];
            }

            $couponQuery = Coupon::withoutGlobalScope(NurseryScope::class)
                ->where('nursery_id', $nursery->id)
                ->where('code', $normalizedCode);

            if ($lockCoupon) {
                $couponQuery->lockForUpdate();
            }

            /** @var Coupon|null $coupon */
            $coupon = $couponQuery->first();

            $couponError = $this->validateCoupon($coupon, $subtotalCents, $isCustomerAccount ? $user : null);

            if ($couponError !== null) {
                return [
                    'discount_cents' => $welcomeDiscountCents,
                    'discount_type' => $welcomeDiscountCents > 0 ? 'welcome' : null,
                    'discount_label' => $welcomeDiscountCents > 0 ? $this->welcomeLabel($nursery) : null,
                    'coupon' => null,
                    'coupon_error' => $couponError,
                    'welcome_eligible' => $welcomeEligible,
                    'welcome_discount_cents' => $welcomeDiscountCents,
                ];
            }

            /** @var Coupon $coupon */
            $couponDiscountCents = $coupon->discount_type === 'fixed'
                ? min($subtotalCents, (int) round((float) $coupon->discount_value * 100))
                : $this->calculateCappedPercentage($subtotalCents, (float) $coupon->discount_value, $coupon->max_discount_amount);

            return [
                'discount_cents' => $couponDiscountCents,
                'discount_type' => $couponDiscountCents > 0 ? 'coupon' : null,
                'discount_label' => $couponDiscountCents > 0 ? "Coupon {$coupon->code} ({$coupon->describeOffer()})" : null,
                'coupon' => $coupon,
                'coupon_error' => null,
                'welcome_eligible' => $welcomeEligible,
                'welcome_discount_cents' => $welcomeDiscountCents,
            ];
        }

        if ($welcomeDiscountCents > 0) {
            return [
                'discount_cents' => $welcomeDiscountCents,
                'discount_type' => 'welcome',
                'discount_label' => $this->welcomeLabel($nursery),
                'coupon' => null,
                'coupon_error' => null,
                'welcome_eligible' => true,
                'welcome_discount_cents' => $welcomeDiscountCents,
            ];
        }

        return [
            'discount_cents' => 0,
            'discount_type' => null,
            'discount_label' => null,
            'coupon' => null,
            'coupon_error' => null,
            'welcome_eligible' => $welcomeEligible,
            'welcome_discount_cents' => $welcomeDiscountCents,
        ];
    }

    public function releaseBookingCoupon(Booking $booking): void
    {
        if ($booking->coupon_id === null) {
            return;
        }

        Coupon::withoutGlobalScope(NurseryScope::class)
            ->whereKey($booking->coupon_id)
            ->where('used_count', '>', 0)
            ->decrement('used_count');
    }

    private function validateCoupon(?Coupon $coupon, int $subtotalCents, ?User $user): ?string
    {
        if (! $coupon instanceof Coupon || ! $coupon->is_active) {
            return 'Yeh coupon code invalid ya abhi band hai.';
        }

        $now = now();

        if ($coupon->starts_at !== null && $coupon->starts_at->isAfter($now)) {
            return 'Yeh coupon abhi shuru nahi hua hai.';
        }

        if ($coupon->expires_at !== null && $coupon->expires_at->isBefore($now)) {
            return 'Yeh coupon expire ho chuka hai.';
        }

        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            return 'Is coupon ki total usage limit poori ho chuki hai.';
        }

        $minOrderCents = (int) round((float) $coupon->min_order_amount * 100);

        if ($subtotalCents < $minOrderCents) {
            $minFormatted = number_format($minOrderCents / 100, 0);

            return "Is coupon ke liye minimum ₹{$minFormatted} ka order zaroori hai.";
        }

        if ($user instanceof User && $coupon->per_user_limit !== null) {
            $usedByUser = Booking::withoutGlobalScope(NurseryScope::class)
                ->where('coupon_id', $coupon->id)
                ->where('status', '!=', 'cancelled')
                ->whereHas('customer', fn (Builder $customers): Builder => $customers
                    ->withoutGlobalScope(NurseryScope::class)
                    ->where('user_id', $user->id))
                ->count();

            if ($usedByUser >= $coupon->per_user_limit) {
                return 'Aap is coupon ka maximum limit pehle hi use kar chuke hain.';
            }
        }

        return null;
    }

    private function calculateCappedPercentage(int $subtotalCents, float $percent, ?string $maxAmount): int
    {
        if ($subtotalCents <= 0 || $percent <= 0) {
            return 0;
        }

        $discountCents = (int) round($subtotalCents * ($percent / 100));

        if ($maxAmount !== null) {
            $capCents = (int) round((float) $maxAmount * 100);
            $discountCents = min($discountCents, $capCents);
        }

        return max(0, min($subtotalCents, $discountCents));
    }

    private function welcomeLabel(Nursery $nursery): string
    {
        $percentText = rtrim(rtrim(number_format((float) $nursery->welcome_discount_percent, 2, '.', ''), '0'), '.');

        return "Welcome {$percentText}% Off";
    }
}
