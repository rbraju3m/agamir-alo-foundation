<?php

namespace App\Http\Controllers;

use App\Enums\MemberStatus;
use App\Enums\TeamRole;
use App\Enums\TeamStatus;
use App\Models\Member;
use App\Models\Team;
use App\Models\TeamMember;
use App\Services\Settings;
use App\Services\Teams;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function __construct(private readonly Teams $teams) {}

    public function index(Settings $settings): Response
    {
        $teams = Team::query()->with(['places' => fn ($places) => $places->open()->with('member')])
            ->orderByRaw("field(status, 'active', 'forming', 'inactive')")->orderBy('name_bn')->get()
            ->map(function (Team $team): array {
                $leader = $team->places->firstWhere('role', TeamRole::Leader)?->member;

                return [
                    ...$this->details($team),
                    'people' => $team->places->count(),
                    'leader' => $leader?->summary(),
                    // Rules T2 and T6.
                    'incomplete' => $team->status !== TeamStatus::Inactive && $team->places->count() < $team->size,
                    'without_leader' => $team->status !== TeamStatus::Inactive && $leader?->status !== MemberStatus::Active,
                ];
            });

        return Inertia::render('Teams/Index', [
            'teams' => $teams,
            'people' => TeamMember::query()->open()->distinct()->count('member_id'),
            'default_size' => $settings->get(Settings::TEAMS)['default_size'],
        ]);
    }

    public function show(Team $team): Response
    {
        return Inertia::render('Teams/Show', [
            'team' => $this->details($team),
            'places' => $team->places()->with('member')->orderByRaw("field(role, 'leader', 'member')")->orderBy('started_on')->orderBy('id')->get()
                ->map(fn (TeamMember $place): array => [
                    'id' => $place->id,
                    'member' => $place->member->summary(),
                    'role' => $place->role->value,
                    'started_on' => $place->started_on->toDateString(),
                    'ended_on' => $place->ended_on?->toDateString(),
                    'end_reason' => $place->end_reason,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $team = Team::create([...$this->input($request), 'status' => TeamStatus::Forming]);

        return to_route('teams.show', $team)->with('success', __('The team has been added. Add its people now.'));
    }

    public function update(Request $request, Team $team): RedirectResponse
    {
        $this->teams->update($team, $this->input($request, $team));

        return back()->with('success', __('The team has been saved.'));
    }

    public function assign(Request $request, Team $team): RedirectResponse
    {
        $input = $request->validate([
            'member_id' => ['required', 'integer', 'exists:members,id'],
            'role' => ['required', Rule::enum(TeamRole::class)],
            'started_on' => ['required', 'date_format:Y-m-d'],
        ]);
        $this->teams->assign($team, Member::query()->findOrFail($input['member_id']), TeamRole::from($input['role']), $input['started_on']);

        return back()->with('success', __('The member has been added to the team.'));
    }

    public function changeLeader(Request $request, Team $team): RedirectResponse
    {
        $input = $request->validate([
            'member_id' => ['required', 'integer', 'exists:members,id'],
            'started_on' => ['required', 'date_format:Y-m-d'],
            'old_stays' => ['required', 'boolean'],
        ]);
        $this->teams->changeLeader($team, Member::query()->findOrFail($input['member_id']), $input['started_on'], $request->boolean('old_stays'));

        return back()->with('success', __('The team has a new leader.'));
    }

    public function endPlace(Request $request, Team $team, TeamMember $place): RedirectResponse
    {
        $input = $this->ending($request);
        $this->teams->remove($place, $input['ended_on'], $input['reason'] ?? null);

        return back()->with('success', __('The assignment has ended. It stays in the history.'));
    }

    public function activate(Team $team): RedirectResponse
    {
        $this->teams->activate($team);

        return back()->with('success', __('The team is active.'));
    }

    public function deactivate(Request $request, Team $team): RedirectResponse
    {
        $input = $this->ending($request);
        $this->teams->deactivate($team, $input['ended_on'], $input['reason'] ?? null);

        return back()->with('success', __('The team is inactive. Its history stays.'));
    }

    public function reopen(Team $team): RedirectResponse
    {
        $this->teams->reopen($team);

        return back()->with('success', __('The team is open again. Add its people now.'));
    }

    /** @return array<string, mixed> */
    private function input(Request $request, ?Team $team = null): array
    {
        return $request->validate([
            'name_bn' => ['required', 'string', 'max:150', Rule::unique('teams', 'name_bn')->ignore($team)],
            'name_en' => ['nullable', 'string', 'max:150'],
            'size' => ['required', 'integer', 'min:1', 'max:500'],
            'formed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'description' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    /** @return array{ended_on: string, reason?: string|null} */
    private function ending(Request $request): array
    {
        return $request->validate(['ended_on' => ['required', 'date_format:Y-m-d'], 'reason' => ['nullable', 'string', 'max:250']]);
    }

    /** @return array<string, mixed> */
    private function details(Team $team): array
    {
        return [
            ...$team->only(['id', 'name_bn', 'name_en', 'size', 'description', 'notes']),
            'name' => $team->name_en ?? $team->name_bn,
            'status' => $team->status->value,
            'formed_on' => $team->formed_on->toDateString(),
        ];
    }
}
