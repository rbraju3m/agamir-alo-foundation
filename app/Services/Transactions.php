<?php

namespace App\Services;

use App\Enums\ReversalStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Category;
use App\Models\FeeAllocation;
use App\Models\FinancialAccount;
use App\Models\Fund;
use App\Models\PaymentMethod;
use App\Models\ReversalRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Digits;
use App\Support\Money;
use App\Support\Refuse;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Income, expenses, transfers and reversals (rules F1 to F24). A posted entry never changes; it can only be reversed.
 * Each method locks the ledger first and saves everything, with its audit line, together or not at all (rule F8).
 */
class Transactions
{
    public function __construct(private readonly Ledger $ledger) {}

    /**
     * Saves a draft of income or an expense. The key belongs to one form, so sending it twice saves it once (rule F7).
     *
     * @param  array<string, mixed>  $details
     */
    public function draft(TransactionType $type, array $details, string $key, User $by): Transaction
    {
        return $this->ledger->change(function () use ($type, $details, $key, $by): Transaction {
            if (($saved = $this->savedBefore($key, $type, $details, $by)) !== null) {
                return $saved;
            }

            $this->check($type, $details);
            $entry = Transaction::create([
                ...$details, 'type' => $type, 'status' => TransactionStatus::Draft, 'request_key' => $key,
                'number' => $this->ledger->next('transactions'), 'edited_by' => $by->id,
            ]);
            $this->log('created', $entry->refresh(), null, $this->describe($entry));

            return $entry;
        });
    }

    /**
     * Changing an expense takes back its approval (rule F11).
     *
     * @param  array<string, mixed>  $details
     */
    public function update(Transaction $entry, array $details, User $by): void
    {
        $this->ledger->change(function () use ($entry, $details, $by): void {
            $entry = $this->draftOf($entry);
            $this->check($entry->type, $details);
            $before = $this->describe($entry);
            $entry->fill($details);

            if (! $entry->isDirty()) {
                return;
            }

            $entry->fill(['edited_by' => $by->id, 'submitted_at' => null, 'submitted_by' => null, 'approved_at' => null, 'approved_by' => null])->save();
            $after = $this->describe($entry->refresh());
            $changed = array_filter($after, fn (mixed $value, string $name): bool => $value !== $before[$name], ARRAY_FILTER_USE_BOTH);
            $this->log('updated', $entry, array_intersect_key($before, $changed), $changed);
        });
    }

    public function cancel(Transaction $entry, string $reason, User $by): void
    {
        $this->ledger->change(function () use ($entry, $reason, $by): void {
            $entry = $this->draftOf($entry);
            $entry->update(['status' => TransactionStatus::Cancelled, 'cancelled_at' => now(), 'cancelled_by' => $by->id, 'cancel_reason' => $reason]);
            $this->log('cancelled', $entry, reason: $reason);
        });
    }

    public function submit(Transaction $expense, User $by): void
    {
        $this->ledger->change(function () use ($expense, $by): void {
            $expense = $this->draftOf($expense, TransactionType::Expense);

            // Sent twice, or by two people: the first one counts.
            if ($expense->submitted_at === null) {
                $expense->update(['submitted_at' => now(), 'submitted_by' => $by->id, 'return_reason' => null]);
                $this->log('submitted', $expense);
            }
        });
    }

    /** Nobody approves an expense they wrote, changed or submitted, and this binds a Super Admin too (rule F10). */
    public function approve(Transaction $expense, User $by): void
    {
        $this->ledger->change(function () use ($expense, $by): void {
            $expense = $this->waiting($expense);
            Refuse::when(! $this->mayApprove($expense, $by), 'entry', __('Someone else must approve this expense, because you wrote or submitted it.'));
            $expense->update(['approved_at' => now(), 'approved_by' => $by->id]);
            $this->log('approved', $expense);
        });
    }

