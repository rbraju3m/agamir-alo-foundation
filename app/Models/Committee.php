<?php

namespace App\Models;

use App\Enums\CommitteeStatus;
use App\Enums\CommitteeType;
use App\Models\Concerns\LogsChanges;
use App\Models\Concerns\TracksUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One term of office holders. Change it only through App\Services\Committees. */
class Committee extends Model
{
    use LogsChanges, TracksUsers;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date',
            'type' => CommitteeType::class, 'status' => CommitteeStatus::class,
        ];
    }

    /** @return HasMany<CommitteeMember, $this> */
    public function places(): HasMany
    {
        return $this->hasMany(CommitteeMember::class);
    }

    /** @return HasMany<Meeting, $this> */
    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class);
    }

    public function auditModule(): string
    {
        return 'committees';
    }

    public function auditLabel(): string
    {
        return $this->name_bn;
    }
}
