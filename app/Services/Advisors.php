<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Models\AdvisoryAssignment;
use App\Models\Member;
use App\Support\Period;
use App\Support\Refuse;
use Illuminate\Support\Facades\DB;

/** The advisory council (rules A1 to A3). */
class Advisors
{
    /** @param  array{designation: string, started_on: string, ended_on?: string|null, notes?: string|null}  $details */
    public function assign(Member $member, array $details): AdvisoryAssignment
    {
        return DB::transaction(function () use ($member, $details): AdvisoryAssignment {
            $member = Member::query()->lockForUpdate()->findOrFail($member->id);
            $end = $details['ended_on'] ?? null;

            // A former advisor may have left the foundation since.
            Refuse::when($end === null ? $member->status !== MemberStatus::Active : ! $member->status->wasAccepted(), 'member_id', __('Only an active member can be chosen.'));
            $this->checkOthers($member, $details['designation'], $details['started_on'], $end);

            $assignment = $member->advisoryAssignments()->create($details);
            Audit::write('assigned', 'advisors', $member, $member->auditLabel(), null, $this->values($assignment));

            return $assignment;
        });
    }

    /** @param  array{designation: string, notes?: string|null}  $details */
    public function update(AdvisoryAssignment $assignment, array $details): void
    {
        DB::transaction(function () use ($assignment, $details): void {
            $member = Member::query()->lockForUpdate()->findOrFail($assignment->member_id);
            $assignment = $assignment->refresh();
            $old = $this->values($assignment);
            $this->checkOthers($member, $details['designation'], $assignment->started_on->toDateString(), $assignment->ended_on?->toDateString(), $assignment->id);
            $assignment->update($details);
            Audit::write('updated', 'advisors', $member, $member->auditLabel(), $old, $this->values($assignment));
        });
    }

    public function end(AdvisoryAssignment $assignment, string $on, ?string $reason): void
    {
        DB::transaction(function () use ($assignment, $on, $reason): void {
            $member = Member::query()->lockForUpdate()->findOrFail($assignment->member_id);
            $assignment = $assignment->refresh();
            Refuse::when(! $assignment->isOpen(), 'ended_on', __('This has already ended.'));
            Refuse::when($on < $assignment->started_on->toDateString() || $on > today()->toDateString(), 'ended_on', __('Choose a date from the start until today.'));
            $assignment->end($on, $reason);
            Audit::write('ended', 'advisors', $member, $member->auditLabel(), $this->values($assignment), null, $reason);
        });
    }

    private function checkOthers(Member $member, string $designation, string $start, ?string $end, ?int $except = null): void
    {
        $same = $member->advisoryAssignments()->where('designation', $designation)->whereKeyNot($except ?? 0)->get()
            ->contains(fn (AdvisoryAssignment $other): bool => Period::overlap($start, $end, $other->started_on->toDateString(), $other->ended_on?->toDateString()));
        Refuse::when($same, 'designation', __('This member already has this designation at that time.'));
    }

    /** @return array<string, string|null> */
    private function values(AdvisoryAssignment $assignment): array
    {
        return [
            'designation' => $assignment->designation, 'started_on' => $assignment->started_on->toDateString(),
            'ended_on' => $assignment->ended_on?->toDateString(), 'notes' => $assignment->notes,
        ];
    }
}
