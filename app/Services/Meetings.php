<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\CommitteeStatus;
use App\Enums\MeetingStatus;
use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\Member;
use App\Support\Refuse;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Meetings of committees and who came (rules C9 to C11). */
class Meetings
{
    /** @param  array{title: string, held_on: string, place?: string|null, minutes?: string|null, status?: string}  $details */
    public function plan(Committee $committee, array $details): Meeting
    {
        return DB::transaction(function () use ($committee, $details): Meeting {
            $committee = $this->lock($committee->id);
            Refuse::when($committee->status === CommitteeStatus::Draft, 'committee_id', __('Start the committee first.'));
            $this->checkDate($committee, $details['held_on']);
            $meeting = Meeting::create([...$details, 'committee_id' => $committee->id, 'status' => MeetingStatus::Planned]);
            $this->log('created', $meeting, null, $this->describe($meeting->refresh()));

            return $meeting;
        });
    }

    /** @param  array{title: string, held_on: string, place?: string|null, minutes?: string|null, status?: string}  $details */
    public function update(Meeting $meeting, array $details): void
    {
        DB::transaction(function () use ($meeting, $details): void {
            $committee = $this->lock($meeting->committee_id);
            $meeting = Meeting::query()->lockForUpdate()->findOrFail($meeting->id);
            $before = $this->describe($meeting);
            $this->checkDate($committee, $details['held_on']);

            if ($meeting->status === MeetingStatus::Held) {
                unset($details['status']);
                $people = fn (string $on): array => $this->peopleOn($committee->id, $on)->pluck('member_id')->unique()->sort()->values()->all();
                Refuse::when($details['held_on'] > today()->toDateString(), 'held_on', __('The date cannot be in the future.'));
                Refuse::when($people($details['held_on']) !== $people($meeting->held_on->toDateString()), 'held_on', __('Other people were in the committee on that day, so the attendance would be wrong.'));
            }

            $meeting->update($details);
            $after = $this->describe($meeting->refresh());
            $changed = array_filter($after, fn (mixed $value, string $name): bool => $value !== $before[$name], ARRAY_FILTER_USE_BOTH);

            if ($changed !== []) {
                $this->log('updated', $meeting, array_intersect_key($before, $changed), $changed);
            }
        });
    }

    /**
     * Everyone in the committee on that day gets a mark, and the meeting counts as held (rule C9). It can be corrected later.
     *
     * @param  array<int, string>  $marks  A status by the id of each member
     */
    public function recordAttendance(Meeting $meeting, array $marks): void
    {
        DB::transaction(function () use ($meeting, $marks): void {
            $this->lock($meeting->committee_id);
            $meeting = Meeting::query()->lockForUpdate()->findOrFail($meeting->id);
            $people = $this->people($meeting);
            $known = $meeting->attendances()->get()->keyBy('member_id');

            Refuse::when($meeting->status === MeetingStatus::Cancelled, 'marks', __('This meeting was cancelled.'));
            Refuse::when($meeting->held_on->toDateString() > today()->toDateString(), 'marks', __('The meeting has not been held yet.'));
            Refuse::when($people->isEmpty(), 'marks', __('Nobody was in the committee on that day.'));
            Refuse::when(array_diff(array_keys($marks), $people->modelKeys()) !== [], 'marks', __('The list has changed. Reload the page.'));
            Refuse::when(array_diff($people->modelKeys(), array_keys($marks)) !== [], 'marks', __('Mark everyone as present, absent or excused.'));
            $changed = [];

            foreach ($people as $member) {
                $mark = AttendanceStatus::from($marks[$member->id]);
                $attendance = $known->get($member->id) ?? new MeetingAttendance(['meeting_id' => $meeting->id, 'member_id' => $member->id]);
                $attendance->fill(['status' => $mark, ...($mark === AttendanceStatus::Present ? ['explanation' => null, 'explained_on' => null] : [])]);

                if ($attendance->isDirty()) {
                    $attendance->save();
                    $changed[$mark->value][] = $member->auditLabel();
                }
            }

            $meeting->update(['status' => MeetingStatus::Held]);

            if ($changed !== []) {
                $this->log('attendance_recorded', $meeting, null, $changed);
            }
        });
    }

