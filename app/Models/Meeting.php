<?php

namespace App\Models;

use App\Enums\MeetingStatus;
use App\Models\Concerns\TracksUsers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A meeting of a committee. Change it only through App\Services\Meetings, which also logs.
 *
 * @property CarbonImmutable $held_on
 */
class Meeting extends Model
{
    use TracksUsers;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['held_on' => 'immutable_date', 'status' => MeetingStatus::class];
    }

    /** @return BelongsTo<Committee, $this> */
    public function committee(): BelongsTo
    {
        return $this->belongsTo(Committee::class);
    }

    /** @return HasMany<MeetingAttendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(MeetingAttendance::class);
    }

    public function auditLabel(): string
    {
        return "{$this->title} ({$this->held_on->format('d/m/Y')})";
    }
}
