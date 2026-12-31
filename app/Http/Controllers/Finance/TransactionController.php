<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Ability;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\FinancialAccount;
use App\Models\Fund;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\ReversalRequest;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use App\Models\User;
use App\Services\Audit;
use App\Services\EntryForm;
use App\Services\Settings;
use App\Services\Transactions;
use App\Support\Money;
use App\Support\Sort;
use App\Support\Spreadsheet;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The ledger: every entry, whatever its type. */
class TransactionController extends Controller
{
    private const STAGES = ['draft', 'waiting', 'approved', 'posted', 'reversed', 'cancelled', 'reversal_waiting'];

    public function __construct(private readonly Transactions $transactions) {}

    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        $filters = $this->filters($request);
        $sort = Sort::asked($request, ['date', 'amount'], '-date');
        $sees = $user->can(Ability::BeneficiariesView->value);
        $sums = $this->filtered($filters, $sees)->inLedger()->toBase()->selectRaw("coalesce(sum(if(type = 'income', effect, 0)), 0) as income, coalesce(sum(if(type = 'expense', -effect, 0)), 0) as expense")->first();
        $member = $filters['member'] === '' ? null : Member::query()->find($filters['member']);

        return Inertia::render('Transactions/Index', [
            'entries' => $this->filtered($filters, $sees)->with(Transaction::NAMES)
                ->orderBy($sort->column === 'amount' ? 'amount' : 'transaction_date', $sort->direction)->orderBy('id', $sort->direction)
                ->paginate(25)->withQueryString()->through(fn (Transaction $entry): array => $entry->summary($sees)),
            'totals' => ['income' => $sums->income ?? '0.00', 'expense' => $sums->expense ?? '0.00'],
            'filters' => $filters,
            'sort' => $sort->value,
            'member' => $member?->summary(),
            'request_key' => (string) Str::uuid(),
            'form' => EntryForm::choices($user),
            // Asked for when an approver checks what waits, one entry after the other.
            'review' => Inertia::optional(fn (): ?array => $this->review($request, $user)),
            'choices' => [
                'categories' => Category::query()->orderBy('type', 'desc')->inOrder()->get()->map(fn (Category $category): array => ['id' => $category->id, 'type' => $category->type->value, ...$category->named()]),
                'accounts' => FinancialAccount::query()->orderBy('id')->get()->map(fn (FinancialAccount $account): array => ['id' => $account->id, 'is_active' => $account->is_active, ...$account->named()]),
                'methods' => PaymentMethod::query()->inOrder()->get()->map(fn (PaymentMethod $method): array => ['id' => $method->id, ...$method->named()]),
                'funds' => Fund::query()->inOrder()->get()->map(fn (Fund $fund): array => ['id' => $fund->id, 'is_active' => $fund->is_active, ...$fund->named()]),
                'activities' => Activity::query()->has('transactions')->latest('starts_on')->latest('id')->get(['id', 'name'])->map->only(['id', 'name']),
                'users' => User::query()->whereIn('id', Transaction::query()->select('created_by'))->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name']),
            ],
        ]);
    }

    public function show(Transaction $entry, #[CurrentUser] User $user): Response
    {
        return Inertia::render('Transactions/Show', $this->details($entry, $user));
    }

    public function receipt(Transaction $entry, Settings $settings, #[CurrentUser] User $user): Response
    {
        abort_if($entry->document_no === null, 404);
        $entry->load([...Transaction::NAMES, 'creator', 'approver', 'poster', 'allocations.due']);

        return Inertia::render('Transactions/Receipt', [
            'entry' => [...$entry->summary($user->can(Ability::BeneficiariesView->value)), 'created_by' => $entry->creator?->name, 'approved_by' => $entry->approver?->name, 'posted_by' => $entry->poster?->name, 'months' => $entry->feeMonths(), 'mobile' => $entry->payerMobile($user)],
            'in_words' => Money::inWords($entry->amount, app()->getLocale()),
            'organization_details' => collect($settings->get(Settings::ORGANIZATION))->only(['address_bn', 'address_en', 'mobile', 'email', 'registration_no']),
        ]);
    }

    public function file(Transaction $entry, TransactionAttachment $attachment, #[CurrentUser] User $user): StreamedResponse
    {
        abort_unless($this->maySeeFiles($entry, $user), 403);
        abort_unless(Storage::exists($attachment->path), 404);
        $extension = pathinfo($attachment->path, PATHINFO_EXTENSION);

        return Storage::response($attachment->path, "{$entry->code()}-{$attachment->id}.{$extension}", [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function transfer(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $request->merge(['amount' => Money::clean($request->string('amount')->toString())]);
        $input = $request->validate([
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'string', 'regex:'.Money::ABOVE_ZERO],
            'from_account_id' => ['required', 'integer', 'exists:financial_accounts,id'],
            'to_account_id' => ['required', 'integer', 'exists:financial_accounts,id', 'different:from_account_id'],
            'fund_id' => ['required', 'integer', 'exists:funds,id'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'request_key' => ['required', 'uuid'],
        ], ['amount.regex' => __('Write an amount above zero, with at most two decimals.')]);

        $this->transactions->transfer((int) $input['from_account_id'], (int) $input['to_account_id'], [
            'transaction_date' => $input['transaction_date'], 'amount' => $input['amount'], 'fund_id' => (int) $input['fund_id'],
            'reference_no' => $input['reference_no'] ?? null, 'description' => $input['description'] ?? null,
        ], $input['request_key'], $user);

        return back()->with('success', __('The money has been moved.'));
    }

    public function export(Request $request, #[CurrentUser] User $user): StreamedResponse
    {
        $filters = $this->filters($request);
        $format = $request->validate(['format' => ['required', Rule::in(['xlsx', 'csv'])]])['format'];
        $sees = $user->can(Ability::BeneficiariesView->value);
        $isBangla = app()->getLocale() === 'bn';
        $name = fn (?array $named): string => (string) ($isBangla ? $named['name_bn'] ?? $named['name'] ?? '' : $named['name'] ?? '');
        $types = ['income' => __('Income'), 'expense' => __('Expense'), 'transfer_in' => __('Transfer in'), 'transfer_out' => __('Transfer out')];
        $stages = ['draft' => __('Draft'), 'waiting' => __('Waiting for approval'), 'approved' => __('Approved'), 'posted' => __('Posted'), 'reversed' => __('Reversed'), 'cancelled' => __('Cancelled')];
        $rows = function () use ($filters, $sees, $name, $types, $stages): iterable {
            foreach ($this->filtered($filters, $sees)->with(Transaction::NAMES)->orderBy('transaction_date')->orderBy('id')->lazy(500) as $entry) {
                $row = $entry->summary($sees);

                yield [
                    $row['code'], $row['date'], $types[$row['type']].($row['is_reversal'] ? ' ('.__('Reversal').')' : ''), $stages[$row['stage']], $row['document'],
                    $name($row['category']), $name($row['fund']), $row['activity']['name'] ?? '', $name($row['account']), $name($row['method']),
                    ($row['party']['kind'] ?? '') === 'hidden' ? __('A person who received help') : $name($row['party']),
                    $row['reference_no'], $row['description'], $row['effect'],
                ];
            }
        };
        Audit::write('exported', 'finance', label: 'transactions', new: array_filter($filters, fn (string $value): bool => $value !== ''));

        return Spreadsheet::download('transactions-'.today()->toDateString(), $format, [
            __('Number'), __('Date'), __('Type'), __('Status'), __('Receipt or voucher'), __('Category'), __('Fund'), __('Activity'), __('Account'),
            __('Payment method'), __('From or to'), __('Reference number'), __('Description'), __('Amount'),
        ], $rows(), [13 => 'money']);
    }

    /**
     * Everything about one entry that this user may know, for its own page and for the panel beside the list.
     *
     * @return array<string, mixed>
     */
    private function details(Transaction $entry, User $user): array
    {
        $sees = $user->can(Ability::BeneficiariesView->value);
        $entry->load([...Transaction::NAMES, 'approver', 'attachments', 'reverses', 'reversal', 'allocations.due']);
        $twin = $entry->type->isTransfer() ? $entry->twin()->load(Transaction::NAMES) : null;
        // A request to reverse a transfer is kept with the side that went out.
        $asked = $twin !== null && $entry->type === TransactionType::TransferIn && ! $entry->is_reversal ? $twin : $entry;
        $requests = $asked->reversalRequests()->with('requester', 'decider')->latest('id')->get();

        return [
            'entry' => [
                ...$entry->summary($sees),
                'return_reason' => $entry->return_reason,
                'cancel_reason' => $entry->cancel_reason,
                'approved_by' => $entry->approver?->name,
                'over_budget' => $entry->activity_id !== null && $this->goesOverBudget($entry),
                'twin' => $twin?->summary($sees),
                'reverses' => $entry->reverses === null ? null : ['id' => $entry->reverses->id, 'code' => $entry->reverses->code()],
                'reversal' => $entry->reversal === null ? null : ['id' => $entry->reversal->id, 'code' => $entry->reversal->code()],
                'months' => $entry->feeMonths(),
                'has_receipt' => $entry->document_no !== null,
                'is_historical' => $entry->is_historical,
            ],
            'files' => $this->maySeeFiles($entry, $user) ? $entry->attachments->map(fn (TransactionAttachment $file): array => [...$file->only(['id', 'mime', 'size']), 'name' => $file->original_name]) : null,
            'requests' => $requests->map(fn (ReversalRequest $request): array => [
                'id' => $request->id,
                'reason' => $request->reason,
                'status' => $request->status->value,
                'by' => $request->requester?->name,
                'at' => $request->created_at->toIso8601String(),
                'decided_by' => $request->decider?->name,
                'decided_at' => $request->decided_at?->toIso8601String(),
                'note' => $request->decision_note,
                'is_mine' => $request->requested_by === $user->id,
            ]),
            'form' => $entry->status === TransactionStatus::Draft && ! $entry->type->isTransfer() ? EntryForm::choices($user) : null,
            'draft' => $entry->status === TransactionStatus::Draft ? EntryForm::draft($entry, $user) : null,
            'may_approve' => $entry->type === TransactionType::Expense && $entry->stage() === 'waiting' && $this->transactions->mayApprove($entry, $user),
            'reversal_overdraws' => $entry->status === TransactionStatus::Posted && ! $entry->is_reversal && $this->transactions->reversalOverdraws($entry),
            // Only what happened. Values from before a change could name someone who received help.
            'history' => AuditLog::query()->with('user:id,name')->where('subject_type', 'Transaction')->whereIn('subject_id', array_filter([$entry->id, $twin?->id, $entry->reverses_id]))->latest('id')->get()->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'event' => $log->event,
                'at' => $log->created_at->toIso8601String(),
                'by' => $log->user?->name,
                'reason' => $log->reason,
            ]),
        ];
    }

    /** @return array<string, mixed>|null */
    private function review(Request $request, User $user): ?array
    {
        $entry = $user->canAny([Ability::ExpensesApprove->value, Ability::ReversalsApprove->value]) ? Transaction::query()->find($request->integer('review')) : null;

        return $entry === null ? null : $this->details($entry, $user);
    }

    /** Whether the activity has cost more than its budget, counting an expense that is not posted yet (rule V3). */
    private function goesOverBudget(Transaction $entry): bool
    {
        $activity = Activity::query()->select('activities.*')->withSpent()->findOrFail($entry->activity_id);
        $more = $entry->status === TransactionStatus::Draft ? Money::toPaisa($entry->amount) : 0;

        return $activity->estimated_budget !== null && Money::toPaisa($activity->spent()) + $more > Money::toPaisa($activity->estimated_budget);
    }

    /** Files about a person who received help, such as a prescription, are as private as the name. */
    private function maySeeFiles(Transaction $entry, User $user): bool
    {
        return $entry->beneficiary_id === null || $user->can(Ability::BeneficiariesView->value);
    }

    /** @return array<string, string> */
    private function filters(Request $request): array
    {
        $request->merge(array_filter(['min' => Money::clean($request->string('min')->toString()), 'max' => Money::clean($request->string('max')->toString())]));
        $given = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', Rule::in(['income', 'expense', 'transfer'])],
            'stage' => ['nullable', Rule::in(self::STAGES)],
            'min' => ['nullable', 'regex:'.Money::ZERO_OR_MORE],
            'max' => ['nullable', 'regex:'.Money::ZERO_OR_MORE],
            ...array_fill_keys(['category', 'account', 'method', 'fund', 'activity', 'member', 'user'], ['nullable', 'integer']),
        ]);
        $names = ['search', 'from', 'to', 'type', 'stage', 'min', 'max', 'category', 'account', 'method', 'fund', 'activity', 'member', 'user'];

        return array_map(strval(...), [...array_fill_keys($names, ''), ...array_filter($given, fn (mixed $value): bool => $value !== null)]);
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<Transaction>
     */
    private function filtered(array $filters, bool $sees): Builder
    {
        $columns = ['category' => 'category_id', 'account' => 'financial_account_id', 'method' => 'payment_method_id', 'fund' => 'fund_id', 'activity' => 'activity_id', 'member' => 'member_id', 'user' => 'created_by'];
        $query = Transaction::query()->search($filters['search'], $sees)
            ->when($filters['from'] !== '', fn (Builder $query) => $query->where('transaction_date', '>=', $filters['from']))
            ->when($filters['to'] !== '', fn (Builder $query) => $query->where('transaction_date', '<=', $filters['to']))
            ->when($filters['min'] !== '', fn (Builder $query) => $query->where('amount', '>=', $filters['min']))
            ->when($filters['max'] !== '', fn (Builder $query) => $query->where('amount', '<=', $filters['max']))
            ->when($filters['type'] !== '', fn (Builder $query) => $query->whereIn('type', $filters['type'] === 'transfer' ? ['transfer_in', 'transfer_out'] : [$filters['type']]))
            ->when($filters['stage'] !== '', fn (Builder $query) => $query->atStage($filters['stage']));

        foreach ($columns as $filter => $column) {
            $query->when($filters[$filter] !== '', fn (Builder $query) => $query->where($column, $filters[$filter]));
        }

        return $query;
    }
}