    public function mayApprove(Transaction $expense, User $by): bool
    {
        return ! in_array($by->id, [$expense->created_by, $expense->edited_by, $expense->submitted_by], true);
    }

    public function return(Transaction $expense, string $reason): void
    {
        $this->ledger->change(function () use ($expense, $reason): void {
            $expense = $this->draftOf($expense, TransactionType::Expense);
            Refuse::when($expense->submitted_at === null, 'entry', __('This expense is not waiting for approval any more. Reload the page.'));
            $expense->update(['submitted_at' => null, 'submitted_by' => null, 'approved_at' => null, 'approved_by' => null, 'return_reason' => $reason]);
            $this->log('returned', $expense, reason: $reason);
        });
    }

    /** From now on the entry counts. It gets its receipt or voucher number here, so the numbers have no gaps (rule F6). */
    public function post(Transaction $entry, User $by): void
    {
        $this->ledger->change(function () use ($entry, $by): void {
            $entry = $this->draftOf($entry);
            $isExpense = $entry->type === TransactionType::Expense;
            Refuse::when($isExpense && $entry->approved_at === null, 'entry', __('An expense can be posted only after someone else approves it.'));
            $this->check($entry->type, [...$entry->getAttributes(), 'transaction_date' => $entry->transaction_date->toDateString()]);

            if ($isExpense) {
                $this->mustAfford($entry->financial_account_id, $entry->fund_id, $entry->amount, $entry->transaction_date);
            }

            $entry->update([
                'status' => TransactionStatus::Posted, 'posted_at' => now(), 'posted_by' => $by->id,
                'document_no' => $this->ledger->next($isExpense ? 'vouchers' : 'receipts'),
            ]);
            $this->log('posted', $entry, null, ['document_no' => $entry->documentCode()]);
        });
    }

    /**
     * Two entries, out of one account and into another, that are posted together (rules F19 to F21).
     *
     * @param  array{transaction_date: string, amount: string, fund_id: int, reference_no: string|null, description: string|null}  $details
     */
    public function transfer(int $fromId, int $toId, array $details, string $key, User $by): Transaction
    {
        return $this->ledger->change(function () use ($fromId, $toId, $details, $key, $by): Transaction {
            $out = [...$details, 'financial_account_id' => $fromId];

            if (($saved = $this->savedBefore($key, TransactionType::TransferOut, $out, $by)) !== null) {
                return $saved;
            }

            $this->check(TransactionType::TransferOut, $out, 'from_account_id');
            $this->check(TransactionType::TransferIn, [...$details, 'financial_account_id' => $toId], 'to_account_id');
            $this->mustHold($fromId, $details['amount'], CarbonImmutable::parse($details['transaction_date']));
            $common = [...$details, 'status' => TransactionStatus::Posted, 'transfer_group' => (string) Str::uuid(), 'posted_at' => now(), 'posted_by' => $by->id];
            $entry = Transaction::create([...$common, 'type' => TransactionType::TransferOut, 'financial_account_id' => $fromId, 'number' => $this->ledger->next('transactions'), 'request_key' => $key]);
            $twin = Transaction::create([...$common, 'type' => TransactionType::TransferIn, 'financial_account_id' => $toId, 'number' => $this->ledger->next('transactions')]);
            $this->log('transferred', $entry->refresh(), null, [...$this->describe($entry), 'to_account' => $twin->refresh()->load('account')->account->name_bn]);

            return $entry;
        });
    }

    /**
     * A monthly fee, posted at once. Only App\Services\Fees calls this, because it divides the money over the months.
     *
     * @param  array<string, mixed>  $details
     */
    public function takeFee(array $details, string $key, User $by): Transaction
    {
        return $this->ledger->change(fn (): Transaction => $this->receive([...$details, 'category_id' => Category::query()->where('system_key', Category::MEMBERSHIP_FEE)->sole()->id], $key, $by, isFee: true));
    }

