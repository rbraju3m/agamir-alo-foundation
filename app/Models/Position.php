<?php

namespace App\Models;

use App\Models\Concerns\LogsChanges;
use App\Models\Concerns\TracksUsers;
use Illuminate\Database\Eloquent\Model;

/** A committee position, such as President. */
class Position extends Model
{
    use LogsChanges, TracksUsers;

    protected $guarded = [];

    /** @var array<string, mixed> */
    protected $attributes = ['is_exclusive' => false, 'can_combine' => false, 'is_active' => true, 'sort_order' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_exclusive' => 'boolean', 'can_combine' => 'boolean', 'is_active' => 'boolean'];
    }

    public function isUsed(): bool
    {
        return CommitteeMember::query()->where('position_id', $this->id)->exists();
    }

    public function auditModule(): string
    {
        return 'setup';
    }

    public function auditLabel(): string
    {
        return $this->name_bn;
    }
}
