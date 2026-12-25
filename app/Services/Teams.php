<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Enums\TeamRole;
use App\Enums\TeamStatus;
use App\Models\Member;
use App\Models\Team;
use App\Models\TeamMember;
use App\Support\Digits;
use App\Support\Refuse;
use Illuminate\Support\Facades\DB;

/** Teams and who is in them (rules T1 to T9). */
class Teams
{
    public function __construct(private readonly Settings $settings) {}

    /** @param  array<string, mixed>  $details */
    public function update(Team $team, array $details): void
    {
        DB::transaction(function () use ($team, $details): void {
            $team = $this->lock($team->id);
            $count = $team->places()->open()->count();
            Refuse::when((int) $details['size'] < $count, 'size', __('The team already has :count people.', ['count' => Digits::show($count)]));
            Refuse::when($team->places()->where('started_on', '<', $details['formed_on'])->exists(), 'formed_on', __('Someone was in the team before this date.'));
            $team->update($details);
        });
    }

    public function assign(Team $team, Member $member, TeamRole $role, string $on): void
    {
        DB::transaction(function () use ($team, $member, $role, $on): void {
            $member = $this->lockMember($member);
            $team = $this->lock($team->id);

            Refuse::when($team->status === TeamStatus::Inactive, 'member_id', __('This team is inactive. Open it again first.'));
            Refuse::when($role === TeamRole::Leader && $this->leader($team) !== null, 'role', __('This team has a leader. Change the leader instead.'));
            $this->add($team, $member, $role, $on);
        });
    }

    /** The old leader stays as a member or leaves, and both changes are kept in the history. */
    public function changeLeader(Team $team, Member $member, string $on, bool $oldStays): void
    {
        DB::transaction(function () use ($team, $member, $on, $oldStays): void {
            $member = $this->lockMember($member);
            $team = $this->lock($team->id);
            $old = $this->leader($team);

            Refuse::when($team->status === TeamStatus::Inactive, 'member_id', __('This team is inactive. Open it again first.'));
            Refuse::when($old?->member_id === $member->id, 'member_id', __('This is the same person.'));

            if ($old !== null) {
                $this->close($team, $old, $on, __('The leader changed.'));
            }

            $place = $team->places()->open()->where('member_id', $member->id)->first();

            if ($place !== null) {
                $this->close($team, $place, $on, __('Became the leader.'));
            }

            $this->add($team, $member, TeamRole::Leader, $on);

            if ($old !== null && $oldStays) {
                $this->add($team, $old->member()->firstOrFail(), TeamRole::Member, $on);
            }
        });
    }

    public function remove(TeamMember $place, string $on, ?string $reason): void
    {
        DB::transaction(function () use ($place, $on, $reason): void {
            $team = $this->lock($place->team_id);
            $place = $place->refresh();
            Refuse::when(! $place->isOpen(), 'ended_on', __('This has already ended.'));
            Refuse::when($place->role === TeamRole::Leader && $team->status === TeamStatus::Active, 'ended_on', __('An active team needs its leader. Change the leader instead.'));
            $this->close($team, $place, $on, $reason);
        });
    }

    public function activate(Team $team): void
    {
        DB::transaction(function () use ($team): void {
            $team = $this->lock($team->id);
            Refuse::when($team->status !== TeamStatus::Forming, 'team', __('Only a team that is forming can be activated.'));
            Refuse::when($this->leader($team)?->member()->firstOrFail()->status !== MemberStatus::Active, 'team', __('Give the team a leader who is an active member first.'));
            $team->update(['status' => TeamStatus::Active]);
        });
    }

    public function deactivate(Team $team, string $on, ?string $reason): void
    {
        DB::transaction(function () use ($team, $on, $reason): void {
            $team = $this->lock($team->id);
            Refuse::when($team->status === TeamStatus::Inactive, 'ended_on', __('This has already ended.'));

            foreach ($team->places()->open()->get() as $place) {
                $this->close($team, $place, $on, $reason);
            }

            $team->update(['status' => TeamStatus::Inactive]);
        });
    }

    /** An inactive team starts again without people. */
    public function reopen(Team $team): void
    {
        DB::transaction(function () use ($team): void {
            $team = $this->lock($team->id);
            Refuse::when($team->status !== TeamStatus::Inactive, 'team', __('This team is not inactive.'));
            $team->update(['status' => TeamStatus::Forming]);
        });
    }

    private function add(Team $team, Member $member, TeamRole $role, string $on): void
    {
        $open = $team->places()->open()->get();

        Refuse::when($member->status !== MemberStatus::Active, 'member_id', __('Only an active member can be chosen.'));
        Refuse::when($open->contains('member_id', $member->id), 'member_id', __('This member is already in the team.'));
        Refuse::when($open->count() >= $team->size, 'member_id', __('The team is full. Make it larger or remove someone first.'));
        Refuse::when(
            ! $this->settings->get(Settings::TEAMS)['allow_several'] && $member->teamPlaces()->open()->exists(),
            'member_id', __('This member is in another team, and the settings allow only one.'),
        );
        Refuse::when($on < $team->formed_on->toDateString() || $on > today()->toDateString(), 'started_on', __('Choose a date from the start of the team until today.'));

        $place = $team->places()->create(['member_id' => $member->id, 'role' => $role, 'started_on' => $on]);
        Audit::write('assigned', 'teams', $team, $team->auditLabel(), null, $this->values($place, $member));
    }

    private function close(Team $team, TeamMember $place, string $on, ?string $reason): void
    {
        Refuse::when($on < $place->started_on->toDateString() || $on > today()->toDateString(), 'ended_on', __('Choose a date from the start until today.'));
        $place->end($on, $reason);
        Audit::write('ended', 'teams', $team, $team->auditLabel(), $this->values($place, $place->member()->firstOrFail()), null, $reason);
    }

    private function leader(Team $team): ?TeamMember
    {
        return $team->places()->open()->where('role', TeamRole::Leader)->first();
    }

    /** Before any other read, or MySQL keeps showing this transaction what was there before the wait. */
    private function lock(int $id): Team
    {
        return Team::query()->lockForUpdate()->findOrFail($id);
    }

    private function lockMember(Member $member): Member
    {
        return Member::query()->lockForUpdate()->findOrFail($member->id);
    }

    /** @return array<string, string|null> */
    private function values(TeamMember $place, Member $member): array
    {
        return [
            'member' => $member->auditLabel(), 'team_role' => $place->role->value,
            'started_on' => $place->started_on->toDateString(), 'ended_on' => $place->ended_on?->toDateString(),
        ];
    }
}