    /**
     * What a member gave on top of a fee, posted at once with its own receipt (rule S23). Only App\Services\Fees calls this.
     *
     * @param  array<string, mixed>  $details
     */
    public function takeDonation(array $details, string $key, User $by): Transaction
    {
        return $this->ledger->change(fn (): Transaction => $this->receive($details, $key, $by, isFee: false));
    }

    /**
     * An entry from the old books, posted at once on its own date. It takes no new receipt number (rule I6), and an
     * expense needs no approval (rule I7). For bringing in old books only: no page leads here.
     *
     * @param  array<string, mixed>  $details
     */
    public function recordOld(TransactionType $type, array $details, string $key, User $by, bool $isFee = false): Transaction
    {
        return $this->ledger->change(function () use ($type, $details, $key, $by, $isFee): Transaction {
            if (($saved = $this->savedBefore($key, $type, $details, $by)) !== null) {
                return $saved;
            }

            $this->check($type, $details, isFee: $isFee);

            if ($type === TransactionType::Expense) {
                $this->mustAfford((int) $details['financial_account_id'], (int) $details['fund_id'], (string) $details['amount'], CarbonImmutable::parse($details['transaction_date']));
            }

            $entry = Transaction::create([
                ...$details, 'type' => $type, 'status' => TransactionStatus::Posted, 'is_historical' => true, 'request_key' => $key,
                'number' => $this->ledger->next('transactions'), 'posted_at' => now(), 'posted_by' => $by->id,
            ]);
            $this->log('posted', $entry->refresh(), null, ['is_historical' => true, ...$this->describe($entry)]);

            return $entry;
        });
    }

    /** @param  array<string, mixed>  $details */
    private function receive(array $details, string $key, User $by, bool $isFee): Transaction
    {
        $details['fund_id'] = Fund::query()->where('system_key', Fund::GENERAL)->sole()->id;
        $this->check(TransactionType::Income, $details, isFee: $isFee);
        $entry = Transaction::create([
            ...$details, 'type' => TransactionType::Income, 'status' => TransactionStatus::Posted, 'request_key' => $key, 'number' => $this->ledger->next('transactions'),
            'document_no' => $this->ledger->next('receipts'), 'posted_at' => now(), 'posted_by' => $by->id,
        ]);
        $this->log('posted', $entry->refresh(), null, ['document_no' => $entry->documentCode(), ...$this->describe($entry)]);

        return $entry;
    }

    /** For a transfer, the request is kept with the side that went out. */
    public function requestReversal(Transaction $entry, string $reason, User $by): void
    {
        $this->ledger->change(function () use ($entry, $reason, $by): void {
            $entry = $this->lock($entry->id);
            $entry = $entry->type === TransactionType::TransferIn && ! $entry->is_reversal ? $this->lock($entry->twin()->id) : $entry;
            Refuse::when($entry->is_reversal, 'reason', __('A reversal cannot be reversed. Enter the correct entry again.'));
            Refuse::when($entry->status !== TransactionStatus::Posted, 'reason', __('Only a posted entry can be reversed.'));
            Refuse::when($entry->reversalRequests()->waiting()->exists(), 'reason', __('A reversal of this entry is already waiting for approval.'));
            $entry->reversalRequests()->create(['reason' => $reason, 'status' => ReversalStatus::Waiting, 'requested_by' => $by->id]);
            $this->log('reversal_requested', $entry, reason: $reason);
        });
    }

