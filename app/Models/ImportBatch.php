<?php

namespace App\Models;

use App\Enums\ImportStatus;
use App\Models\Concerns\TracksUsers;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One uploaded file of old records.
 *
 * @property list<string> $headers
 * @property array<string, int>|null $mapping
 * @property array<string, string|null>|null $defaults
 * @property CarbonInterface|null $created_at
 */
class ImportBatch extends Model
{
    use TracksUsers;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['headers' => 'array', 'mapping' => 'array', 'defaults' => 'array', 'status' => ImportStatus::class, 'accepted_at' => 'datetime'];
    }

    /** @return HasMany<ImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class);
    }
}
