<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Enums\TeamRole;
use App\Enums\TeamStatus;
use App\Models\AdvisoryAssignment;
use App\Models\CommitteeMember;
use App\Models\Member;
use App\Models\Team;
use App\Models\TeamMember;
use Illuminate\Database\Eloquent\Builder;

/** What a member holds now, across committees, the advisory council and teams (rules M7, M8 and T6). */
class Responsibilities
{
    /** @return list<array<string, string|int|null>> */
    public function of(Member $member): array
    {
        return $this->list($member, true);
    }

    /** @return list<array<string, string|int|null>> */
    public function past(Member $member): array
    {
        return $this->list($member, false);
    }

    /** @return list<array<string, string|int|null>> */
    private function list(Member $member, bool $open): array
    {
        $item = fn (string $kind, ?int $id, CommitteeMember|AdvisoryAssignment|TeamMember $held, ?string $place, string $placeBn, ?string $role, string $roleBn): array => [
            'kind' => $kind, 'id' => $id, 'place' => $place ?? $placeBn, 'place_bn' => $placeBn, 'role' => $role ?? $roleBn, 'role_bn' => $roleBn,
            'started_on' => $held->started_on->toDateString(), 'ended_on' => $held->ended_on?->toDateString(),
        ];
        $which = fn (Builder $places): Builder => $open ? $places->whereNull('ended_on') : $places->whereNotNull('ended_on')->orderByDesc('ended_on');

        return [
            ...$member->committeePlaces()->tap($which)->with('committee', 'position')->get()->map(fn (CommitteeMember $place): array => $item(
                'committee', $place->committee_id, $place, $place->committee->name_en, $place->committee->name_bn, $place->position->name_en, $place->position->name_bn,
            )),
            ...$member->advisoryAssignments()->tap($which)->get()->map(fn (AdvisoryAssignment $place): array => $item(
                'advisor', null, $place, 'Advisory council', 'উপদেষ্টা মণ্ডলী', $place->designation, $place->designation,
            )),
            ...$member->teamPlaces()->tap($which)->with('team')->get()->map(fn (TeamMember $place): array => $item(
                'team', $place->team_id, $place, $place->team->name_en, $place->team->name_bn,
                $place->role === TeamRole::Leader ? 'Team leader' : 'Team member', $place->role === TeamRole::Leader ? 'দলনেতা' : 'দলের সদস্য',
            )),
        ];
    }

    /** Call after the member's status is saved. */
    public function followStatus(Member $member, string $on, ?string $reason): void
    {
        if ($member->status === MemberStatus::Active) {
            return;
        }

        $led = Team::query()->where('status', TeamStatus::Active)
            ->whereHas('places', fn (Builder $places) => $places->open()->where('role', TeamRole::Leader)->where('member_id', $member->id))
            ->orderBy('id')->lockForUpdate()->get();

        foreach ($led as $team) {
            $team->update(['status' => TeamStatus::Forming]);
        }

        $held = $this->of($member);

        if (! $member->status->endsResponsibilities() || $held === []) {
            return;
        }

        foreach ([$member->committeePlaces(), $member->advisoryAssignments(), $member->teamPlaces()] as $places) {
            foreach ($places->open()->get() as $place) {
                $place->end($on, $reason);
            }
        }

        $names = array_map(fn (array $item): string => "{$item['place_bn']}: {$item['role_bn']}", $held);
        Audit::write('responsibilities_ended', 'members', $member, $member->auditLabel(), ['responsibilities' => $names], null, $reason);
    }
}
