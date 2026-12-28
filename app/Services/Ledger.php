<?php

namespace App\Services;

use App\Enums\TransactionStatus;
use App\Models\Fund;
use App\Support\Money;
use App\Support\Refuse;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Balances, always calculated from openings and entries (rule F22), and the lock that every change to them needs.
 * Amounts are decimals in the database and whole paisa in PHP.
 */
class Ledger
{
    public const ACCOUNT = 'financial_account_id';

    public const FUND = 'fund_id';

    public function __construct(private readonly Settings $settings) {}

    /**
     * Every change to the ledger, the accounts or the lock date runs in here, one after another.
     * So nobody takes the same number or spends the same money twice, and a balance that was checked stays true.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function change(Closure $work): mixed
    {
        return DB::transaction(function () use ($work): mixed {
            // Before any other read, or MySQL keeps showing this transaction what was there before the wait.
            DB::table('number_sequences')->where('name', 'transactions')->lockForUpdate()->first();

            return $work();
        }, 3);
    }

    /** The next number of "transactions", "receipts" or "vouchers". Only inside change(), so a number is lost only if everything is. */
    public function next(string $sequence): int
    {
        $row = DB::table('number_sequences')->where('name', $sequence)->lockForUpdate();
        $number = (int) $row->value('next_number');
        $row->update(['next_number' => $number + 1]);

        return $number;
    }

    /** The last day of the locked months, if any (D13). */
    public function lockedUntil(): ?string
    {
        return $this->settings->fresh(Settings::BOOKS)['locked_until'];
    }

    public function lockBooks(?string $until): void
    {
        $this->change(function () use ($until): void {
            Refuse::when($until !== null && $until >= today()->toDateString(), 'locked_until', __('Only days before today can be locked.'));
            $this->settings->put(Settings::BOOKS, ['locked_until' => $until]);
        });
    }

    /**
     * The balance of each account or fund, by its id. One without money is missing.
     *
     * @return array<int, string>
     */
    public function balances(string $by, ?string $on = null): array
    {
        return $this->movements()->when($on !== null, fn (Builder $query) => $query->where('day', '<=', $on))
            ->groupBy($by)->selectRaw("{$by} as owner, sum(amount) as balance")->pluck('balance', 'owner')->map(strval(...))->all();
    }

    /** At the end of a day, or now. */
    public function balance(int $accountId, ?string $on = null): string
    {
        return (string) ($this->movements(self::ACCOUNT, [$accountId])->when($on !== null, fn (Builder $query) => $query->where('day', '<=', $on))->sum('amount') ?: '0.00');
    }

    /**
     * The lowest closing balance on this day or any later one, in paisa. More than this cannot be taken out on this day (rule F23).
     *
     * @param  list<int>  $ids  Accounts or funds, counted together
     */
    public function lowest(string $by, array $ids, string $from): int
    {
        $days = $this->movements($by, $ids)->selectRaw('greatest(day, ?) as closing, sum(amount) as moved', [$from])
            ->groupBy('closing')->orderBy('closing')->pluck('moved', 'closing');
        $balance = 0;
        $lowest = null;

        foreach ($days as $day => $moved) {
            $balance += Money::toPaisa($moved);
            // Until the first movement after this day, the balance on the day itself is zero.
            $lowest = min($lowest ?? ($day === $from ? $balance : 0), $balance);
        }

        return $lowest ?? 0;
    }

    /**
     * The funds whose money this fund may use. A restricted fund stands alone. The others share what is not restricted,
     * so ordinary spending can never use up Zakat money (rule F24).
     *
     * @return list<int>
     */
    public function pool(Fund $fund): array
    {
        return $fund->is_restricted ? [$fund->id] : array_values(Fund::query()->where('is_restricted', false)->pluck('id')->map(intval(...))->all());
    }

    /**
     * Everything that moved money: openings on the day an account was opened, and posted entries.
     *
     * @param  list<int>  $ids
     */
    private function movements(?string $by = null, array $ids = []): Builder
    {
        $openings = DB::table('account_openings')->join('financial_accounts', 'financial_accounts.id', '=', 'account_openings.financial_account_id')
            ->when($by !== null, fn (Builder $query) => $query->whereIn("account_openings.{$by}", $ids))
            ->select('financial_accounts.opened_on as day', 'account_openings.amount', 'account_openings.financial_account_id', 'account_openings.fund_id');

        $entries = DB::table('transactions')->whereIn('status', array_column(TransactionStatus::inLedger(), 'value'))
            ->when($by !== null, fn (Builder $query) => $query->whereIn((string) $by, $ids))
            ->select('transaction_date as day', 'effect as amount', 'financial_account_id', 'fund_id');

        return DB::query()->fromSub($entries->unionAll($openings), 'movements');
    }

