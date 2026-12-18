<?php

namespace App\Models;

use App\Models\Concerns\BelongsToNursery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use BelongsToNursery, SoftDeletes;

    protected $fillable = [
        'nursery_id', 'user_id', 'name', 'phone', 'village_city', 'address', 'notes', 'aadhaar', 'aadhaar_hash',
    ];

    protected $hidden = ['aadhaar', 'aadhaar_hash'];

    public static function normalizePhone(string $phone): string
    {
        return preg_replace('/[\s()-]+/', '', trim($phone)) ?? trim($phone);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function maskedAadhaar(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->aadhaar);

        return $digits === '' ? null : 'XXXX-XXXX-'.substr($digits, -4);
    }

    protected function casts(): array
    {
        return ['aadhaar' => 'encrypted'];
    }
}
