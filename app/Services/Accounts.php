<?php

namespace App\Services;

use App\Enums\TransactionStatus;
use App\Models\AccountOpening;
use App\Models\AccountReconciliation;
use App\Models\FinancialAccount;
use App\Models\Fund;
use App\Support\Money;
use App\Support\Refuse;

/** Accounts, what they held when they were opened, and comparing them with a statement (rules F22, F26, F27 and F28). */
class Accounts
{
    public function __construct(private readonly Ledger $ledger) {}

    /**
     * @param  array<string, mixed>  $details
     * @param  array<int, string>  $openings  Amounts by fund
     */
    public function save(?FinancialAccount $account, array $details, array $openings): FinancialAccount
    {
        return $this->ledger->change(function () use ($account, $details, $openings): FinancialAccount {
            $account = $account === null ? null : FinancialAccount::query()->with('openings')->lockForUpdate()->findOrFail($account->id);
            $openings = array_filter(array_map(Money::toPaisa(...), $openings), fn (int $paisa): bool => $paisa > 0);
            $old = $account === null ? [] : $account->openings->mapWithKeys(fn (AccountOpening $opening): array => [$opening->fund_id => Money::toPaisa($opening->amount)])->all();
            ksort($openings);
            ksort($old);
            $opened = $details['opened_on'];
            $moves = $openings !== $old || $account === null || $account->opened_on->toDateString() !== $opened;

            if ($moves) {
                $this->mayOpen($account, $opened, array_keys($openings));
            }

            $before = $this->lowestPoints();
            $account === null ? $account = FinancialAccount::create($details) : $account->update($details);

            if ($openings !== $old) {
                $account->openings()->delete();

                foreach ($openings as $fundId => $paisa) {
                    $account->openings()->create(['fund_id' => $fundId, 'amount' => Money::fromPaisa($paisa)]);
                }

                Audit::write('opening_changed', 'accounts', $account, $account->name_bn, ['opening' => $this->inWords($old)], ['opening' => $this->inWords($openings)]);
            }

            if ($moves) {
                foreach ($this->lowestPoints() as $owner => $lowest) {
                    Refuse::when($lowest < 0 && $lowest < ($before[$owner] ?? 0), 'openings', __('With this opening balance, money that was already spent would be missing.'));
                }
            }

            Refuse::when(! $account->is_active && Money::toPaisa($this->ledger->balance($account->id)) !== 0, 'is_active', __('This account still has a balance. Move the money first.'));

            return $account;
        });
    }

    public function reconcile(FinancialAccount $account, string $asOf, string $counted, ?string $reason): AccountReconciliation
    {
        return $this->ledger->change(function () use ($account, $asOf, $counted, $reason): AccountReconciliation {
            Refuse::when($asOf < $account->opened_on->toDateString(), 'as_of', __('The account “:name” was opened after this date.', ['name' => $account->name_bn]));
            $book = $this->ledger->balance($account->id, $asOf);
            $difference = Money::toPaisa($counted) - Money::toPaisa($book);
            Refuse::when($difference !== 0 && blank($reason), 'reason', __('The system has :amount. Write why this is different.', ['amount' => Money::show(Money::toPaisa($book))]));

            $record = $account->reconciliations()->create([
                'as_of' => $asOf, 'statement_balance' => $counted, 'book_balance' => $book,
                'difference' => Money::fromPaisa($difference), 'reason' => $reason,
            ]);
            Audit::write('reconciled', 'accounts', $account, $account->name_bn, null, [
                'as_of' => $asOf, 'statement_balance' => $record->statement_balance, 'book_balance' => $record->book_balance, 'difference' => $record->difference,
            ], $reason);

            return $record;
        });
    }

    /**
     * An opening balance is part of the history, so it is fixed once its day is locked (rule F27).
     *
     * @param  list<int>  $fundIds
     */
    private function mayOpen(?FinancialAccount $account, string $opened, array $fundIds): void
    {
        $locked = $this->ledger->lockedUntil();
        $first = $account === null ? $opened : min($opened, $account->opened_on->toDateString());
        $used = $account?->transactions()->where('status', '!=', TransactionStatus::Cancelled)->min('transaction_date');

        Refuse::when($opened > today()->toDateString(), 'opened_on', __('The date cannot be in the future.'));
        Refuse::when($locked !== null && $first <= $locked, 'opened_on', __('The books are locked for this date.'));
        Refuse::when($used !== null && $opened > substr((string) $used, 0, 10), 'opened_on', __('This account has an entry before this date.'));
        Refuse::when(Fund::query()->whereKey($fundIds)->count() !== count($fundIds), 'openings', __('One of these funds does not exist any more.'));
    }

    /**
     * The lowest balance there ever was, for each account and each group of funds.
     *
     * @return array<string, int>
     */
    private function lowestPoints(): array
    {
        $points = [];

        foreach (FinancialAccount::query()->pluck('id') as $id) {
            $points["account {$id}"] = $this->ledger->lowest(Ledger::ACCOUNT, [(int) $id], '1900-01-01');
        }

        foreach (Fund::query()->get() as $fund) {
            $pool = $this->ledger->pool($fund);
            $points['funds '.implode(',', $pool)] ??= $this->ledger->lowest(Ledger::FUND, $pool, '1900-01-01');
        }

        return $points;
    }

    /** @param  array<int, int>  $openings */
    private function inWords(array $openings): string
    {
        $names = Fund::query()->pluck('name_bn', 'id');

        return implode(', ', array_map(fn (int $id, int $paisa): string => $names[$id].': '.Money::fromPaisa($paisa), array_keys($openings), $openings));
    }
}
