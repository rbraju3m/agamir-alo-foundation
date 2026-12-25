<?php

namespace App\Http\Controllers;

use App\Models\AdvisoryAssignment;
use App\Models\Member;
use App\Services\Advisors;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdvisorController extends Controller
{
    public function __construct(private readonly Advisors $advisors) {}

    public function index(): Response
    {
        $assignments = AdvisoryAssignment::query()->with('member')->orderBy('started_on')->orderBy('id')->get()
            ->map(fn (AdvisoryAssignment $assignment): array => [
                'id' => $assignment->id,
                'member' => $assignment->member->summary(),
                'designation' => $assignment->designation,
                'started_on' => $assignment->started_on->toDateString(),
                'ended_on' => $assignment->ended_on?->toDateString(),
                'end_reason' => $assignment->end_reason,
                'notes' => $assignment->notes,
            ]);

        return Inertia::render('Advisors/Index', [
            'current' => $assignments->whereNull('ended_on')->values(),
            'former' => $assignments->whereNotNull('ended_on')->sortByDesc('ended_on')->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'member_id' => ['required', 'integer', 'exists:members,id'],
            'designation' => ['required', 'string', 'max:150'],
            'started_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'ended_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:started_on', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $member = Member::query()->findOrFail($input['member_id']);
        unset($input['member_id']);
        $this->advisors->assign($member, $input);

        return back()->with('success', __('The advisor has been added.'));
    }

    public function update(Request $request, AdvisoryAssignment $advisor): RedirectResponse
    {
        $this->advisors->update($advisor, $request->validate([
            'designation' => ['required', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]));

        return back()->with('success', __('The advisor has been saved.'));
    }

    public function end(Request $request, AdvisoryAssignment $advisor): RedirectResponse
    {
        $input = $request->validate(['ended_on' => ['required', 'date_format:Y-m-d'], 'reason' => ['nullable', 'string', 'max:250']]);
        $this->advisors->end($advisor, $input['ended_on'], $input['reason'] ?? null);

        return back()->with('success', __('The assignment has ended. It stays in the history.'));
    }
}
