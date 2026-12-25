<?php

namespace App\Services;

use App\Enums\ActivityStatus;
use App\Enums\MemberStatus;
use App\Models\Activity;
use App\Models\ActivityAttachment;
use App\Models\ActivityMember;
use App\Models\ActivityType;
use App\Models\Member;
use App\Models\Team;
use App\Support\Refuse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Activities, who works in them and who came. What they cost comes from the ledger (rules V1 to V4). */
class Activities
{
    public function __construct(private readonly Ledger $ledger) {}

    /**
     * @param  array<string, mixed>  $details
     * @param  array<int, bool>  $teams  Whether each team is responsible, by its id
     */
    public function save(?Activity $activity, array $details, array $teams): Activity
    {
        return DB::transaction(function () use ($activity, $details, $teams): Activity {
            $activity = $activity === null ? new Activity : $this->lock($activity->id);
            $before = $activity->exists ? $this->describe($activity) : null;
            $done = in_array($details['status'], [ActivityStatus::Ongoing->value, ActivityStatus::Completed->value], true);
            $type = ActivityType::query()->findOrFail((int) $details['activity_type_id']);

            Refuse::when($done && $details['starts_on'] > today()->toDateString(), 'status', __('The activity has not started yet.'));
            Refuse::when(! $type->is_active && $type->id !== $activity->getAttribute('activity_type_id'), 'activity_type_id', __('This is inactive now. Choose another one.'));
            Refuse::when($activity->exists && $details['starts_on'] > today()->toDateString() && $activity->places()->whereNotNull('participated')->exists(), 'starts_on', __('It is already recorded who took part, so the activity cannot start later than today.'));
            $activity->fill($details)->save();
            $activity->teams()->sync(array_map(fn (bool $isResponsible): array => ['is_responsible' => $isResponsible], $teams));

            $after = $this->describe($activity->refresh());
            $changed = $before === null ? $after : array_filter($after, fn (mixed $value, string $name): bool => $value !== $before[$name], ARRAY_FILTER_USE_BOTH);

            if ($changed !== []) {
                $this->log($before === null ? 'created' : 'updated', $activity, $before === null ? null : array_intersect_key($before, $changed), $changed);
            }

            return $activity;
        });
    }

    /** Waits for the ledger, so no expense is linked meanwhile (rule V4). */
    public function delete(Activity $activity): void
    {
        $files = $this->ledger->change(function () use ($activity): array {
            $activity = $this->lock($activity->id);
            Refuse::when($activity->transactions()->exists(), 'activity', __('This activity has expenses, so it can only be cancelled.'));
            $files = $activity->attachments()->pluck('path')->all();
            $this->log('deleted', $activity, $this->describe($activity));
            $activity->teams()->detach();
            $activity->places()->delete();
            $activity->attachments()->delete();
            $activity->delete();

            return $files;
        });
        Storage::delete($files);
    }

    /** Adds one member, or everyone who is in a team now. Whoever is in the activity already stays as they are. */
    public function add(Activity $activity, ?Member $member, ?Team $team, ?string $duty): int
    {
        return DB::transaction(function () use ($activity, $member, $team, $duty): int {
            $ids = $member === null ? $team?->places()->open()->pluck('member_id')->all() ?? [] : [$member->id];
            // Members before the activity, as everywhere.
            $members = Member::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            $activity = $this->lock($activity->id);
            $isPast = $activity->starts_on->toDateString() < today()->toDateString();
            // People who helped earlier may have left the foundation since.
            $fits = fn (Member $member): bool => $isPast ? $member->status->wasAccepted() : $member->status === MemberStatus::Active;
            $there = $activity->places()->pluck('member_id')->all();
            $new = $members->filter($fits)->reject(fn (Member $member): bool => in_array($member->id, $there, true));

            if ($member !== null) {
                Refuse::when(in_array($member->id, $there, true), 'member_id', __('This member is already in the activity.'));
                Refuse::when($new->isEmpty(), 'member_id', __('Only an active member can be chosen.'));
            }

            Refuse::when($new->isEmpty(), 'team_id', __('Everyone in this team is already in the activity.'));

            foreach ($new as $person) {
                $activity->places()->create(['member_id' => $person->id, 'duty' => $duty]);
            }

            $this->log('people_added', $activity, null, array_filter(['members' => $new->map->auditLabel()->values()->all(), 'duty' => $duty]));

            return $new->count();
        });
    }

