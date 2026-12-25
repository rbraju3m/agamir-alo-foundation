<?php

namespace App\Services\Reports;

use App\Enums\Ability;
use App\Enums\CommitteeStatus;
use App\Enums\TeamRole;
use App\Models\AdvisoryAssignment;
use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Models\Member;
use App\Models\MemberType;
use App\Models\Team;
use App\Support\Digits;
use Illuminate\Database\Eloquent\Builder;

class MemberReports extends Group
{
    public function titles(): array
    {
        return [
            'list' => __('Member list'), 'by-status' => __('Members by status'), 'by-type' => __('Members by type'),
            'advisors' => __('Advisors'), 'committee' => __('Committee members'), 'teams' => __('Teams and their members'),
        ];
    }

    public function make(string $name, Asked $asked): Report
    {
        return match ($name) {
            'by-status', 'by-type' => $this->counts($name === 'by-status'),
            'advisors' => $this->advisors($asked),
            'committee' => $this->committee($asked),
            'teams' => $this->teams($asked),
            default => $this->all($asked),
        };
    }

    /** @return array<string, string> */
    private function statuses(): array
    {
        return [
            'active' => __('Active'), 'pending' => __('Pending'), 'inactive' => __('Inactive'), 'suspended' => __('Suspended'),
            'resigned' => __('Resigned'), 'rejected' => __('Rejected'), 'deceased' => __('Deceased'),
        ];
    }

    private function all(Asked $asked): Report
    {
        $statuses = $this->statuses();
        $types = MemberType::query()->inOrder()->get()->mapWithKeys(fn (MemberType $type): array => [$type->id => $this->name($type->name_bn, $type->name_en)])->all();
        $status = $asked->choice('status', __('Status'), ['' => __('All'), ...$statuses]);
        $type = $asked->choice('type', __('Member type'), ['' => __('All')] + $types);
        $query = Member::query()->when($status !== '', fn (Builder $query) => $query->where('status', $status))->when($type !== '', fn (Builder $query) => $query->where('member_type_id', $type));
        $count = (clone $query)->count();
        $rows = $query->orderBy('member_no')->lazy(500)->map(fn (Member $member): array => [
            'cells' => [$member->member_no, $this->name($member->name_bn, $member->name_en), $member->father_name, $member->mobile, $member->joined_on->toDateString(), $types[$member->member_type_id] ?? '', $statuses[$member->status->value]],
            'href' => $this->link($member->id, $asked),
        ]);

        return new Report([
            __('Member number') => 'code', __('Name') => 'text', __("Father's name") => 'text', __('Mobile number') => 'code', __('Joined on') => 'date', __('Member type') => 'text', __('Status') => 'text',
        ], $rows, [null, __(':count members', ['count' => Digits::show($count)]), null, null, null, null, null]);
    }

    private function counts(bool $byStatus): Report
    {
        $statuses = $this->statuses();
        $counts = Member::query()->toBase()->selectRaw('status, member_type_id, count(*) as total')->groupBy('status', 'member_type_id')->get();
        $types = MemberType::query()->inOrder()->get();

        if ($byStatus) {
            $rows = array_map(fn (string $status, string $label): array => ['cells' => [$label, (int) $counts->where('status', $status)->sum('total')]], array_keys($statuses), $statuses);

            return new Report([__('Status') => 'text', __('Members') => 'number'], $rows, [__('Total'), (int) $counts->sum('total')]);
        }

        $rows = $types->map(function (MemberType $type) use ($counts): array {
            $own = $counts->where('member_type_id', $type->id);

            return ['cells' => [$this->name($type->name_bn, $type->name_en), (int) $own->where('status', 'active')->sum('total'), (int) $own->where('status', '!=', 'active')->sum('total'), (int) $own->sum('total')]];
        });

        return new Report([__('Member type') => 'text', __('Active') => 'number', __('Not active') => 'number', __('Total') => 'number'], $rows, [
            __('Total'), (int) $counts->where('status', 'active')->sum('total'), (int) $counts->where('status', '!=', 'active')->sum('total'), (int) $counts->sum('total'),
        ]);
    }

