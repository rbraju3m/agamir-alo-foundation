<?php

namespace App\Http\Controllers\Finance;

use App\Enums\Ability;
use App\Enums\AccountType;
use App\Http\Controllers\Controller;
use App\Models\AccountOpening;
use App\Models\AccountReconciliation;
use App\Models\FinancialAccount;
use App\Models\Fund;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Accounts;
use App\Services\Audit;
use App\Services\Ledger;
use App\Support\Money;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function __construct(private readonly Accounts $accounts, private readonly Ledger $ledger) {}

    public function index(): Response
    {
        $balances = $this->ledger->balances(Ledger::ACCOUNT);
        $funds = $this->ledger->balances(Ledger::FUND);

        return Inertia::render('Accounts/Index', [
            'accounts' => FinancialAccount::query()->with('openings')->orderByDesc('is_active')->orderBy('id')->get()->map(fn (FinancialAccount $account): array => [
                ...$this->details($account),
                'balance' => $balances[$account->id] ?? '0.00',
                'openings' => $account->openings->mapWithKeys(fn (AccountOpening $opening): array => [$opening->fund_id => $opening->amount]),
            ]),
            'funds' => Fund::query()->inOrder()->get()->map(fn (Fund $fund): array => [
                'id' => $fund->id, ...$fund->named(), 'is_active' => $fund->is_active, 'is_restricted' => $fund->is_restricted, 'balance' => $funds[$fund->id] ?? '0.00',
            ]),
            'total' => Money::fromPaisa(array_sum(array_map(Money::toPaisa(...), $balances))),
            'locked_until' => $this->ledger->lockedUntil(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->accounts->save(null, ...$this->input($request));

        return back()->with('success', __('The account has been added.'));
    }

    public function update(Request $request, FinancialAccount $account): RedirectResponse
    {
        $this->accounts->save($account, ...$this->input($request, $account));

        return back()->with('success', __('The account has been saved.'));
    }

    /** Every entry of an account between two days, with the balance after each. */
    public function statement(Request $request, FinancialAccount $account, #[CurrentUser] User $user): Response
    {
        $range = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $opened = $account->opened_on->toDateString();
        $to = max($opened, min($range['to'] ?? today()->toDateString(), today()->toDateString()));
        $from = min($to, max($opened, $range['from'] ?? today()->startOfMonth()->toDateString()));
        // A year at a time keeps the page readable.
        $from = max($from, today()->parse($to)->subYear()->toDateString());

        // The opening balance of the account itself is part of what it held before the first entry.
        $before = $from === $opened
            ? array_sum(array_map(fn (string $amount): int => Money::toPaisa($amount), $account->openings()->pluck('amount')->all()))
            : Money::toPaisa($this->ledger->balance($account->id, today()->parse($from)->subDay()->toDateString()));
        $balance = $before;
        $sees = $user->can(Ability::BeneficiariesView->value);
        $rows = $account->transactions()->inLedger()->whereBetween('transaction_date', [$from, $to])->with(Transaction::NAMES)->orderBy('transaction_date')->orderBy('id')->get()
            ->map(function (Transaction $entry) use (&$balance, $sees): array {
                $balance += Money::toPaisa($entry->effect);

                return [...$entry->summary($sees), 'balance' => Money::fromPaisa($balance)];
            });

        return Inertia::render('Accounts/Statement', [
            'account' => $this->details($account),
            'from' => $from,
            'to' => $to,
            'opening' => Money::fromPaisa($before),
            'closing' => Money::fromPaisa($balance),
            'rows' => $rows,
            'reconciliations' => $account->reconciliations()->with('creator')->latest('as_of')->latest('id')->limit(12)->get()->map(fn (AccountReconciliation $record): array => [
                ...$record->only(['id', 'statement_balance', 'book_balance', 'difference', 'reason']),
                'as_of' => $record->as_of->toDateString(),
                'by' => $record->creator?->name,
            ]),
        ]);
    }

    /** The full account number, asked for one at a time and logged each time. */
    public function identifier(FinancialAccount $account): JsonResponse
    {
        Audit::write('identifier_seen', 'accounts', $account, $account->name_bn);

        return response()->json(['identifier' => $account->identifier_encrypted])->header('Cache-Control', 'private, no-store');
    }

    public function reconcile(Request $request, FinancialAccount $account): RedirectResponse
    {
        $request->merge(['statement_balance' => Money::clean($request->string('statement_balance')->toString())]);
        $input = $request->validate([
            'as_of' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'statement_balance' => ['required', 'string', 'regex:'.Money::ZERO_OR_MORE],
            'reason' => ['nullable', 'string', 'max:500'],
        ], ['statement_balance.regex' => __('Write an amount with at most two decimals.')]);
        $this->accounts->reconcile($account, $input['as_of'], $input['statement_balance'], $input['reason'] ?? null);

        return back()->with('success', __('The comparison has been saved.'));
    }

    public function lock(Request $request): RedirectResponse
    {
        $input = $request->validate(['locked_until' => ['nullable', 'date_format:Y-m-d']]);
        $this->ledger->lockBooks($input['locked_until'] ?? null);

        return back()->with('success', ($input['locked_until'] ?? null) === null ? __('The books are open.') : __('The books are locked.'));
    }

    /** @return array{details: array<string, mixed>, openings: array<int, string>} */
    private function input(Request $request, ?FinancialAccount $account = null): array
    {
        $amounts = is_array($request->input('openings')) ? $request->input('openings') : [];
        $request->merge(['openings' => array_map(fn (mixed $amount): string => Money::clean(is_scalar($amount) ? (string) $amount : '') ?? '0', $amounts)]);
        $input = $request->validate([
            'name_bn' => ['required', 'string', 'max:100', Rule::unique('financial_accounts', 'name_bn')->ignore($account)],
            'name_en' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::enum(AccountType::class)],
            'provider' => ['nullable', 'string', 'max:100'],
            'identifier' => ['nullable', 'string', 'max:50'],
            'opened_on' => ['required', 'date_format:Y-m-d', 'after:1900-01-01'],
            'is_active' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'openings' => ['present', 'array'],
            'openings.*' => ['string', 'regex:'.Money::ZERO_OR_MORE],
        ], ['openings.*.regex' => __('Write an amount with at most two decimals.')]);
        $details = Arr::except($input, ['openings', 'identifier']);
        $details['is_active'] = $request->boolean('is_active');

        // Left empty, the number stays as it is, because the form never shows it.
        if (($input['identifier'] ?? null) !== null) {
            $details['identifier_encrypted'] = $input['identifier'];
        }

        /** @var array<int, string> $openings */
        $openings = $input['openings'];

        return ['details' => $details, 'openings' => $openings];
    }

    /** @return array<string, mixed> */
    private function details(FinancialAccount $account): array
    {
        return [
            ...$account->only(['id', 'name_en', 'provider', 'is_active', 'notes']),
            ...$account->named(),
            'type' => $account->type->value,
            'opened_on' => $account->opened_on->toDateString(),
            'identifier' => $account->maskedIdentifier(),
        ];
    }
}
