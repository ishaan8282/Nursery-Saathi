<?php

namespace App\Models;

use App\Models\Concerns\BelongsToNursery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    use BelongsToNursery;

    protected $fillable = [
        'nursery_id',
        'code',
        'title',
        'discount_type',
        'discount_value',
        'max_discount_amount',
        'min_order_amount',
        'usage_limit',
        'per_user_limit',
        'used_count',
        'starts_at',
        'expires_at',
        'is_active',
    ];

    protected $attributes = [
        'discount_type' => 'percent',
        'min_order_amount' => '0.00',
        'per_user_limit' => 1,
        'used_count' => 0,
        'is_active' => true,
    ];

    public static function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function describeOffer(): string
    {
        if ($this->discount_type === 'fixed') {
            $amount = number_format((float) $this->discount_value, 0);

            return "₹{$amount} off";
        }

        $percent = rtrim(rtrim(number_format((float) $this->discount_value, 2, '.', ''), '0'), '.');
        $text = "{$percent}% off";

        if ($this->max_discount_amount !== null) {
            $cap = number_format((float) $this->max_discount_amount, 0);
            $text .= " (up to ₹{$cap})";
        }

        return $text;
    }

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'usage_limit' => 'integer',
            'per_user_limit' => 'integer',
            'used_count' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }
}