    /** The opposite entry is dated today, so earlier months stay as they were (rule F15). */
    public function approveReversal(ReversalRequest $request, User $by): void
    {
        $this->ledger->change(function () use ($request, $by): void {
            $request = $this->undecided($request);
            Refuse::when($request->requested_by === $by->id, 'entry', __('Someone else must approve this reversal, because you asked for it.'));
            $entry = $this->lock($request->transaction_id);
            $entries = $entry->type->isTransfer() ? [$entry, $this->lock($entry->twin()->id)] : [$entry];
            $group = $entry->type->isTransfer() ? (string) Str::uuid() : null;

            foreach ($entries as $original) {
                Refuse::when($original->status !== TransactionStatus::Posted, 'entry', __('Only a posted entry can be reversed.'));
                Refuse::when(! $original->load('account')->account->is_active, 'entry', __('Make the account “:name” active first.', ['name' => $original->account->name_bn]));
                $original->update(['status' => TransactionStatus::Reversed]);
                // The months it paid are due again (rule S17).
                FeeAllocation::query()->where('transaction_id', $original->id)->whereNull('released_at')->update(['released_at' => now()]);
                Transaction::create([
                    ...$original->only(['type', 'amount', 'financial_account_id', 'payment_method_id', 'category_id', 'fund_id', 'activity_id', 'member_id', 'beneficiary_id', 'party_name']),
                    'number' => $this->ledger->next('transactions'), 'status' => TransactionStatus::Posted, 'transaction_date' => today()->toDateString(),
                    'is_reversal' => true, 'reverses_id' => $original->id, 'transfer_group' => $group, 'description' => $request->reason,
                    'approved_at' => now(), 'approved_by' => $by->id, 'posted_at' => now(), 'posted_by' => $by->id,
                ]);
            }

            $request->update(['status' => ReversalStatus::Approved, 'decided_by' => $by->id, 'decided_at' => now()]);
            $this->log('reversed', $entry, reason: $request->reason);
        });
    }

