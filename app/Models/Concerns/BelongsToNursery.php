<?php

namespace App\Models\Concerns;

use App\Models\Nursery;
use App\Models\Scopes\NurseryScope;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait BelongsToNursery
{
    protected static function bootBelongsToNursery(): void
    {
        static::addGlobalScope(new NurseryScope);

        static::creating(function (Model $model): void {
            $user = Auth::user();

            if ($user instanceof User && $user->isManager()) {
                $nurseryId = $model->getAttribute('nursery_id');

                if ($nurseryId !== null && (int) $nurseryId !== $user->nursery_id) {
                    throw new AuthorizationException;
                }

                $model->setAttribute('nursery_id', $user->nursery_id);
            }
        });
    }

    public function nursery(): BelongsTo
    {
        return $this->belongsTo(Nursery::class);
    }
}
