<?php

namespace App\Models;

use App\Models\Concerns\BelongsToNursery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingPayment extends Model
{
    use BelongsToNursery;

    protected $fillable = [
        'nursery_id',
        'booking_id',
        'received_by_user_id',
        'type',
        'status',
        'amount',
        'paid_at',
        'method',
        'gateway',
        'gateway_order_id',
        'gateway_payment_id',
        'gateway_refund_id',
        'reference',
        'notes',
        'gateway_payload',
    ];

    protected $attributes = [
        'type' => 'payment',
        'status' => 'captured',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'date',
            'gateway_payload' => 'array',
        ];
    }
}
