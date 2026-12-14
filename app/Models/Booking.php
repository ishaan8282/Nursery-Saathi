<?php

namespace App\Models;

use App\Models\Concerns\BelongsToNursery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Booking extends Model
{
    use BelongsToNursery, SoftDeletes;

    protected $fillable = [
        'nursery_id', 'customer_id', 'created_by_user_id', 'booking_date', 'requirement_notes',
        'expected_delivery_date', 'delivered_at', 'status', 'total',
    ];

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
        return $this->hasMany(BookingPayment::class);
    }

    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'expected_delivery_date' => 'date',
            'delivered_at' => 'datetime',
            'total' => 'decimal:2',
        ];
    }
}
