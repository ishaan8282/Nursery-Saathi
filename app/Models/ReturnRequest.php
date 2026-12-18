<?php

namespace App\Models;

use App\Models\Concerns\BelongsToNursery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ReturnRequest extends Model
{
    use BelongsToNursery;

    protected $fillable = [
        'return_number',
        'nursery_id',
        'booking_id',
        'customer_id',
        'requested_by_user_id',
        'processed_by_user_id',
        'status',
        'reason',
        'customer_notes',
        'manager_notes',
        'requested_refund_amount',
        'refunded_amount',
        'approved_at',
        'received_at',
        'refunded_at',
    ];

    protected $attributes = [
        'status' => 'requested',
        'requested_refund_amount' => '0.00',
        'refunded_amount' => '0.00',
    ];

    public static function generateReturnNumber(): string
    {
        return 'RET-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnRequestItem::class);
    }

    protected function casts(): array
    {
        return [
            'requested_refund_amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'approved_at' => 'datetime',
            'received_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }
}
