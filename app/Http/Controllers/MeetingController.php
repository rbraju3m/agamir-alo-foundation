<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Enums\CommitteeStatus;
use App\Enums\MeetingStatus;
use App\Models\Committee;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\Member;
use App\Services\Meetings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MeetingController extends Controller
{
    public function __construct(private readonly Meetings $meetings) {}

    public function index(Request $request): Response
    {
        $committee = $request->integer('committee') > 0 ? (string) $request->integer('committee') : '';
        $reminders = Meetings::reminders()->orderByDesc('held_on')->get(['id', 'meeting_id', 'member_id', 'committee_id', 'held_on']);
        $members = Member::query()->whereKey($reminders->pluck('member_id')->unique()->all())->get()->keyBy('id');
        $committees = Committee::query()->where('status', '!=', CommitteeStatus::Draft)->orderByRaw("field(status, 'active', 'ended')")->latest('starts_on')->get()->keyBy('id');

        return Inertia::render('Meetings/Index', [
            'meetings' => Meeting::query()->with('committee')->withCount([
                'attendances as present' => fn (Builder $query) => $query->where('status', AttendanceStatus::Present),
                'attendances as people',
            ])->when($committee !== '', fn (Builder $query) => $query->where('committee_id', $committee))
                ->latest('held_on')->latest('id')->paginate(20)->withQueryString()->through(fn (Meeting $meeting): array => [
                    ...$this->details($meeting), 'present' => (int) $meeting->getAttribute('present'), 'people' => (int) $meeting->getAttribute('people'),
                ]),
            'filters' => ['committee' => $committee],
            'committees' => $committees->map($this->committee(...))->values(),
            'reminders' => $reminders->map(fn (object $mark): array => [
                'id' => $mark->id, 'meeting_id' => $mark->meeting_id, 'held_on' => $mark->held_on,
                'member' => $members[$mark->member_id]->summary(), 'committee' => $this->committee($committees[$mark->committee_id]),
            ]),
        ]);
    }

    public function show(Meeting $meeting): Response
    {
        $marks = $meeting->attendances()->get()->keyBy('member_id');

        return Inertia::render('Meetings/Show', [
            'meeting' => $this->details($meeting->load('committee')),
            'people' => $this->meetings->people($meeting)->map(function (Member $member) use ($marks): array {
                $mark = $marks->get($member->id);

                return [
                    'member' => $member->summary(), 'attendance_id' => $mark?->id, 'status' => $mark?->status->value,
                    'explanation' => $mark?->explanation, 'explained_on' => $mark?->explained_on?->toDateString(),
                ];
            }),
            'reminders' => Meetings::reminders()->where('meeting_id', $meeting->id)->pluck('id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $this->input($request, ['committee_id' => ['required', 'integer', 'exists:committees,id']]);
        $committee = Committee::query()->findOrFail($input['committee_id']);
        unset($input['committee_id'], $input['status']);

        return to_route('meetings.show', $this->meetings->plan($committee, $input))->with('success', __('The meeting has been saved.'));
    }

    public function update(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->meetings->update($meeting, $this->input($request));

        return back()->with('success', __('The meeting has been saved.'));
    }

    public function attendance(Request $request, Meeting $meeting): RedirectResponse
    {
        $input = $request->validate([
            'marks' => ['required', 'array', 'max:500'],
            'marks.*.member_id' => ['required', 'integer', 'distinct'],
            'marks.*.status' => ['required', Rule::enum(AttendanceStatus::class)],
        ]);
        $this->meetings->recordAttendance($meeting, array_column($input['marks'], 'status', 'member_id'));

        return back()->with('success', __('The attendance has been saved.'));
    }

    public function explain(Request $request, Meeting $meeting, MeetingAttendance $attendance): RedirectResponse
    {
        $input = $request->validate(['explanation' => ['required', 'string', 'max:1000'], 'explained_on' => ['required', 'date_format:Y-m-d']]);
        $this->meetings->explain($attendance, $input['explanation'], $input['explained_on']);

        return back()->with('success', __('The explanation has been saved.'));
    }

    /**
     * @param  array<string, list<string>>  $more
     * @return array<string, mixed>
     */
    private function input(Request $request, array $more = []): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'held_on' => ['required', 'date_format:Y-m-d'],
            'place' => ['nullable', 'string', 'max:200'],
            'minutes' => ['nullable', 'string', 'max:20000'],
            'status' => ['sometimes', Rule::in([MeetingStatus::Planned->value, MeetingStatus::Cancelled->value])],
            ...$more,
        ]);
    }

    /** @return array<string, mixed> */
    private function details(Meeting $meeting): array
    {
        return [
            ...$meeting->only(['id', 'title', 'place', 'minutes']),
            'held_on' => $meeting->held_on->toDateString(),
            'status' => $meeting->status->value,
            'committee' => $this->committee($meeting->committee),
        ];
    }

    /** @return array{id: int, name: string, name_bn: string, is_active: bool} */
    private function committee(Committee $committee): array
    {
        return ['id' => $committee->id, 'name' => $committee->name_en ?? $committee->name_bn, 'name_bn' => $committee->name_bn, 'is_active' => $committee->status === CommitteeStatus::Active];
    }
}