    /**
     * The checks that must always hold (docs/03, section 10). An empty list means that all is well.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $entries = fn (): Builder => DB::table('transactions')->whereIn('status', array_column(TransactionStatus::inLedger(), 'value'));
        $sum = fn (Builder $query, string $what): int => Money::toPaisa((string) ($query->selectRaw("coalesce(sum({$what}), 0) as total")->value('total')));
        $total = array_sum(array_map(Money::toPaisa(...), $this->balances(self::ACCOUNT)));
        $openings = $sum(DB::table('account_openings'), 'amount');
        $signed = 'if(is_reversal, -amount, amount)';

        $checks = [
            'All accounts together do not equal all funds together.' => $total !== array_sum(array_map(Money::toPaisa(...), $this->balances(self::FUND))),
            'The total balance is not openings plus income minus expense.' => $total !== $openings + $sum($entries()->where('type', 'income'), $signed) - $sum($entries()->where('type', 'expense'), $signed),
            'The effect of an entry does not match its type and amount.' => $entries()->whereRaw("effect <> (case when type in ('income', 'transfer_in') then 1 else -1 end) * {$signed}")->exists(),
            'A reversed entry and its reversal do not add up to zero.' => DB::table('transactions as entry')->leftJoin('transactions as back', 'back.reverses_id', '=', 'entry.id')
                ->where(fn (Builder $query) => $query->where('entry.status', 'reversed')->orWhereNotNull('back.id'))
                ->where(fn (Builder $query) => $query->whereNull('back.id')->orWhere('entry.status', '<>', 'reversed')->orWhere('back.status', '<>', 'posted')
                    ->orWhereRaw('entry.effect + back.effect <> 0')
                    ->orWhereRaw('not ((entry.type, entry.financial_account_id, entry.fund_id, entry.category_id, entry.activity_id) <=> (back.type, back.financial_account_id, back.fund_id, back.category_id, back.activity_id))'))->exists(),
            'The two sides of a transfer do not add up to zero.' => $entries()->whereIn('type', ['transfer_in', 'transfer_out'])->groupBy('transfer_group')->havingRaw('count(*) <> 2 or sum(effect) <> 0 or min(fund_id) <> max(fund_id) or transfer_group is null')->select('transfer_group')->exists(),
            'An entry is dated before its account was opened.' => $entries()->join('financial_accounts', 'financial_accounts.id', '=', 'transactions.financial_account_id')->whereColumn('transaction_date', '<', 'opened_on')->exists(),
            'An expense was posted without the approval of another person.' => $entries()->where('type', 'expense')->where('is_reversal', false)->where('is_historical', false)->where(fn (Builder $query) => $query->whereNull('approved_by')->orWhereColumn('approved_by', 'created_by'))->exists(),
        ];

        $divided = fn (string $by): Builder => DB::table('fee_allocations')->whereNull('released_at')->groupBy($by)->selectRaw("{$by} as owner, sum(amount) as total");
        $fees = $entries()->join('categories', 'categories.id', '=', 'transactions.category_id')->where('system_key', 'membership_fee')->where('is_reversal', false)->select('transactions.id', 'transactions.status', 'transactions.amount');
        $checks += [
            'A fee payment does not equal the months it was divided over.' => DB::query()->fromSub($fees, 'fee')->leftJoinSub($divided('transaction_id'), 'divided', 'divided.owner', '=', 'fee.id')
                ->whereRaw("coalesce(divided.total, 0) <> if(fee.status = 'posted', fee.amount, 0)")->exists(),
            'Money that is not a fee was divided over months.' => DB::table('fee_allocations')->whereNotIn('transaction_id', (clone $fees)->select('transactions.id'))->exists(),
            'A month has more money than its fee.' => DB::table('membership_dues')->joinSub($divided('membership_due_id'), 'divided', 'divided.owner', '=', 'membership_dues.id')->whereRaw('divided.total + membership_dues.waived_amount > membership_dues.amount')->exists(),
            'A payment covers a month of another member.' => DB::table('fee_allocations')->join('membership_dues', 'membership_dues.id', '=', 'fee_allocations.membership_due_id')->join('transactions', 'transactions.id', '=', 'fee_allocations.transaction_id')
                ->whereRaw('not (membership_dues.member_id <=> transactions.member_id)')->exists(),
        ];

        foreach (['income' => 'receipts', 'expense' => 'vouchers'] as $type => $sequence) {
            $given = $entries()->where('type', $type)->where('is_reversal', false)->where('is_historical', false)->selectRaw('count(*) as entries, count(distinct document_no) as numbers, coalesce(max(document_no), 0) as last')->first();
            $next = (int) DB::table('number_sequences')->where('name', $sequence)->value('next_number');
            $checks["The numbers of {$sequence} have gaps or repeats."] = $given === null || (int) $given->entries !== (int) $given->last || (int) $given->numbers !== (int) $given->last || $next !== (int) $given->last + 1;
        }

        return array_keys(array_filter($checks));
    }
}
