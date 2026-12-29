<?php

namespace App\Http\Controllers;

use App\Enums\Ability;
use App\Enums\MemberStatus;
use App\Http\Requests\MemberRequest;
use App\Models\ActivityMember;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\MemberStatusHistory;
use App\Models\MemberType;
use App\Models\MemberTypeHistory;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Access;
use App\Services\Audit;
use App\Services\Fees;
use App\Services\MemberRegister;
use App\Services\Responsibilities;
use App\Services\Settings;
use App\Support\Photo;
use App\Support\Sort;
use App\Support\Spreadsheet;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberController extends Controller
{
    public function __construct(private readonly MemberRegister $register) {}

    public function index(Request $request, #[CurrentUser] User $viewer): Response
    {
        $filters = $this->filters($request);
        $sort = Sort::asked($request, ['number', 'name', 'joined'], 'number');
        $column = match ($sort->column) {
            'name' => app()->getLocale() === 'en' ? 'coalesce(name_en, name_bn)' : 'name_bn',
            'joined' => 'joined_on',
            default => 'member_no',
        };

        return Inertia::render('Members/Index', [
            'members' => $this->filtered($filters)->reorder()->orderByRaw("{$column} {$sort->direction}")->orderBy('member_no')->with('type')->paginate(24)->withQueryString()->through(fn (Member $member): array => [
                ...$member->summary(),
                'mobile' => $member->mobile,
                'father_name' => $member->father_name,
                'joined_on' => $member->joined_on->toDateString(),
                'type' => $this->type($member->type),
            ]),
            'filters' => $filters,
            'sort' => $sort->value,
            'counts' => Member::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'types' => $this->types(),
            // Asked for when an approver checks who waits, one member after the other.
            'review' => Inertia::optional(fn (): ?array => $this->review($request, $viewer)),
            // For the pop-up that adds a member.
            'form' => $viewer->can(Ability::MembersCreate->value) ? ['types' => $this->types(true), 'next_number' => $this->register->nextNumber()] : null,
        ]);
    }

    /** For the field that finds a member. It answers with JSON, because it searches while someone types. */
    public function choices(Request $request, #[CurrentUser] User $viewer): JsonResponse
    {
        $members = Member::query()->search($request->string('search')->toString())
            ->when(! $request->boolean('all'), fn (Builder $query) => $query->where('status', MemberStatus::Active))
            ->orderBy('name_bn')->orderBy('id')->limit(20)->get();

        // Whoever adds users needs these to make a login account for a member.
        $contact = $request->boolean('contact') && $viewer->can(Ability::UsersManage->value);

        return response()->json($members->map(fn (Member $member): array => [...$member->summary(), ...($contact ? $member->only(['mobile', 'email']) : [])]));
    }

    public function store(MemberRequest $request): RedirectResponse
    {
        $details = $request->details();

        if ($request->hasFile('photo')) {
            $details['photo_path'] = Photo::store($request->file('photo'), 'members/photos');
        }

        $member = $this->register->add($details);

        return back()->with('success', __('The member has been added and waits for approval.'))->with('link', $request->user()?->can(Ability::MembersView->value) ? route('members.show', $member, false) : null);
    }

    public function show(Member $member, Responsibilities $responsibilities, Settings $settings, Access $access, Fees $fees, #[CurrentUser] User $viewer): Response
    {
        $member->load('type', 'user', 'approver', 'creator');
        $sensitive = $viewer->can(Ability::MembersSensitive->value);

        return Inertia::render('Members/Show', [
            'member' => [
                ...$this->details($member, $sensitive),
                'type' => $this->type($member->type),
                'has_nid' => $member->nid_hash !== null,
                'approved_by' => $member->approver?->name,
                'approved_at' => $member->approved_at?->toIso8601String(),
                'user' => $member->user?->name,
                'imported' => $member->import_batch_id !== null,
            ],
            // The login account of this member, for those who may see users.
            'login' => $viewer->can(Ability::UsersView->value) ? [
                'user' => $member->user === null ? null : $access->describe($viewer, $member->user),
                'roles' => $viewer->can(Ability::UsersManage->value) ? $access->roleChoices($viewer) : [],
            ] : null,
            'types' => $viewer->can(Ability::MembersUpdate->value) ? $this->types(true, $member->member_type_id) : [],
            'next_statuses' => array_column($member->status->next(), 'value'),
            'activities' => $viewer->can(Ability::ActivitiesView->value) ? $member->activityPlaces()->with('activity')->get()->sortByDesc('activity.starts_on')->take(20)->map(fn (ActivityMember $place): array => [
                'id' => $place->activity->id, 'name' => $place->activity->name, 'starts_on' => $place->activity->starts_on->toDateString(),
                'status' => $place->activity->status->value, 'duty' => $place->duty, 'participated' => $place->participated,
            ])->values() : null,
            'responsibilities' => $responsibilities->of($member),
            'past' => $responsibilities->past($member),
            'status_history' => $member->statusHistory()->with('changer')->latest('id')->get()->map(fn (MemberStatusHistory $change): array => [
                'id' => $change->id,
                'from' => $change->from_status?->value,
                'to' => $change->to_status->value,
                'on' => $change->effective_on->toDateString(),
                'reason' => $change->reason,
                'hearing_note' => $change->hearing_note,
                'by' => $change->changer?->name,
            ]),
            'type_history' => $member->typeHistory()->with('changer', 'toType')->latest('id')->get()->map(fn (MemberTypeHistory $change): array => [
                'id' => $change->id,
                'to' => $this->type($change->toType),
                'on' => $change->effective_on->toDateString(),
                'by' => $change->changer?->name,
            ]),
            // Money a member gave is shown only to those who may see the ledger.
            'contributions' => $viewer->can(Ability::TransactionsView->value) ? [
                'total' => (string) Transaction::query()->inLedger()->where('member_id', $member->id)->toBase()->selectRaw('coalesce(sum(effect), 0) as total')->value('total'),
                'entries' => Transaction::query()->inLedger()->where('member_id', $member->id)->with(Transaction::NAMES)->latest('transaction_date')->latest('id')->limit(10)->get()->map(fn (Transaction $entry): array => $entry->summary(false)),
            ] : null,
            'fees' => $viewer->can(Ability::FeesView->value)
                ? Fees::owed()->where('member_id', $member->id)->selectRaw('coalesce(sum(unpaid), 0) as owed, count(*) as months')->first() : null,
            'fee_months' => $viewer->can(Ability::FeesView->value) ? Fees::monthsOf($member, 12) : [],
            'may_pay' => $viewer->can(Ability::FeesCollect->value) && $fees->payers($member->id) !== [],
            'documents' => $sensitive ? $member->documents()->latest('id')->get()->map(fn (MemberDocument $document): array => [
                'id' => $document->id,
                'title' => $document->title,
                'mime' => $document->mime,
                'size' => $document->size,
                'added_at' => $document->created_at?->toIso8601String(),
            ]) : null,
        ]);
    }

    public function update(MemberRequest $request, Member $member): RedirectResponse
    {
        $details = $request->details();

        // An old photo stays on the disk, because the audit log refers to it.
        if ($request->hasFile('photo')) {
            $details['photo_path'] = Photo::store($request->file('photo'), 'members/photos');
        } elseif ($request->boolean('remove_photo')) {
            $details['photo_path'] = null;
        }

        $this->register->update($member, $details);

        return back()->with('success', __('The member has been saved.'));
    }

    public function approve(Request $request, Member $member, #[CurrentUser] User $by): RedirectResponse
    {
        return $this->decide($request, $member, $by, true);
    }

    public function reject(Request $request, Member $member, #[CurrentUser] User $by): RedirectResponse
    {
        return $this->decide($request, $member, $by, false);
    }

    public function changeStatus(Request $request, Member $member, #[CurrentUser] User $by): RedirectResponse
    {
        $input = $request->validate([
            'status' => ['required', Rule::enum(MemberStatus::class)],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:500'],
            'hearing_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->register->changeStatus($member, MemberStatus::from($input['status']), $input['effective_on'], $input['reason'] ?? null, $input['hearing_note'] ?? null, $by);

        return back()->with('success', __('The status has been changed.'));
    }

    public function photo(Member $member): StreamedResponse
    {
        abort_if($member->photo_path === null || ! Storage::exists($member->photo_path), 404);

        return Storage::response($member->photo_path, headers: ['Cache-Control' => 'private, max-age=86400']);
    }

    public function export(Request $request): StreamedResponse
    {
        $format = $request->validate(['format' => ['nullable', 'in:xlsx,csv']])['format'] ?? 'xlsx';
        $filters = $this->filters($request);
        $query = $this->filtered($filters)->with('type');
        $statuses = [
            'pending' => __('Pending'), 'active' => __('Active'), 'inactive' => __('Inactive'), 'suspended' => __('Suspended'),
            'resigned' => __('Resigned'), 'rejected' => __('Rejected'), 'deceased' => __('Deceased'),
        ];
        $english = app()->getLocale() === 'en';

        Audit::write('exported', 'members', null, __('Member list'), null, [...array_filter($filters), 'format' => $format, 'rows' => (clone $query)->count()]);

        // The NID is left out, because a downloaded file is no longer protected.
        return Spreadsheet::download('members-'.today()->toDateString(), $format, [
            __('SL'), __('Name in Bangla'), __('Name in English'), __("Father's name"), __("Mother's name"), __('Mobile number'), __('Email'),
            __('Present address'), __('Occupation'), __('Joined on'), __('Member type'), __('Status'),
        ], $query->lazy(500)->values()->map(fn (Member $member, int $index): array => [
            $index + 1, $member->name_bn, $member->name_en, $member->father_name, $member->mother_name, $member->mobile, $member->email,
            implode(', ', array_filter([$member->present_village, $member->present_post, $member->present_thana, $member->present_district])),
            $member->occupation, $member->joined_on->format('d/m/Y'),
            $english ? ($member->type->name_en ?? $member->type->name_bn) : $member->type->name_bn, $statuses[$member->status->value],
        ]));
    }

    private function decide(Request $request, Member $member, User $by, bool $approved): RedirectResponse
    {
        $input = $request->validate(['effective_on' => ['required', 'date_format:Y-m-d'], 'reason' => ['nullable', 'string', 'max:500']]);
        $this->register->decide($member, $approved, $input['effective_on'], $input['reason'] ?? null, $by);

        return back()->with('success', $approved ? __('The member has been approved.') : __('The application has been rejected.'));
    }

    /** @return array{search: string, status: string, type: string} */
    private function filters(Request $request): array
    {
        return [
            'search' => trim($request->string('search')->toString()),
            'status' => MemberStatus::tryFrom($request->string('status')->toString())->value ?? '',
            'type' => $request->integer('type') > 0 ? (string) $request->integer('type') : '',
        ];
    }

    /**
     * @param  array{search: string, status: string, type: string}  $filters
     * @return Builder<Member>
     */
    private function filtered(array $filters): Builder
    {
        return Member::query()->search($filters['search'])
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['type'] !== '', fn (Builder $query) => $query->where('member_type_id', $filters['type']))
            ->orderBy('member_no');
    }

    /**
     * What is needed to decide about someone who wants to become a member.
     *
     * @return array<string, mixed>|null
     */
    private function review(Request $request, User $viewer): ?array
    {
        $member = $viewer->can(Ability::MembersApprove->value) ? Member::query()->with('type', 'creator')->find($request->integer('review')) : null;

        return $member === null ? null : [
            ...$member->summary(),
            ...$member->only(['father_name', 'mother_name', 'mobile', 'occupation', 'notes', 'present_village', 'present_post', 'present_thana', 'present_district']),
            'type' => $this->type($member->type),
            'date_of_birth' => $member->date_of_birth?->toDateString(),
            'joined_on' => $member->joined_on->toDateString(),
            'has_nid' => $member->nid_hash !== null,
            'added_by' => $member->creator?->name,
            'added_at' => $member->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function details(Member $member, bool $sensitive): array
    {
        return [
            ...$member->only([
                'father_name', 'mother_name', 'mobile', 'alt_mobile', 'email', 'occupation', 'emergency_name', 'emergency_mobile', 'member_type_id', 'notes',
                'present_village', 'present_post', 'present_thana', 'present_district', 'permanent_village', 'permanent_post', 'permanent_thana', 'permanent_district',
            ]),
            ...$member->summary(),
            'name_en' => $member->name_en,
            'gender' => $member->gender?->value,
            'date_of_birth' => $member->date_of_birth?->toDateString(),
            'joined_on' => $member->joined_on->toDateString(),
            'nid' => $sensitive ? $member->nid_encrypted : null,
        ];
    }

    /** @return array{name: string, name_bn: string} */
    private function type(MemberType $type): array
    {
        return ['name' => $type->name_en ?? $type->name_bn, 'name_bn' => $type->name_bn];
    }

    /** @return list<array{id: int, name: string, name_bn: string}> */
    private function types(bool $onlyActive = false, ?int $current = null): array
    {
        return array_values(MemberType::query()
            ->when($onlyActive, fn (Builder $query) => $query->where(fn (Builder $query) => $query->where('is_active', true)->orWhere('id', $current)))
            ->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (MemberType $type): array => ['id' => $type->id, ...$this->type($type)])->all());
    }
}
