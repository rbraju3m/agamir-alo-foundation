<?php

namespace App\Services\Reports;

use App\Enums\Ability;
use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\Team;
use App\Support\Digits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ActivityReports extends Group
{
    public function titles(): array
    {
        return ['list' => __('Activity list'), 'participation' => __('Who took part'), 'budget' => __('Budget and cost')];
    }

    public function make(string $name, Asked $asked): Report
    {
        return match ($name) {
            'participation' => $this->participation($asked),
            'budget' => $this->budget($asked),
            default => $this->all($asked),
        };
    }

    private function all(Asked $asked): Report
    {
        $statuses = ['planned' => __('Planned'), 'ongoing' => __('Ongoing'), 'completed' => __('Completed'), 'cancelled' => __('Cancelled')];
        $period = $asked->period();
        $types = ActivityType::query()->inOrder()->get()->mapWithKeys(fn (ActivityType $type): array => [$type->id => $this->name($type->name_bn, $type->name_en)])->all();
        $type = $asked->choice('type', __('Activity type'), ['' => __('All')] + $types);
        $status = $asked->choice('status', __('Status'), ['' => __('All'), ...$statuses]);
        $activities = $this->activities($period)->with('teams')->withCount('places')->when($type !== '', fn (Builder $query) => $query->where('activity_type_id', $type))
            ->when($status !== '', fn (Builder $query) => $query->where('status', $status))->get();

        return new Report([
            __('Number') => 'code', __('Activity') => 'text', __('Activity type') => 'text', __('Starts on') => 'date', __('Ends on') => 'date', __('Place') => 'text',
            __('Teams') => 'text', __('People') => 'number', __('Status') => 'text', __('Cost') => 'money',
        ], $activities->map(fn (Activity $activity): array => [
            'cells' => [
                $activity->code(), $activity->name, $types[$activity->activity_type_id] ?? '', $activity->starts_on->toDateString(), $activity->ends_on?->toDateString(), $activity->location,
                $activity->teams->map(fn (Team $team): string => $this->name($team->name_bn, $team->name_en))->implode(', '), (int) $activity->getAttribute('places_count'), $statuses[$activity->status->value], $activity->spent(),
            ],
            'href' => $this->link($activity->id, $asked),
        ]), [null, __(':count activities', ['count' => Digits::show($activities->count())]), null, null, null, null, null, null, null, $this->sum($activities->map->spent())]);
    }

    private function participation(Asked $asked): Report
    {
        [$from, $to] = $asked->period();
        $byMember = $asked->choice('by', __('Show by'), ['member' => __('Member'), 'activity' => __('Activity')]) === 'member';
        // Nobody can take part in an activity that was cancelled.
        $places = DB::table('activity_members')->join('activities', 'activities.id', '=', 'activity_members.activity_id')->join('members', 'members.id', '=', 'activity_members.member_id')
            ->whereBetween('starts_on', [$from, $to])->where('activities.status', '!=', 'cancelled')
            ->selectRaw('count(*) as asked, coalesce(sum(participated = 1), 0) as came, coalesce(sum(participated = 0), 0) as missed, coalesce(sum(participated is null), 0) as unknown');
        $rows = $byMember
            ? $places->groupBy('members.id', 'member_no', 'name_bn', 'name_en')->addSelect('members.id')->selectRaw($this->nameIn('members').' as label')->orderByDesc('came')->orderBy('member_no')->get()
            : $places->groupBy('activities.id', 'activities.name', 'starts_on')->addSelect('activities.id', 'activities.name as label')->selectRaw("concat('ACT-', lpad(activities.id, greatest(4, length(activities.id)), '0')) as code")->orderByDesc('starts_on')->orderByDesc('activities.id')->get();

        return new Report([
            ...($byMember ? [] : [__('Number') => 'code']), ($byMember ? __('Member') : __('Activity')) => 'text', ($byMember ? __('Activities') : __('People')) => 'number',
            __('Took part') => 'number', __('Did not take part') => 'number', __('Not marked') => 'number',
        ], $rows->map(fn (object $row): array => [
            'cells' => [...($byMember ? [] : [(string) $row->code]), $row->label, (int) $row->asked, (int) $row->came, (int) $row->missed, (int) $row->unknown],
            'href' => $byMember ? ($asked->can(Ability::MembersView) ? "/members/{$row->id}" : null) : $this->link($row->id, $asked),
        ]), [...($byMember ? [] : [null]), __('Total'), (int) $rows->sum('asked'), (int) $rows->sum('came'), (int) $rows->sum('missed'), (int) $rows->sum('unknown')], __('Activities that were cancelled are not counted.'), isNumbered: $byMember);
    }

    private function budget(Asked $asked): Report
    {
        $activities = $this->activities($asked->period())->get()->filter(fn (Activity $activity): bool => $activity->estimated_budget !== null || $activity->spent() !== '0.00')->values();
        $planned = $activities->filter(fn (Activity $activity): bool => $activity->estimated_budget !== null);
        $budget = $this->sum($planned->pluck('estimated_budget'));
        $cost = $this->sum($activities->map->spent());

        return new Report([
            __('Number') => 'code', __('Activity') => 'text', __('Starts on') => 'date', __('Budget') => 'money', __('Cost') => 'money', __('Left') => 'money',
        ], $activities->map(fn (Activity $activity): array => [
            'cells' => [
                $activity->code(), $activity->name, $activity->starts_on->toDateString(), $activity->estimated_budget, $activity->spent(),
                $activity->estimated_budget === null ? null : $this->minus($activity->estimated_budget, $activity->spent()),
            ],
            'href' => $this->link($activity->id, $asked),
        ]), [null, __('Total'), null, $budget, $cost, $this->minus($budget, $this->sum($planned->map->spent()))], __('The cost is every posted expense of the activity, whatever its date. The total of what is left counts only activities with a budget.'));
    }

    /**
     * @param  array{string, string}  $period
     * @return Builder<Activity>
     */
    private function activities(array $period): Builder
    {
        return Activity::query()->select('activities.*')->withSpent()->whereBetween('starts_on', $period)->orderBy('starts_on')->orderBy('id');
    }

    private function link(int $activityId, Asked $asked): ?string
    {
        return $asked->can(Ability::ActivitiesView) ? "/activities/{$activityId}" : null;
    }
}
