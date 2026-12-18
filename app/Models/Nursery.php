<?php

namespace App\Models;

use Database\Factories\NurseryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Nursery extends Model
{
    /** @use HasFactory<NurseryFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'phone',
        'address',
        'is_active',
        'online_orders_enabled',
        'cod_enabled',
        'pickup_enabled',
        'delivery_enabled',
        'delivery_fee',
        'razorpay_enabled',
        'razorpay_key_id',
        'razorpay_key_secret',
        'razorpay_webhook_secret',
        'welcome_discount_enabled',
        'welcome_discount_percent',
        'welcome_discount_max_amount',
        'welcome_discount_min_order',
    ];

    protected $hidden = [
        'razorpay_key_secret',
        'razorpay_webhook_secret',
        'welcome_discount_enabled',
        'welcome_discount_percent',
        'welcome_discount_max_amount',
        'welcome_discount_min_order',
    ];

    protected $attributes = [
        'is_active' => true,
        'online_orders_enabled' => true,
        'cod_enabled' => true,
        'pickup_enabled' => true,
        'delivery_enabled' => true,
        'delivery_fee' => '0.00',
        'razorpay_enabled' => false,
        'welcome_discount_enabled' => false,
        'welcome_discount_percent' => '10.00',
        'welcome_discount_max_amount' => '200.00',
        'welcome_discount_min_order' => '0.00',
    ];

    public function managers(): HasMany
    {
        return $this->hasMany(User::class)->where('role', 'manager');
    }

    public function varietySettings(): HasMany
    {
        return $this->hasMany(NurseryVariety::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    public function coupons(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    /**
     * @return list<string>
     */
    public function availableFulfillmentTypes(): array
    {
        $types = [];

        if ($this->pickup_enabled) {
            $types[] = 'pickup';
        }

        if ($this->delivery_enabled) {
            $types[] = 'delivery';
        }

        return $types;
    }

    /**
     * @return list<string>
     */
    public function availablePaymentMethods(): array
    {
        $methods = [];

        if ($this->cod_enabled) {
            $methods[] = 'cod';
        }

        if ($this->razorpay_enabled && $this->razorpay_key_id !== null && $this->razorpay_key_secret !== null) {
            $methods[] = 'razorpay';
        }

        return $methods;
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'online_orders_enabled' => 'boolean',
            'cod_enabled' => 'boolean',
            'pickup_enabled' => 'boolean',
            'delivery_enabled' => 'boolean',
            'delivery_fee' => 'decimal:2',
            'razorpay_enabled' => 'boolean',
            'razorpay_key_secret' => 'encrypted',
            'razorpay_webhook_secret' => 'encrypted',
            'welcome_discount_enabled' => 'boolean',
            'welcome_discount_percent' => 'decimal:2',
            'welcome_discount_max_amount' => 'decimal:2',
            'welcome_discount_min_order' => 'decimal:2',
        ];
    }
}
