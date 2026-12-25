<?php

namespace App\Models;

use App\Enums\TeamRole;
use App\Models\Concerns\HasPeriod;
use App\Models\Concerns\TracksUsers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone in a team, as its leader or a member.
 *
 * @property CarbonImmutable $started_on
 * @property CarbonImmutable|null $ended_on
 * @property string|null $end_reason
 */
class TeamMember extends Model
{
    use HasPeriod, TracksUsers;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['started_on' => 'immutable_date', 'ended_on' => 'immutable_date', 'role' => TeamRole::class];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