    public function explain(MeetingAttendance $attendance, string $explanation, string $on): void
    {
        DB::transaction(function () use ($attendance, $explanation, $on): void {
            $attendance = MeetingAttendance::query()->lockForUpdate()->with('meeting', 'member')->findOrFail($attendance->id);
            Refuse::when($attendance->status === AttendanceStatus::Present, 'explanation', __('This member was present.'));
            Refuse::when($on > today()->toDateString(), 'explained_on', __('The date cannot be in the future.'));
            $old = $attendance->explanation;
            $attendance->update(['explanation' => $explanation, 'explained_on' => $on]);
            $this->log('explained', $attendance->meeting, $old === null ? null : ['explanation' => $old], ['member' => $attendance->member->auditLabel(), 'explanation' => $explanation]);
        });
    }

    /**
     * Whose attendance is recorded: the committee on that day, and anyone who has a mark already.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Member>
     */
    public function people(Meeting $meeting): \Illuminate\Database\Eloquent\Collection
    {
        $ids = $this->peopleOn($meeting->committee_id, $meeting->held_on->toDateString())->pluck('member_id')->merge($meeting->attendances()->pluck('member_id'));

        return Member::query()->whereKey($ids->unique()->all())->orderBy('member_no')->get();
    }

    /**
     * People who missed the last two meetings of a committee or more, without being excused, and gave no explanation yet (rule C10).
     * The system only reminds. The committee decides (rule C11).
     */
    public static function reminders(): Builder
    {
        $window = 'over (partition by meetings.committee_id, meeting_attendances.member_id order by meetings.held_on, meetings.id)';
        $marks = DB::table('meeting_attendances')->join('meetings', 'meetings.id', '=', 'meeting_attendances.meeting_id')
            ->select('meeting_attendances.*', 'meetings.committee_id', 'meetings.held_on')
            ->selectRaw("lag(meeting_attendances.status) {$window} as before_it, lead(meeting_attendances.status) {$window} as after_it");

        return DB::query()->fromSub($marks, 'marks')->where('status', 'absent')->where('before_it', 'absent')->whereNull('explanation')
            ->whereRaw("not (after_it <=> 'absent')")
            ->whereExists(fn (Builder $places) => $places->from('committee_members')->whereNull('ended_on')
                ->whereColumn('committee_members.member_id', 'marks.member_id')->whereColumn('committee_members.committee_id', 'marks.committee_id'));
    }

    /** @return Collection<int, CommitteeMember> */
    private function peopleOn(int $committeeId, string $on): Collection
    {
        return CommitteeMember::query()->where('committee_id', $committeeId)->where('started_on', '<=', $on)
            ->where(fn ($places) => $places->whereNull('ended_on')->orWhere('ended_on', '>=', $on))->get()->toBase();
    }

    private function checkDate(Committee $committee, string $on): void
    {
        Refuse::when(
            $on < $committee->starts_on->toDateString() || ($committee->ends_on !== null && $on > $committee->ends_on->toDateString()),
            'held_on', __('The date must be within the dates of the committee.'),
        );
    }

    /** Before any other read, or MySQL keeps showing this transaction what was there before the wait. */
    private function lock(int $committeeId): Committee
    {
        return Committee::query()->lockForUpdate()->findOrFail($committeeId);
    }

    /** @return array<string, mixed> */
    private function describe(Meeting $meeting): array
    {
        return [
            'committee' => $meeting->load('committee')->committee->name_bn,
            ...$meeting->only(['title', 'place', 'minutes']),
            'held_on' => $meeting->held_on->toDateString(),
            'status' => $meeting->status->value,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function log(string $event, Meeting $meeting, ?array $old, ?array $new): void
    {
        Audit::write($event, 'meetings', $meeting, $meeting->auditLabel(), $old, $new);
    }
}