    public function refuseReversal(ReversalRequest $request, string $note, User $by): void
    {
        $this->ledger->change(function () use ($request, $note, $by): void {
            $request = $this->undecided($request);
            $request->update(['status' => ReversalStatus::Refused, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
            $this->log('reversal_refused', $this->lock($request->transaction_id), reason: $note);
        });
    }

    /** True when reversing would leave an account below zero, because the money was never there or is already spent (rule F18). */
    public function reversalOverdraws(Transaction $entry): bool
    {
        $side = $entry->type === TransactionType::TransferOut ? $entry->twin() : $entry;

        return $side->type !== TransactionType::Expense
            && Money::toPaisa($side->amount) > Money::toPaisa($this->ledger->balance($side->financial_account_id));
    }

    /**
     * The rules for one entry: when, where and what for (rules F4 and F5).
     *
     * @param  array<string, mixed>  $details
     */
    private function check(TransactionType $type, array $details, string $accountField = 'financial_account_id', bool $isFee = false): void
    {
        $date = (string) $details['transaction_date'];
        $account = FinancialAccount::query()->findOrFail((int) $details['financial_account_id']);
        $locked = $this->ledger->lockedUntil();
        $inactive = __('This is inactive now. Choose another one.');

        Refuse::when($date > today()->toDateString(), 'transaction_date', __('The date cannot be in the future.'));
        Refuse::when($locked !== null && $date <= $locked, 'transaction_date', __('The books are locked for this date.'));
        Refuse::when($date < $account->opened_on->toDateString(), 'transaction_date', __('The account “:name” was opened after this date.', ['name' => $account->name_bn]));
        Refuse::when(! $account->is_active, $accountField, $inactive);
        Refuse::when(! Fund::query()->findOrFail((int) $details['fund_id'])->is_active, 'fund_id', $inactive);

        if (! $type->isTransfer()) {
            $category = Category::query()->findOrFail((int) $details['category_id']);
            Refuse::when(! PaymentMethod::query()->findOrFail((int) $details['payment_method_id'])->is_active, 'payment_method_id', $inactive);
            Refuse::when(($details['activity_id'] ?? null) !== null && $type !== TransactionType::Expense, 'activity_id', __('Only an expense can belong to an activity.'));
            Refuse::when($category->type !== $type || ! $category->is_active, 'category_id', $inactive);
            Refuse::when(! $isFee && $category->system_key === Category::MEMBERSHIP_FEE, 'category_id', __('Monthly fees are taken on their own page, so they are matched to months.'));
        }
    }

    /** Also for later days, so an entry with an old date cannot spend money that was used since (rule F23). */
    private function mustHold(int $accountId, string $amount, CarbonInterface $on): void
    {
        $free = $this->ledger->lowest(Ledger::ACCOUNT, [$accountId], $on->toDateString());
        Refuse::when(Money::toPaisa($amount) > $free, 'amount', __('The account has only :amount for this date.', ['amount' => Money::show(max(0, $free))]));
    }

    /** An expense cannot take more than its account and its fund have (rules F23 and F24). */
    private function mustAfford(int $accountId, int $fundId, string $amount, CarbonInterface $on): void
    {
        $fund = Fund::query()->findOrFail($fundId);
        $this->mustHold($accountId, $amount, $on);
        $free = $this->ledger->lowest(Ledger::FUND, $this->ledger->pool($fund), $on->toDateString());
        Refuse::when(Money::toPaisa($amount) > $free, 'fund_id', $fund->is_restricted
            ? __('This fund has only :amount for this date.', ['amount' => Money::show(max(0, $free))])
            : __('Only :amount can be spent from this fund for this date. The rest of the money belongs to restricted funds.', ['amount' => Money::show(max(0, $free))]));
    }

    /** @param  array<string, mixed>  $details */
    private function savedBefore(string $key, TransactionType $type, array $details, User $by): ?Transaction
    {
        $saved = Transaction::query()->where('request_key', $key)->first();

        if ($saved === null) {
            return null;
        }

        // The same form with other details is not a second click. Someone went back and changed it.
        $isSame = $saved->created_by === $by->id && $saved->type === $type && ! $saved->replicate()->syncOriginal()->fill($details)->isDirty();
        Refuse::when(! $isSame, 'transaction_date', __('This form was already saved as :code. Open a new form.', ['code' => Digits::show($saved->code())]));

        return $saved;
    }

    private function lock(int $id): Transaction
    {
        return Transaction::query()->lockForUpdate()->findOrFail($id);
    }

    private function draftOf(Transaction $entry, ?TransactionType $type = null): Transaction
    {
        $entry = $this->lock($entry->id);
        Refuse::when($entry->status !== TransactionStatus::Draft || ($type !== null && $entry->type !== $type), 'entry', __('This entry is not a draft any more. Reload the page.'));

        return $entry;
    }

    private function waiting(Transaction $expense): Transaction
    {
        $expense = $this->draftOf($expense, TransactionType::Expense);
        Refuse::when($expense->stage() !== 'waiting', 'entry', __('This expense is not waiting for approval any more. Reload the page.'));

        return $expense;
    }

    private function undecided(ReversalRequest $request): ReversalRequest
    {
        $request = ReversalRequest::query()->lockForUpdate()->findOrFail($request->id);
        Refuse::when($request->status !== ReversalStatus::Waiting, 'entry', __('Someone has already decided about this. Reload the page.'));

        return $request;
    }

    /**
     * An entry in words, for the audit log.
     *
     * @return array<string, mixed>
     */
    private function describe(Transaction $entry): array
    {
        $entry->load(Transaction::NAMES);

        return [
            'transaction_type' => $entry->type->value,
            'transaction_date' => $entry->transaction_date->toDateString(),
            'amount' => $entry->amount,
            'account' => $entry->account->name_bn,
            'category' => $entry->category?->name_bn,
            'fund' => $entry->fund->name_bn,
            'activity' => $entry->activity?->auditLabel(),
            'payment_method' => $entry->method?->name_bn,
            'member' => $entry->member?->auditLabel(),
            'beneficiary' => $entry->beneficiary?->name,
            'party_name' => $entry->party_name,
            'reference_no' => $entry->reference_no,
            'description' => $entry->description,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    private function log(string $event, Transaction $entry, ?array $old = null, ?array $new = null, ?string $reason = null): void
    {
        Audit::write($event, 'finance', $entry, $entry->code(), $old, $new, $reason);
    }
}
