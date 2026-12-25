<?php

namespace App\Models;

use App\Models\Concerns\IsChoice;
use Illuminate\Database\Eloquent\Model;

/** Eid, medical help, relief and so on. */
class ActivityType extends Model
{
    use IsChoice;

    protected $guarded = [];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'sort_order' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function isUsed(): bool
    {
        return Activity::query()->where('activity_type_id', $this->id)->exists();
    }

    public function auditModule(): string
    {
        return 'setup';
    }
}
