<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Read and written through App\Services\Settings. */
class Setting extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
