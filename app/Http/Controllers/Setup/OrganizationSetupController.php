<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\ActivityType;
use App\Models\CommitteeMember;
use App\Models\MemberType;
use App\Models\Position;
use App\Services\Settings;
use App\Support\Refuse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Member types, committee positions, activity types and the rules for teams, on one page. */
class OrganizationSetupController extends Controller
{
    public function __construct(private readonly Settings $settings) {}

    public function show(): Response
    {
        $common = ['id', 'name_bn', 'name_en', 'sort_order', 'is_active'];

        return Inertia::render('Setup/Organization', [
            'types' => MemberType::query()->orderBy('sort_order')->orderBy('id')->get()->map(fn (MemberType $type): array => [...$type->only($common), 'is_used' => $type->isUsed()]),
            'positions' => Position::query()->orderBy('sort_order')->orderBy('id')->get()
                ->map(fn (Position $position): array => [...$position->only([...$common, 'duty', 'is_exclusive', 'can_combine']), 'is_used' => $position->isUsed()]),
            'activity_types' => ActivityType::query()->inOrder()->get()->map(fn (ActivityType $type): array => [...$type->only($common), 'is_used' => $type->isUsed()]),
            'teams' => $this->settings->get(Settings::TEAMS),
        ]);
    }

    public function storeType(Request $request): RedirectResponse
    {
        MemberType::create($this->input($request, 'member_types'));

        return $this->saved();
    }

    public function updateType(Request $request, MemberType $type): RedirectResponse
    {
        $type->update($this->input($request, 'member_types', $type->id));

        return $this->saved();
    }

    public function destroyType(MemberType $type): RedirectResponse
    {
        return $this->destroy($type);
    }

    public function storePosition(Request $request): RedirectResponse
    {
        Position::create($this->positionInput($request));

        return $this->saved();
    }

    public function updatePosition(Request $request, Position $position): RedirectResponse
    {
        $input = $this->positionInput($request, $position->id);
        $shared = CommitteeMember::query()->open()->where('position_id', $position->id)->groupBy('committee_id')->havingRaw('count(*) > 1')->select('committee_id')->exists();
        Refuse::when($input['is_exclusive'] && $shared, 'is_exclusive', __('Several people in one committee hold this position now.'));
        $position->update($input);

        return $this->saved();
    }

    public function destroyPosition(Position $position): RedirectResponse
    {
        return $this->destroy($position);
    }

    public function storeActivityType(Request $request): RedirectResponse
    {
        ActivityType::create($this->input($request, 'activity_types'));

        return $this->saved();
    }

    public function updateActivityType(Request $request, ActivityType $type): RedirectResponse
    {
        $type->update($this->input($request, 'activity_types', $type->id));

        return $this->saved();
    }

    public function destroyActivityType(ActivityType $type): RedirectResponse
    {
        return $this->destroy($type);
    }

    public function updateTeams(Request $request): RedirectResponse
    {
        $request->validate(['default_size' => ['required', 'integer', 'min:1', 'max:500'], 'allow_several' => ['required', 'boolean']]);
        DB::transaction(fn () => $this->settings->put(Settings::TEAMS, [
            'default_size' => $request->integer('default_size'), 'allow_several' => $request->boolean('allow_several'),
        ]));

        return $this->saved();
    }

    /** @return array<string, mixed> */
    private function positionInput(Request $request, ?int $id = null): array
    {
        return [
            ...$this->input($request, 'positions', $id),
            ...$request->validate(['duty' => ['nullable', 'string', 'max:500']]),
            ...array_map(boolval(...), $request->validate(['is_exclusive' => ['required', 'boolean'], 'can_combine' => ['required', 'boolean']])),
        ];
    }

    /** @return array<string, mixed> */
    private function input(Request $request, string $table, ?int $id = null): array
    {
        return $request->validate([
            'name_bn' => ['required', 'string', 'max:100', Rule::unique($table, 'name_bn')->ignore($id)],
            'name_en' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    private function destroy(MemberType|Position|ActivityType $item): RedirectResponse
    {
        Refuse::when($item->isUsed(), 'item', __('This is in use, so it can only be made inactive.'));
        $item->delete();

        return back()->with('success', __('Deleted.'));
    }

    private function saved(): RedirectResponse
    {
        return back()->with('success', __('Saved.'));
    }
}
