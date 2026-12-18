<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnRequestItem extends Model
{
    protected $fillable = [
        'return_request_id',
        'booking_line_id',
        'quantity',
        'restocked_qty',
        'damaged_qty',
        'line_refund_amount',
    ];

    protected $attributes = [
        'restocked_qty' => 0,
        'damaged_qty' => 0,
        'line_refund_amount' => '0.00',
    ];

    public function returnRequest(): BelongsTo
    {
        return $this->belongsTo(ReturnRequest::class);
    }

    public function bookingLine(): BelongsTo
    {
        return $this->belongsTo(BookingLine::class);
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'restocked_qty' => 'integer',
            'damaged_qty' => 'integer',
            'line_refund_amount' => 'decimal:2',
        ];
    }
}
