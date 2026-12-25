<?php

namespace App\Models;

use App\Enums\ImportRowStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of an uploaded file, kept until the batch is discarded.
 *
 * @property list<string> $raw
 * @property array<string, string|null>|null $cleaned
 * @property array<string, string>|null $errors
 */
class ImportRow extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'raw' => 'encrypted:array', 'cleaned' => 'encrypted:array', 'errors' => 'array',
            'status' => ImportRowStatus::class, 'is_confirmed' => 'boolean',
        ];
    }
}
