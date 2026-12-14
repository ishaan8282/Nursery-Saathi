<?php

namespace App\Models;

use App\Models\Concerns\BelongsToNursery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingLine extends Model
{
    use BelongsToNursery;

    protected $fillable = [
        'nursery_id', 'booking_id', 'nursery_item_id', 'item_description', 'quantity', 'rate', 'line_total',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(NurseryItem::class, 'nursery_item_id')->withTrashed();
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'rate' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }
}
