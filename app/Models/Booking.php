<?php

namespace App\Models;

use App\Models\Concerns\BelongsToNursery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Booking extends Model
{
    use BelongsToNursery, SoftDeletes;

    protected $fillable = [
        'order_number',
        'nursery_id',
        'customer_id',
        'created_by_user_id',
        'booking_date',
        'requirement_notes',
        'expected_delivery_date',
        'delivered_at',
        'status',
        'source',
        'fulfillment_type',
        'delivery_fee',
        'subtotal',
        'discount_amount',
        'discount_type',
        'coupon_id',
        'coupon_code',
        'shipping_address',
        'guest_email',
        'payment_method',
        'payment_status',
        'gateway_order_id',
        'expires_at',
        'total',
    ];

    protected $attributes = [
        'status' => 'new',
        'source' => 'manual',
        'delivery_fee' => '0.00',
        'subtotal' => '0.00',
        'discount_amount' => '0.00',
        'payment_status' => 'unpaid',
    ];

    public static function generateOrderNumber(): string
    {
        return 'ORD-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BookingLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BookingPayment::class)->where('type', 'payment');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(BookingPayment::class)->where('type', 'refund');
    }

    public function returnRequests(): HasMany
    {
        return $this->hasMany(ReturnRequest::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'expected_delivery_date' => 'date',
            'delivered_at' => 'datetime',
            'expires_at' => 'datetime',
            'delivery_fee' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }
}
