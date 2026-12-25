<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/** Fills created_by and updated_by. */
trait TracksUsers
{
    public static function bootTracksUsers(): void
    {
        // These return nothing on purpose: a listener that returns a value stops the ones after it.
        static::creating(function (self $model): void {
            $model->setAttribute('created_by', Auth::id());
        });
        static::updating(function (self $model): void {
            $model->setAttribute('updated_by', Auth::id());
        });
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
