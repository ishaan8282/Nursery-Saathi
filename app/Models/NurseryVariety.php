<?php

namespace App\Models;

use App\Models\Concerns\BelongsToNursery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NurseryVariety extends Model
{
    use BelongsToNursery;

    protected $fillable = ['nursery_id', 'variety_id', 'is_active'];

    public function variety(): BelongsTo
    {
        return $this->belongsTo(Variety::class);
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
