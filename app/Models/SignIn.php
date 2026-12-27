<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time that someone signed in, and the device they used. App\Services\SignIns writes it.
 *
 * @property CarbonInterface $created_at
 * @property CarbonInterface $last_seen_at
 * @property CarbonInterface|null $ended_at
 */
class SignIn extends Model
{
    public const UPDATED_AT = null;

    /** Someone who opened a page this many minutes ago is taken to be still working. */
    private const NEAR = 5;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_remembered' => 'boolean', 'created_at' => 'datetime', 'last_seen_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return 'signed_out'|'working'|'away' */
    public function state(): string
    {
        return match (true) {
            $this->ended_at !== null => 'signed_out',
            $this->last_seen_at->greaterThan(now()->subMinutes(self::NEAR)) => 'working',
            default => 'away',
        };
    }
}