    /** @param  array<int, array{duty: string|null, participated: bool|null}>  $people  By the id of their place. Others stay as they are. */
    public function recordParticipation(Activity $activity, array $people): void
    {
        DB::transaction(function () use ($activity, $people): void {
            $activity = $this->lock($activity->id);
            $places = $activity->places()->with('member')->orderBy('id')->get()->keyBy('id');
            $marked = array_filter($people, fn (array $person): bool => $person['participated'] !== null);
            $changed = [];

            Refuse::when(array_diff_key($people, $places->all()) !== [], 'people', __('The list has changed. Reload the page.'));
            Refuse::when($marked !== [] && $activity->starts_on->toDateString() > today()->toDateString(), 'people', __('The activity has not started yet.'));

            foreach ($people as $id => $person) {
                $place = $places->get($id);

                if ($place === null || ! $place->fill($person)->isDirty()) {
                    continue;
                }

                $name = $place->member->auditLabel();

                if ($place->isDirty('participated')) {
                    $changed[match ($place->participated) {
                        true => 'took_part', false => 'did_not_take_part', null => 'not_marked'
                    }][] = $name;
                }

                if ($place->isDirty('duty')) {
                    $changed['duty'][] = "{$name}: ".($place->duty ?? '–');
                }

                $place->save();
            }

            if ($changed !== []) {
                $this->log('participation_recorded', $activity, null, $changed);
            }
        });
    }

    public function remove(ActivityMember $place): void
    {
        DB::transaction(function () use ($place): void {
            $activity = $this->lock($place->activity_id);
            $place = ActivityMember::query()->with('member')->findOrFail($place->id);
            Refuse::when($place->participated === true, 'person', __('This member took part, so they stay in the list.'));
            $place->delete();
            $this->log('person_removed', $activity, ['member' => $place->member->auditLabel(), 'duty' => $place->duty]);
        });
    }

    /** @param  array<int, UploadedFile>  $files */
    public function attach(Activity $activity, array $files): void
    {
        DB::transaction(function () use ($activity, $files): void {
            $activity = $this->lock($activity->id);

            foreach ($files as $file) {
                $name = Str::limit($file->getClientOriginalName(), 200, '');
                $activity->attachments()->create(['path' => $file->store("activities/{$activity->id}"), 'original_name' => $name, 'mime' => $file->getMimeType(), 'size' => $file->getSize()]);
                $this->log('document_added', $activity, null, ['document' => $name]);
            }
        });
    }

    public function detach(Activity $activity, ActivityAttachment $file): void
    {
        DB::transaction(function () use ($activity, $file): void {
            $file->delete();
            $this->log('document_deleted', $activity, ['document' => $file->original_name]);
        });
        Storage::delete($file->path);
    }

    /** Before any other read, or MySQL keeps showing this transaction what was there before the wait. */
    private function lock(int $id): Activity
    {
        return Activity::query()->lockForUpdate()->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function describe(Activity $activity): array
    {
        $activity->load('type', 'teams');

        return [
            ...$activity->only(['name', 'description', 'location', 'estimated_budget', 'notes']),
            'activity_type' => $activity->type->name_bn,
            'starts_on' => $activity->starts_on->toDateString(),
            'ends_on' => $activity->ends_on?->toDateString(),
            'status' => $activity->status->value,
            'teams' => $activity->teams->sortBy('id')->pluck('name_bn')->values()->all(),
            'responsible_teams' => $activity->teams->sortBy('id')->where('pivot.is_responsible', true)->pluck('name_bn')->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function log(string $event, Activity $activity, ?array $old = null, ?array $new = null): void
    {
        Audit::write($event, 'activities', $activity, $activity->auditLabel(), $old, $new);
    }
}
