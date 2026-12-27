<?php

namespace App\Http\Controllers;

use App\Enums\CommitteeStatus;
use App\Enums\CommitteeType;
use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Models\Member;
use App\Models\Position;
use App\Services\Committees;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CommitteeController extends Controller
{
    public function __construct(private readonly Committees $committees) {}

    public function index(): Response
    {
        return Inertia::render('Committees/Index', [
            'committees' => Committee::query()->withCount(['places as people' => fn ($places) => $places->select(DB::raw('count(distinct member_id)'))])
                ->orderByRaw("field(status, 'active', 'draft', 'ended')")->latest('starts_on')->latest('id')->get()
                ->map(fn (Committee $committee): array => [...$this->details($committee), 'people' => (int) $committee->getAttribute('people')]),
        ]);
    }

    public function show(Committee $committee): Response
    {
        $places = $committee->places()->with('member', 'position')->get()
            ->sortBy(fn (CommitteeMember $place): array => [$place->position->sort_order, $place->position_id, $place->started_on->toDateString(), $place->id])
            ->map(fn (CommitteeMember $place): array => [
                'id' => $place->id,
                'member' => $place->member->summary(),
                'position' => $this->position($place->position),
                'started_on' => $place->started_on->toDateString(),
                'ended_on' => $place->ended_on?->toDateString(),
                'end_reason' => $place->end_reason,
                'notes' => $place->notes,
            ])->values();

        return Inertia::render('Committees/Show', [
            'committee' => $this->details($committee),
            'places' => $places,
            'positions' => Position::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()->map($this->position(...)),
            // Starting this one ends that one, so the page can say so.
            'will_end' => $committee->status === CommitteeStatus::Draft && $committee->type === CommitteeType::Executive
                ? Committee::query()->where('type', CommitteeType::Executive)->where('status', CommitteeStatus::Active)->first(['name_bn', 'name_en'])?->only(['name_bn', 'name_en'])
                : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $committee = Committee::create([...$this->input($request), 'status' => CommitteeStatus::Draft]);

        return to_route('committees.show', $committee)->with('success', __('The committee has been saved as a draft. Add its members now.'));
    }

    public function update(Request $request, Committee $committee): RedirectResponse
    {
        $this->committees->update($committee, $this->input($request));

        return back()->with('success', __('The committee has been saved.'));
    }

    public function destroy(Committee $committee): RedirectResponse
    {
        $this->committees->deleteDraft($committee);

        return to_route('committees.index')->with('success', __('The draft has been deleted.'));
    }

    public function start(Committee $committee): RedirectResponse
    {
        $this->committees->start($committee);

        return back()->with('success', __('The committee has been started.'));
    }

    public function end(Request $request, Committee $committee): RedirectResponse
    {
        $input = $this->ending($request);
        $this->committees->end($committee, $input['ended_on'], $input['reason'] ?? null);

        return back()->with('success', __('The committee has ended. It stays in the history.'));
    }

    public function assign(Request $request, Committee $committee): RedirectResponse
    {
        $input = $request->validate([
            'member_id' => ['required', 'integer', 'exists:members,id'],
            'position_id' => ['required', 'integer', Rule::exists('positions', 'id')->where('is_active', true)],
            'started_on' => ['required', 'date_format:Y-m-d'],
            'ended_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $member = Member::query()->findOrFail($input['member_id']);
        unset($input['member_id']);
        $this->committees->assign($committee, $member, $input);

        return back()->with('success', __('The member has been added to the committee.'));
    }

    public function changePosition(Request $request, Committee $committee, CommitteeMember $place): RedirectResponse
    {
        $input = $request->validate(['position_id' => ['required', 'integer', Rule::exists('positions', 'id')->where('is_active', true)]]);
        $this->committees->changePosition($place, Position::query()->findOrFail($input['position_id']));

        return back()->with('success', __('The position has been changed.'));
    }

    public function replace(Request $request, Committee $committee, CommitteeMember $place): RedirectResponse
    {
        $input = $request->validate(['member_id' => ['required', 'integer', 'exists:members,id'], ...$this->endingRules()]);
        $this->committees->replace($place, Member::query()->findOrFail($input['member_id']), $input['ended_on'], $input['reason'] ?? null);

        return back()->with('success', __('The position has a new holder.'));
    }

    public function endPlace(Request $request, Committee $committee, CommitteeMember $place): RedirectResponse
    {
        $input = $this->ending($request);
        $this->committees->endPlace($place, $input['ended_on'], $input['reason'] ?? null);

        return back()->with('success', __('The assignment has ended. It stays in the history.'));
    }

    public function removePlace(Committee $committee, CommitteeMember $place): RedirectResponse
    {
        $this->committees->removeFromDraft($place);

        return back()->with('success', __('Removed from the draft.'));
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        return $request->validate([
            'name_bn' => ['required', 'string', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'type' => ['required', Rule::enum(CommitteeType::class)],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after:1900-01-01'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'description' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** @return array{ended_on: string, reason?: string|null} */
    private function ending(Request $request): array
    {
        return $request->validate($this->endingRules());
    }

    /** @return array<string, list<string>> */
    private function endingRules(): array
    {
        return ['ended_on' => ['required', 'date_format:Y-m-d'], 'reason' => ['nullable', 'string', 'max:250']];
    }

    /** @return array<string, mixed> */
    private function details(Committee $committee): array
    {
        return [
            ...$committee->only(['id', 'name_bn', 'name_en', 'description', 'notes']),
            'name' => $committee->name_en ?? $committee->name_bn,
            'type' => $committee->type->value,
            'status' => $committee->status->value,
            'starts_on' => $committee->starts_on->toDateString(),
            'ends_on' => $committee->ends_on?->toDateString(),
        ];
    }

    /** @return array{id: int, name: string, name_bn: string, duty: string|null, is_exclusive: bool} */
    private function position(Position $position): array
    {
        return [
            'id' => $position->id, 'name' => $position->name_en ?? $position->name_bn, 'name_bn' => $position->name_bn,
            'duty' => $position->duty, 'is_exclusive' => $position->is_exclusive,
        ];
    }
}
