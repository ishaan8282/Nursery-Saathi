<?php

namespace App\Models;

use App\Models\Concerns\BelongsToNursery;
use Database\Factories\NurseryItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class NurseryItem extends Model
{
    /** @use HasFactory<NurseryItemFactory> */
    use BelongsToNursery, HasFactory, SoftDeletes;

    protected $fillable = [
        'nursery_id',
        'variety_id',
        'type',
        'age_from',
        'age_to',
        'variant_key',
        'price',
        'stock',
        'reserved_stock',
        'pieces_per_bundle',
        'available_months',
        'image_path',
        'image_public_id',
        'image_url',
        'is_active',
    ];

    public static function variantKeyFor(string $type, ?int $ageFrom, ?int $ageTo): string
    {
        if ($type === 'budwood') {
            return 'budwood';
        }

        $ageFrom ??= 0;
        $ageTo ??= $ageFrom;

        return "plant-{$ageFrom}-{$ageTo}";
    }

    public function variety(): BelongsTo
    {
        return $this->belongsTo(Variety::class);
    }

    protected static function booted(): void
    {
        static::saving(function (NurseryItem $item): void {
            if ($item->type === 'plant' && $item->age_to === null) {
                $item->age_to = $item->age_from;
            }

            if ($item->type === 'budwood') {
                $item->age_from = null;
                $item->age_to = null;
            }

            $item->variant_key = self::variantKeyFor(
                $item->type,
                $item->age_from,
                $item->age_to,
            );
        });
    }

    protected function casts(): array
    {
        return [
            'age_from' => 'integer',
            'age_to' => 'integer',
            'price' => 'decimal:2',
            'stock' => 'integer',
            'reserved_stock' => 'integer',
            'pieces_per_bundle' => 'integer',
            'available_months' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
