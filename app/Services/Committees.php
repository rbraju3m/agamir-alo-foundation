<?php

namespace App\Services;

use App\Enums\CommitteeStatus;
use App\Enums\CommitteeType;
use App\Enums\MeetingStatus;
use App\Enums\MemberStatus;
use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Models\Member;
use App\Models\Position;
use App\Support\Period;
use App\Support\Refuse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Committees and who holds which position (rules C1 to C8). */
class Committees
{
    /** Start a draft. A committee whose dates have passed is saved as an earlier one and changes nothing else. */
    public function start(Committee $committee): void
    {
        DB::transaction(function () use ($committee): void {
            // All in one order, so two committees started at once wait for each other.
            $all = Committee::query()->orderBy('id')->lockForUpdate()->get();
            $committee = $all->findOrFail($committee->id);
            $today = today()->toDateString();
            $start = $committee->starts_on->toDateString();

            Refuse::when($committee->status !== CommitteeStatus::Draft, 'committee', __('Only a draft committee can be started.'));
            Refuse::when($committee->places()->doesntExist(), 'committee', __('Add the members of the committee first.'));
            Refuse::when($start > $today, 'committee', __('The committee starts on a later date.'));

            if ($committee->ends_on !== null && $committee->ends_on->toDateString() < $today) {
                $this->close($committee, $committee->ends_on->toDateString(), null);

                return;
            }

            if ($committee->type === CommitteeType::Executive) {
                foreach ($all->where('type', CommitteeType::Executive)->where('status', CommitteeStatus::Active) as $current) {
                    Refuse::when($current->starts_on->toDateString() > $start, 'committee', __('The current executive committee started after this one.'));
                    $this->close($current, $start, __('A new committee started.'));
                }
            }

            Refuse::when(
                $committee->places()->open()->whereRelation('member', 'status', '!=', MemberStatus::Active)->exists(),
                'committee', __('Someone in the committee is no longer an active member. Remove or replace them first.'),
            );
            $committee->update(['status' => CommitteeStatus::Active]);
        }, 3);
    }

    /** @param  array<string, mixed>  $details */
    public function update(Committee $committee, array $details): void
    {
        DB::transaction(function () use ($committee, $details): void {
            $committee = $this->lock($committee->id);

            if ($committee->status !== CommitteeStatus::Draft) {
                Refuse::when($details['type'] !== $committee->type->value, 'type', __('The type can only be changed while the committee is a draft.'));
            }

            if ($committee->status === CommitteeStatus::Ended) {
                $same = $details['starts_on'] === $committee->starts_on->toDateString() && ($details['ends_on'] ?? null) === $committee->ends_on?->toDateString();
                Refuse::when(! $same, 'starts_on', __('The dates of an ended committee cannot be changed.'));
            }

            Refuse::when($committee->status === CommitteeStatus::Active && $details['starts_on'] > today()->toDateString(), 'starts_on', __('The committee has already started.'));
            Refuse::when(
                $committee->places()->where(fn (Builder $places) => $places
                    ->where('started_on', '<', $details['starts_on'])
                    ->when($details['ends_on'] ?? null, fn (Builder $places, string $end) => $places->orWhere('started_on', '>', $end)->orWhere('ended_on', '>', $end)))->exists(),
                'starts_on', __('Someone has a position outside these dates.'),
            );
            Refuse::when(
                $committee->meetings()->where('status', '!=', MeetingStatus::Cancelled)->where(fn (Builder $meetings) => $meetings->where('held_on', '<', $details['starts_on'])
                    ->when($details['ends_on'] ?? null, fn (Builder $meetings, string $end) => $meetings->orWhere('held_on', '>', $end)))->exists(),
                'starts_on', __('The committee has a meeting outside these dates.'),
            );
            $committee->update($details);
        });
    }

    /** A draft has not happened yet, so it can be thrown away with its places. */
    public function deleteDraft(Committee $committee): void
    {
        DB::transaction(function () use ($committee): void {
            $committee = $this->lock($committee->id);
            Refuse::when($committee->status !== CommitteeStatus::Draft, 'committee', __('Only a draft can be deleted.'));
            $committee->places()->delete();
            $committee->delete();
        });
    }

    public function removeFromDraft(CommitteeMember $place): void
    {
        DB::transaction(function () use ($place): void {
            $committee = $this->lock($place->committee_id);
            Refuse::when($committee->status !== CommitteeStatus::Draft, 'committee', __('Only a draft can be deleted.'));
            $place = $place->refresh();
            $this->log('removed', $committee, $place, null, $place->member()->firstOrFail(), $place->position()->firstOrFail());
            $place->delete();
        });
    }

    public function end(Committee $committee, string $on, ?string $reason): void
    {
        DB::transaction(function () use ($committee, $on, $reason): void {
            $committee = $this->lock($committee->id);
            Refuse::when($committee->status !== CommitteeStatus::Active, 'ended_on', __('Only an active committee can be ended.'));
            Refuse::when($on > today()->toDateString() || $on < $committee->starts_on->toDateString(), 'ended_on', __('Choose a date from the start of the committee until today.'));
            $this->close($committee, $on, $reason);
        });
    }

    /** @param  array{position_id: int, started_on: string, ended_on?: string|null, notes?: string|null}  $details */
    public function assign(Committee $committee, Member $member, array $details): CommitteeMember
    {
        return DB::transaction(function () use ($committee, $member, $details): CommitteeMember {
            $member = $this->lockMember($member);
            $committee = $this->lock($committee->id);
            $position = Position::query()->findOrFail($details['position_id']);
            $place = new CommitteeMember([...$details, 'committee_id' => $committee->id, 'member_id' => $member->id]);

            $this->check($committee, $member, $position, $place);
            $place->save();
            $this->log('assigned', $committee, null, $place, $member, $position);

            return $place;
        });
    }

