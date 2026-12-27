<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Ability;
use App\Enums\MemberStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\FeeExemption;
use App\Models\FinancialAccount;
use App\Models\Member;
use App\Models\MembershipDue;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Fees;
use App\Support\Digits;
use App\Support\Money;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Monthly membership fees: who owes what, taking payments, exemptions and waivers. */
class FeeController extends Controller
{
    public function __construct(private readonly Fees $fees) {}

    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'show' => ['nullable', Rule::in(['owing', 'clear', 'all'])]]);
        $show = $filters['show'] ?? 'owing';
        $owed = Fees::owed()->groupBy('member_id')->selectRaw('member_id, sum(unpaid) as owed, count(*) as months, min(month) as since');
        $paid = Transaction::query()->fees()->where('status', TransactionStatus::Posted)->where('is_reversal', false)->toBase()->groupBy('member_id')->selectRaw('member_id, max(transaction_date) as last_paid');
        $total = DB::query()->fromSub($owed, 'owed')->selectRaw('coalesce(sum(owed), 0) as owed, count(*) as members')->first();
        $missing = $user->can(Ability::FeesCollect->value) ? $this->fees->missing() : [];

        return Inertia::render('Fees/Index', [
            'members' => Member::query()->search($filters['search'] ?? null)
                ->leftJoinSub($owed, 'owed', 'owed.member_id', '=', 'members.id')->leftJoinSub($paid, 'paid', 'paid.member_id', '=', 'members.id')
                ->when($show === 'owing', fn (Builder $query) => $query->whereNotNull('owed.owed'))
                ->when($show === 'clear', fn (Builder $query) => $query->whereNull('owed.owed'))
                ->when($show !== 'owing', fn (Builder $query) => $query->whereIn('members.id', MembershipDue::query()->select('member_id')))
                ->orderByDesc('owed.owed')->orderBy('member_no')->select('members.*', 'owed.owed', 'owed.months', 'owed.since', 'paid.last_paid')
                ->paginate(25)->withQueryString()->through(fn (Member $member): array => [
                    ...$member->summary(),
                    'mobile' => $user->can(Ability::MembersView->value) ? $member->mobile : null,
                    'owed' => $member->getAttribute('owed') ?? '0.00',
                    'months' => (int) $member->getAttribute('months'),
                    'since' => $member->getAttribute('since'),
                    'last_paid' => $member->getAttribute('last_paid'),
                ]),
            'filters' => ['search' => $filters['search'] ?? '', 'show' => $show],
            'totals' => [
                'owed' => $total->owed ?? '0.00',
                'members' => (int) ($total->members ?? 0),
                'collected' => (string) $this->payments()->where('transaction_date', '>=', Fees::thisMonth())->toBase()->selectRaw('coalesce(sum(effect), 0) as total')->value('total'),
            ],
            'is_set_up' => $this->fees->isSetUp(),
            'earliest' => $this->fees->earliest(),
            // Asked for when the window is opened.
            'starts' => Inertia::optional(fn (): array => $user->can(Ability::FeesExempt->value) ? Member::query()->where('status', MemberStatus::Active)->orderBy('member_no')->get()->map(self::withStart(...))->all() : []),
            'missing' => $missing === [] ? null : [
                'months' => count($missing),
                'members' => count(array_unique(array_column($missing, 'member_id'))),
                'amount' => Money::fromPaisa(array_sum(array_map(fn (array $due): int => Money::toPaisa($due['rate']->amount), $missing))),
            ],
        ]);
    }

    public function createDues(): RedirectResponse
    {
        return back()->with('success', __(':count months have been charged.', ['count' => Digits::show($this->fees->createDues())]));
    }

    public function show(Member $member): Response
    {
        $payments = Transaction::query()->where('member_id', $member->id)->fees()->inLedger()->where('is_reversal', false)->with([...Transaction::NAMES, 'allocations.due'])->latest('transaction_date')->latest('id')->get();

        return Inertia::render('Fees/Member', [
            'member' => self::withStart($member),
            'first_month' => $this->fees->chargedFrom($member),
            'earliest' => $this->fees->earliest(),
            'owed' => (string) Fees::owed()->where('member_id', $member->id)->selectRaw('coalesce(sum(unpaid), 0) as total')->value('total'),
            'paid' => (string) $this->payments()->where('member_id', $member->id)->toBase()->selectRaw('coalesce(sum(effect), 0) as total')->value('total'),
            'not_charged' => count($this->fees->missing($member->id)),
            'dues' => Fees::dues()->where('member_id', $member->id)->orderByDesc('month')->get()->map(fn (object $due): array => [
                'id' => $due->id,
                'month' => $due->month,
                'amount' => $due->amount,
                'paid' => $due->paid,
                'unpaid' => $due->unpaid,
                'waive_reason' => $due->waive_reason,
                'state' => match (true) {
                    Money::toPaisa($due->unpaid) === 0 => $due->waived_at === null ? 'paid' : 'waived',
                    $due->unpaid !== $due->amount => 'partial',
                    default => 'unpaid',
                },
            ]),
            'payments' => $payments->map(fn (Transaction $entry): array => [...$entry->summary(false), 'months' => $entry->feeMonths()]),
            'exemptions' => $member->feeExemptions()->with('approver')->latest('from_month')->get()->map(fn (FeeExemption $exemption): array => [
                'id' => $exemption->id,
                'from' => $exemption->from_month->toDateString(),
                'to' => $exemption->to_month?->toDateString(),
                'reason' => $exemption->reason,
                'by' => $exemption->approver?->name,
            ]),
        ]);
    }

    public function collection(Request $request, #[CurrentUser] User $user): Response
    {
        $input = $request->validate(['saved' => ['nullable', 'uuid'], 'member' => ['nullable', 'integer']]);
        $saved = isset($input['saved']) ? Transaction::query()->where('collection_batch', $input['saved'])->where('is_reversal', false)->with([...Transaction::NAMES, 'allocations.due'])->orderBy('id')->get() : collect();

        return Inertia::render('Fees/Collection', [
            'members' => $this->fees->payers(),
            'only' => isset($input['member']) ? (int) $input['member'] : null,
            'saved' => $saved->map(fn (Transaction $entry): array => [...$entry->summary(false), 'months' => $entry->feeMonths()]),
            'last' => $saved->isEmpty() ? null : [
                'transaction_date' => $saved[0]->transaction_date->toDateString(), 'financial_account_id' => $saved[0]->financial_account_id, 'payment_method_id' => $saved[0]->payment_method_id,
            ],
            'accounts' => FinancialAccount::query()->where('is_active', true)->orderBy('id')->get()->map(fn (FinancialAccount $account): array => ['id' => $account->id, ...$account->named()]),
            'methods' => PaymentMethod::query()->where('is_active', true)->inOrder()->get()->map(fn (PaymentMethod $method): array => ['id' => $method->id, ...$method->named()]),
            // What the money beyond a fee can be. Empty for someone who may not write income.
            'gifts' => $this->mayTakeDonations($user) ? Category::query()->where('type', TransactionType::Income)->where('is_active', true)->whereNull('system_key')->inOrder()->get()->map(fn (Category $category): array => ['id' => $category->id, ...$category->named()]) : [],
            'request_key' => (string) Str::uuid(),
            'is_set_up' => $this->fees->isSetUp(),
        ]);
    }

    public function collect(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $request->merge(['payments' => array_map(
            fn (mixed $payment): mixed => is_array($payment) ? [...$payment, ...array_map(fn (mixed $amount): mixed => is_string($amount) ? Money::clean($amount) : $amount, Arr::only($payment, ['amount', 'donation']))] : $payment,
            array_values($request->array('payments')),
        )]);
        $input = $request->validate([
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'financial_account_id' => ['required', 'integer', 'exists:financial_accounts,id'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'request_key' => ['required', 'uuid'],
            'payments' => ['required', 'array', 'max:200'],
            'payments.*.member_id' => ['required', 'integer', 'distinct', 'exists:members,id'],
            'payments.*.amount' => ['required', 'string', 'regex:'.Money::ABOVE_ZERO],
            'payments.*.reference_no' => ['nullable', 'string', 'max:100'],
            'payments.*.donation' => ['nullable', 'string', 'regex:'.Money::ABOVE_ZERO],
            'payments.*.donation_category_id' => ['nullable', 'required_with:payments.*.donation', 'integer', 'exists:categories,id'],
        ], [
            'payments.required' => __('Write an amount for at least one member.'),
            'payments.*.amount.regex' => __('Write an amount above zero, with at most two decimals.'), 'payments.*.donation.regex' => __('Write an amount above zero, with at most two decimals.'),
        ]);
        $payments = array_map(fn (array $payment): array => [
            'member_id' => (int) $payment['member_id'], 'amount' => $payment['amount'], 'reference_no' => $payment['reference_no'] ?? null,
            'donation' => $payment['donation'] ?? null, 'donation_category_id' => isset($payment['donation_category_id']) ? (int) $payment['donation_category_id'] : null,
        ], array_values($input['payments']));
        // A donation is income like any other, so it needs the same permissions.
        abort_if(array_filter(array_column($payments, 'donation')) !== [] && ! $this->mayTakeDonations($user), 403);

        $this->fees->collect(
            $payments,
            ['transaction_date' => $input['transaction_date'], 'financial_account_id' => (int) $input['financial_account_id'], 'payment_method_id' => (int) $input['payment_method_id']],
            $input['request_key'], $user,
        );

        return to_route('fees.collection', ['saved' => $input['request_key']])
            ->with('success', __(':count payments have been saved.', ['count' => Digits::show(count($input['payments']))]));
    }

    private function mayTakeDonations(User $user): bool
    {
        return $user->can(Ability::IncomeCreate->value) && $user->can(Ability::IncomePost->value);
    }

    /** From which month each of these members pays. */
    public function start(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'members' => ['required', 'array', 'max:2000'],
            'members.*.member_id' => ['required', 'integer', 'distinct', 'exists:members,id'],
            'members.*.fee_from' => ['nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before:2100-01-01'],
        ]);
        $charged = $this->fees->startFrom(array_map(
            fn (array $start): array => ['member_id' => (int) $start['member_id'], 'fee_from' => isset($start['fee_from']) ? self::month($start['fee_from']) : null],
            array_values($input['members']),
        ));

        return back()->with('success', __('Saved. :count months have been charged.', ['count' => Digits::show($charged)]));
    }

    public function exempt(Request $request, Member $member, #[CurrentUser] User $user): RedirectResponse
    {
        $input = $request->validate([
            'from_month' => ['required', 'date_format:Y-m-d'],
            'to_month' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $this->fees->exempt($member, self::month($input['from_month']), isset($input['to_month']) ? self::month($input['to_month']) : null, $input['reason'], $user);

        return back()->with('success', __('The exemption has been saved.'));
    }

    public function endExemption(Request $request, FeeExemption $exemption): RedirectResponse
    {
        $this->fees->endExemption($exemption, self::month($request->validate(['to_month' => ['required', 'date_format:Y-m-d']])['to_month']));

        return back()->with('success', __('The exemption has been saved.'));
    }

    public function waive(Request $request, MembershipDue $due, #[CurrentUser] User $user): RedirectResponse
    {
        $this->fees->waive($due, $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'], $user);

        return back()->with('success', __('The month has been waived.'));
    }

    public function restore(MembershipDue $due): RedirectResponse
    {
        $this->fees->restore($due);

        return back()->with('success', __('The month is due again.'));
    }

    /** @return array<string, mixed> */
    private static function withStart(Member $member): array
    {
        return [...$member->summary(), 'fee_from' => $member->fee_from?->toDateString(), 'usual' => Fees::monthAfterJoining($member)];
    }

    /** The first day of the month of a date. */
    public static function month(string $date): string
    {
        return substr($date, 0, 8).'01';
    }

    /** @return Builder<Transaction> */
    private function payments(): Builder
    {
        return Transaction::query()->fees()->inLedger();
    }
}
