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

    protected $fillable = ['name', 'slug', 'phone', 'address', 'is_active'];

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

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