    /** While a committee is still a draft, nobody has held anything yet, so a position is simply corrected. */
    public function changePosition(CommitteeMember $place, Position $position): void
    {
        DB::transaction(function () use ($place, $position): void {
            $member = $this->lockMember($place->member()->firstOrFail());
            $committee = $this->lock($place->committee_id);
            $place = CommitteeMember::query()->with('position')->findOrFail($place->id);
            Refuse::when($committee->status !== CommitteeStatus::Draft, 'position_id', __('Only a draft can be changed this way. Replace the person or end the place.'));

            if ($place->position_id === $position->id) {
                return;
            }

            $old = $place->position;
            $place->position_id = $position->id;
            $this->check($committee, $member, $position, $place);
            $place->save();
            Audit::write('position_changed', 'committees', $committee, $committee->auditLabel(),
                ['member' => $member->auditLabel(), 'position' => $old->name_bn], ['member' => $member->auditLabel(), 'position' => $position->name_bn]);
        });
    }

    /** End one person's place and give it to another in one step. */
    public function replace(CommitteeMember $old, Member $member, string $on, ?string $reason): CommitteeMember
    {
        return DB::transaction(function () use ($old, $member, $on, $reason): CommitteeMember {
            $member = $this->lockMember($member);
            $old = $this->endPlace($old, $on, $reason);
            $new = new CommitteeMember(['committee_id' => $old->committee_id, 'member_id' => $member->id, 'position_id' => $old->position_id, 'started_on' => $on]);

            Refuse::when($old->member_id === $member->id, 'member_id', __('This is the same person.'));
            $this->check($old->committee, $member, $old->position, $new);
            $new->save();
            $this->log('assigned', $old->committee, null, $new, $member, $old->position);

            return $new;
        });
    }

    public function endPlace(CommitteeMember $place, string $on, ?string $reason): CommitteeMember
    {
        return DB::transaction(function () use ($place, $on, $reason): CommitteeMember {
            $this->lock($place->committee_id);
            $place = CommitteeMember::query()->with('committee', 'member', 'position')->findOrFail($place->id);

            Refuse::when(! $place->isOpen(), 'ended_on', __('This has already ended.'));
            Refuse::when($on < $place->started_on->toDateString() || $on > today()->toDateString(), 'ended_on', __('Choose a date from the start until today.'));
            $place->end($on, $reason);
            $this->log('ended', $place->committee, $place, null, $place->member, $place->position, $reason);

            return $place;
        });
    }

    private function check(Committee $committee, Member $member, Position $position, CommitteeMember $place): void
    {
        [$start, $end] = [$place->started_on->toDateString(), $place->ended_on?->toDateString()];
        $past = $committee->status === CommitteeStatus::Ended || ($committee->ends_on !== null && $committee->ends_on->isBefore(today()));

        // People of an earlier committee may have left the foundation since.
        Refuse::when($past ? ! $member->status->wasAccepted() : $member->status !== MemberStatus::Active, 'member_id', __('Only an active member can be chosen.'));
        Refuse::when($committee->status === CommitteeStatus::Ended && $end === null, 'ended_on', __('This committee has ended, so give the end date.'));
        Refuse::when($end !== null && $end < $start, 'ended_on', __('The end cannot be before the start.'));
        Refuse::when(
            $start < $committee->starts_on->toDateString()
            || ($committee->ends_on !== null && max($start, $end) > $committee->ends_on->toDateString())
            || $start > max(today()->toDateString(), $committee->starts_on->toDateString())
            || ($end !== null && $end > today()->toDateString()),
            'started_on', __('The dates must be within the dates of the committee.'),
        );

        foreach ($committee->places()->whereKeyNot($place->id ?? 0)->with('position')->get() as $other) {
            if (! Period::overlap($start, $end, $other->started_on->toDateString(), $other->ended_on?->toDateString())) {
                continue;
            }

            Refuse::when($position->is_exclusive && $other->position_id === $position->id, 'position_id', __('Someone else already holds this position. Replace them instead.'));

            if ($other->member_id === $member->id) {
                $both = $other->position_id !== $position->id && $position->can_combine && $other->position->can_combine;
                Refuse::when(! $both, 'member_id', __('This member already holds a position in this committee.'));
            }
        }
    }

    private function close(Committee $committee, string $on, ?string $reason): void
    {
        foreach ($committee->places()->open()->get() as $place) {
            $place->end($on, $reason);
        }

        $committee->update(['status' => CommitteeStatus::Ended, 'ends_on' => $on]);
    }

    /** Before any other read, or MySQL keeps showing this transaction what was there before the wait. */
    private function lock(int $id): Committee
    {
        return Committee::query()->lockForUpdate()->findOrFail($id);
    }

    private function lockMember(Member $member): Member
    {
        return Member::query()->lockForUpdate()->findOrFail($member->id);
    }

    private function log(string $event, Committee $committee, ?CommitteeMember $old, ?CommitteeMember $new, Member $member, Position $position, ?string $reason = null): void
    {
        $values = fn (?CommitteeMember $place): ?array => $place === null ? null : [
            'member' => $member->auditLabel(), 'position' => $position->name_bn,
            'started_on' => $place->started_on->toDateString(), 'ended_on' => $place->ended_on?->toDateString(),
        ];
        Audit::write($event, 'committees', $committee, $committee->auditLabel(), $values($old), $values($new), $reason);
    }
}
