<?php

namespace App\Http\Controllers;

use App\Enums\Ability;
use App\Enums\ActivityStatus;
use App\Http\Requests\TransactionRequest;
use App\Models\Activity;
use App\Models\ActivityAttachment;
use App\Models\ActivityMember;
use App\Models\ActivityType;
use App\Models\AuditLog;
use App\Models\Member;
use App\Models\Team;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Activities;
use App\Support\Digits;
use App\Support\Money;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityController extends Controller
{
    public function __construct(private readonly Activities $activities) {}

    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim($request->string('search')->toString()),
            'type' => $request->integer('type') > 0 ? (string) $request->integer('type') : '',
            'status' => ActivityStatus::tryFrom($request->string('status')->toString())->value ?? '',
        ];

        return Inertia::render('Activities/Index', [
            'activities' => Activity::query()->select('activities.*')->withSpent()->with('type', 'teams')
                ->when($filters['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereLike('name', "%{$filters['search']}%")->orWhereLike('location', "%{$filters['search']}%")))
                ->when($filters['type'] !== '', fn (Builder $query) => $query->where('activity_type_id', $filters['type']))
                ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
                ->latest('starts_on')->latest('id')->paginate(20)->withQueryString()->through($this->details(...)),
            'filters' => $filters,
            'types' => $this->types(),
            'teams' => $this->teams(),
        ]);
    }

    public function show(Activity $activity, #[CurrentUser] User $user): Response
    {
        $activity = Activity::query()->select('activities.*')->withSpent()->with('type', 'teams')->findOrFail($activity->id);
        $sees = $user->can(Ability::BeneficiariesView->value);

        return Inertia::render('Activities/Show', [
            'activity' => $this->details($activity),
            'people' => $activity->places()->with('member')->get()->sortBy('member.member_no')->map(fn (ActivityMember $place): array => [
                'id' => $place->id, 'member' => $place->member->summary(), 'duty' => $place->duty, 'participated' => $place->participated,
            ])->values(),
            'files' => $activity->attachments()->oldest('id')->get()->map(fn (ActivityAttachment $file): array => [...$file->only(['id', 'mime', 'size']), 'name' => $file->original_name]),
            // The total is for everyone who sees the activity, but the entries are not.
            'expenses' => $user->can(Ability::TransactionsView->value)
                ? $activity->transactions()->whereIn('status', ['draft', 'posted', 'reversed'])->with(Transaction::NAMES)->latest('transaction_date')->latest('id')->limit(100)->get()->map(fn (Transaction $entry): array => $entry->summary($sees))
                : null,
            'has_expenses' => $activity->transactions()->exists(),
            'types' => $this->types(),
            'teams' => $this->teams(),
            'history' => AuditLog::query()->with('user:id,name')->where('subject_type', 'Activity')->where('subject_id', $activity->id)->latest('id')->limit(30)->get()->map(fn (AuditLog $log): array => [
                'id' => $log->id, 'event' => $log->event, 'at' => $log->created_at->toIso8601String(), 'by' => $log->user?->name,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$details, $teams] = $this->input($request);

        return to_route('activities.show', $this->activities->save(null, $details, $teams))->with('success', __('The activity has been saved. Add the people now.'));
    }

    public function update(Request $request, Activity $activity): RedirectResponse
    {
        [$details, $teams] = $this->input($request);
        $this->activities->save($activity, $details, $teams);

        return back()->with('success', __('The activity has been saved.'));
    }

    public function destroy(Activity $activity): RedirectResponse
    {
        $this->activities->delete($activity);

        return to_route('activities.index')->with('success', __('The activity has been deleted.'));
    }

    public function add(Request $request, Activity $activity): RedirectResponse
    {
        $input = $request->validate([
            'member_id' => ['nullable', 'required_without:team_id', 'integer', 'exists:members,id'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'duty' => ['nullable', 'string', 'max:150'],
        ]);
        $member = isset($input['member_id']) ? Member::query()->findOrFail($input['member_id']) : null;
        $team = $member === null ? Team::query()->findOrFail($input['team_id']) : null;
        $count = $this->activities->add($activity, $member, $team, $input['duty'] ?? null);

        return back()->with('success', __(':count people have been added.', ['count' => Digits::show($count)]));
    }

    public function participation(Request $request, Activity $activity): RedirectResponse
    {
        $input = $request->validate([
            'people' => ['required', 'array', 'max:1000'],
            'people.*.id' => ['required', 'integer', 'distinct'],
            'people.*.duty' => ['nullable', 'string', 'max:150'],
            'people.*.participated' => ['nullable', 'boolean'],
        ]);
        $people = [];

        foreach ($input['people'] as $person) {
            $people[(int) $person['id']] = ['duty' => $person['duty'] ?? null, 'participated' => isset($person['participated']) ? (bool) $person['participated'] : null];
        }

        $this->activities->recordParticipation($activity, $people);

        return back()->with('success', __('The participation has been saved.'));
    }

    public function remove(Activity $activity, ActivityMember $place): RedirectResponse
    {
        $this->activities->remove($place);

        return back()->with('success', __('The member has been removed from the activity.'));
    }

    public function attach(Request $request, Activity $activity): RedirectResponse
    {
        $request->validate(['files' => ['required', 'array', 'max:10'], 'files.*' => TransactionRequest::FILE]);
        $this->activities->attach($activity, $request->file('files'));

        return back()->with('success', __('The files have been added.'));
    }

    public function file(Activity $activity, ActivityAttachment $attachment): StreamedResponse
    {
        abort_unless(Storage::exists($attachment->path), 404);
        $extension = pathinfo($attachment->path, PATHINFO_EXTENSION);

        return Storage::response($attachment->path, "{$activity->code()}-{$attachment->id}.{$extension}", ['Content-Type' => $attachment->mime, 'Cache-Control' => 'private, no-store']);
    }

    public function detach(Activity $activity, ActivityAttachment $attachment): RedirectResponse
    {
        $this->activities->detach($activity, $attachment);

        return back()->with('success', __('The file has been deleted.'));
    }

    /** @return array{array<string, mixed>, array<int, bool>} */
    private function input(Request $request): array
    {
        $request->merge(['estimated_budget' => Money::clean($request->string('estimated_budget')->toString())]);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'activity_type_id' => ['required', 'integer', 'exists:activity_types,id'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after:1900-01-01'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'location' => ['nullable', 'string', 'max:200'],
            'estimated_budget' => ['nullable', 'string', 'regex:'.Money::ZERO_OR_MORE],
            'status' => ['required', Rule::enum(ActivityStatus::class)],
            'description' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'teams' => ['present', 'array'],
            'teams.*' => ['integer', 'distinct', 'exists:teams,id'],
            'responsible_teams' => ['present', 'array'],
            'responsible_teams.*' => ['integer', 'distinct'],
        ], ['estimated_budget.regex' => __('Write an amount with at most two decimals.')]);
        $responsible = array_map(intval(...), $input['responsible_teams']);
        $teams = [];

        // A responsible team works in the activity too.
        foreach (Team::query()->whereKey([...$input['teams'], ...$responsible])->pluck('id') as $id) {
            $teams[(int) $id] = in_array((int) $id, $responsible, true);
        }

        return [Arr::except($input, ['teams', 'responsible_teams']), $teams];
    }

    /** @return array<string, mixed> */
    private function details(Activity $activity): array
    {
        return [
            ...$activity->only(['id', 'name', 'description', 'location', 'notes', 'activity_type_id', 'estimated_budget']),
            'code' => $activity->code(),
            'type' => $activity->type->named(),
            'starts_on' => $activity->starts_on->toDateString(),
            'ends_on' => $activity->ends_on?->toDateString(),
            'status' => $activity->status->value,
            'spent' => $activity->spent(),
            'over_budget' => $activity->isOverBudget(),
            'teams' => $activity->teams->sortBy('id')->map(fn (Team $team): array => [
                'id' => $team->id, 'name' => $team->name_en ?? $team->name_bn, 'name_bn' => $team->name_bn, 'is_responsible' => (bool) $team->getRelation('pivot')->getAttribute('is_responsible'),
            ])->values()->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function types(): array
    {
        return array_values(ActivityType::query()->inOrder()->get()->map(fn (ActivityType $type): array => ['id' => $type->id, 'is_active' => $type->is_active, ...$type->named()])->all());
    }

    /** @return list<array<string, mixed>> */
    private function teams(): array
    {
        return array_values(Team::query()->orderBy('name_bn')->get()->map(fn (Team $team): array => [
            'id' => $team->id, 'name' => $team->name_en ?? $team->name_bn, 'name_bn' => $team->name_bn, 'is_active' => $team->status->value !== 'inactive',
        ])->all());
    }
}
