<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * One line under the bell of one user. App\Services\Notices makes them and finds the words' details when they are read.
 *
 * @property array{log?: int, count?: int}|null $data
 * @property CarbonInterface|null $seen_at The bell was opened since
 * @property CarbonInterface|null $read_at It was opened itself, or somebody dealt with it
 * @property CarbonInterface $created_at
 */
class Notice extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['data' => 'array', 'seen_at' => 'datetime', 'read_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('read_at', '<', now()->subDays(90))->orWhere('created_at', '<', now()->subYear());
    }
}
