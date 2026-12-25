<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Models\Concerns\TracksUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Whether one member of the committee came to a meeting. */
class MeetingAttendance extends Model
{
    use TracksUsers;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => AttendanceStatus::class, 'explained_on' => 'immutable_date'];
    }

    /** @return BelongsTo<Meeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
