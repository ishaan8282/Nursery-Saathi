<?php

namespace App\Models;

use Database\Factories\VarietyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Variety extends Model
{
    /** @use HasFactory<VarietyFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['fruit_type', 'name', 'slug', 'created_by_user_id', 'is_active'];

    public function items(): HasMany
    {
        return $this->hasMany(NurseryItem::class);
    }

    public function nurserySettings(): HasMany
    {
        return $this->hasMany(NurseryVariety::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
