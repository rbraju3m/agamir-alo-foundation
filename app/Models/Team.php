<?php

namespace App\Models;

use App\Enums\TeamStatus;
use App\Models\Concerns\LogsChanges;
use App\Models\Concerns\TracksUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A working team. Change who is in it only through App\Services\Teams. */
class Team extends Model
{
    use LogsChanges, TracksUsers;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['formed_on' => 'immutable_date', 'status' => TeamStatus::class, 'size' => 'integer'];
    }

    /** @return HasMany<TeamMember, $this> */
    public function places(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }

    public function auditModule(): string
    {
        return 'teams';
    }

    public function auditLabel(): string
    {
        return $this->name_bn;
    }
}