    private function advisors(Asked $asked): Report
    {
        $all = $asked->choice('show', __('Show'), ['now' => __('Now'), 'all' => __('Now and before')]) === 'all';
        $rows = AdvisoryAssignment::query()->with('member')->when(! $all, fn (Builder $query) => $query->whereNull('ended_on'))
            ->orderByRaw('ended_on is not null')->orderBy('started_on')->orderBy('id')->get()->map(fn (AdvisoryAssignment $place): array => [
                'cells' => [$place->member->member_no, $this->name($place->member->name_bn, $place->member->name_en), $place->designation, $place->started_on->toDateString(), $place->ended_on?->toDateString()],
                'href' => $this->link($place->member_id, $asked),
            ]);

        return new Report([__('Member number') => 'code', __('Name') => 'text', __('Designation') => 'text', __('From') => 'date', __('Until') => 'date'], $rows);
    }

    private function committee(Asked $asked): Report
    {
        $committees = Committee::query()->where('status', '!=', CommitteeStatus::Draft)->orderByRaw("field(status, 'active', 'ended')")->latest('starts_on')->latest('id')->get()
            ->mapWithKeys(fn (Committee $committee): array => [$committee->id => $this->name($committee->name_bn, $committee->name_en)])->all();
        $columns = [__('Position') => 'text', __('Member number') => 'code', __('Name') => 'text', __('Mobile number') => 'code', __('From') => 'date', __('Until') => 'date'];

        if ($committees === []) {
            return new Report($columns, []);
        }

        $id = $asked->choice('committee', __('Committee'), $committees);
        $rows = CommitteeMember::query()->where('committee_id', $id)->with('member', 'position')->get()
            ->sortBy(fn (CommitteeMember $place): array => [$place->position->sort_order, $place->position_id, $place->started_on->toDateString()])->values()->map(fn (CommitteeMember $place): array => [
                'cells' => [
                    $this->name($place->position->name_bn, $place->position->name_en), $place->member->member_no, $this->name($place->member->name_bn, $place->member->name_en),
                    $place->member->mobile, $place->started_on->toDateString(), $place->ended_on?->toDateString(),
                ],
                'href' => $this->link($place->member_id, $asked),
            ]);

        return new Report($columns, $rows);
    }

    private function teams(Asked $asked): Report
    {
        $names = Team::query()->orderBy('name_bn')->get()->mapWithKeys(fn (Team $team): array => [$team->id => $this->name($team->name_bn, $team->name_en)])->all();
        $id = $asked->choice('team', __('Team'), ['' => __('All')] + $names);
        $statuses = ['active' => __('Active'), 'forming' => __('Being formed'), 'inactive' => __('Inactive')];
        $rows = [];
        $people = 0;

        foreach (Team::query()->when($id !== '', fn (Builder $query) => $query->whereKey($id))->with(['places' => fn ($places) => $places->whereNull('ended_on')->with('member')])->orderBy('name_bn')->get() as $team) {
            $rows[] = ['cells' => [$names[$team->id].' – '.$statuses[$team->status->value], null, null, null, null], 'style' => 'heading'];

            foreach ($team->places->sortBy(fn ($place): array => [$place->role === TeamRole::Leader ? 0 : 1, $place->member->member_no]) as $place) {
                $people++;
                $rows[] = [
                    'cells' => [$place->role === TeamRole::Leader ? __('Team leader') : __('Team member'), $place->member->member_no, $this->name($place->member->name_bn, $place->member->name_en), $place->member->mobile, $place->started_on->toDateString()],
                    'href' => $this->link($place->member_id, $asked),
                ];
            }
        }

        return new Report([__('Role') => 'text', __('Member number') => 'code', __('Name') => 'text', __('Mobile number') => 'code', __('From') => 'date'], $rows, [
            __('Total'), null, __(':count members', ['count' => Digits::show($people)]), null, null,
        ]);
    }

    private function link(int $memberId, Asked $asked): ?string
    {
        return $asked->can(Ability::MembersView) ? "/members/{$memberId}" : null;
    }
}
