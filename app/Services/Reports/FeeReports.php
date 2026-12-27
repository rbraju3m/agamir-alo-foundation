<?php

namespace App\Services\Reports;

use App\Enums\Ability;
use App\Models\Transaction;
use App\Services\Fees;
use App\Support\Money;
use App\Support\Show;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

class FeeReports extends Group
{
    public function titles(): array
    {
        return [
            'dues' => __('Unpaid fees by member'), 'dues-months' => __('Unpaid fees by month'), 'dues-all' => __('Every unpaid month'),
            'register' => __('Fee register of a year'), 'payments' => __('Fee payments'), 'history' => __('Charged and paid'),
        ];
    }

    public function make(string $name, Asked $asked): Report
    {
        return match ($name) {
            'dues-months' => $this->unpaidMonths($asked),
            'dues-all' => $this->everyUnpaidMonth($asked),
            'register' => $this->register($asked),
            'payments' => $this->payments($asked),
            'history' => $this->history($asked),
            default => $this->dues($asked),
        };
    }

    private function dues(Asked $asked): Report
    {
        $rows = Fees::owed()->join('members', 'members.id', '=', 'dues.member_id')->groupBy('members.id', 'member_no', 'name_bn', 'name_en')
            ->select('members.id', 'member_no')->selectRaw($this->nameIn('members').' as label, count(*) as months, min(month) as first, max(month) as last, sum(unpaid) as unpaid')->orderBy('member_no')->get();

        return new Report([
            __('Member number') => 'code', __('Name') => 'text', __('Months') => 'number', __('First month') => 'month', __('Last month') => 'month', __('Unpaid') => 'money',
        ], $rows->map(fn (object $row): array => [
            'cells' => [$row->member_no, $row->label, (int) $row->months, $row->first, $row->last, $row->unpaid], 'href' => $this->link($row->id, $asked),
        ]), [null, __('Total'), (int) $rows->sum('months'), null, null, $total = $this->sum($rows->pluck('unpaid'))], __('Months up to this one that are not fully paid.'), $this->figures($total, $rows->count(), (int) $rows->sum('months')));
    }

    /** Each month that someone still owes, and how many people that are. */
    private function unpaidMonths(Asked $asked): Report
    {
        $rows = Fees::dues()->where('month', '<=', Fees::thisMonth())->groupBy('month')->having('unpaid', '>', 0)->orderBy('month')
            ->selectRaw('month, sum(if(unpaid > 0, 1, 0)) as people, sum(dues.amount) as charged, sum(waived_amount) as waived, sum(paid) as paid, sum(unpaid) as unpaid')->get();

        return new Report([
            __('Month') => 'month', __('Members who owe') => 'number', __('Charged') => 'money', __('Waived') => 'money', __('Paid') => 'money', __('Unpaid') => 'money',
        ], $rows->map(fn (object $row): array => [
            'cells' => [$row->month, (int) $row->people, $row->charged, $row->waived, $row->paid, $row->unpaid], 'href' => '/reports/fees/dues-all?month='.$row->month,
        ]), [__('Total'), null, ...array_map(fn (string $column): string => $this->sum($rows->pluck($column)), ['charged', 'waived', 'paid', 'unpaid'])],
            __('Months up to this one that are not fully paid.'),
            $this->figures($this->sum($rows->pluck('unpaid')), Fees::owed()->distinct()->count('member_id'), (int) $rows->sum('people')));
    }

    /** One line for each month of each member. */
    private function everyUnpaidMonth(Asked $asked): Report
    {
        $months = Fees::owed()->distinct()->orderByDesc('month')->pluck('month')->mapWithKeys(fn (string $month): array => [$month => Show::month($month)])->all();
        $month = $asked->choice('month', __('Month'), ['' => __('All'), ...$months]);
        $member = $asked->member();
        $rows = Fees::owed()->join('members', 'members.id', '=', 'dues.member_id')->when($month !== '', fn (Builder $query) => $query->where('month', $month))
            ->when($member !== null, fn (Builder $query) => $query->where('member_id', $member?->id))
            ->select('members.id', 'member_no', 'month', 'dues.amount', 'waived_amount', 'paid', 'unpaid')->selectRaw($this->nameIn('members').' as label')->orderBy('member_no')->orderBy('month')->get();

        return new Report([
            __('Member number') => 'code', __('Name') => 'text', __('Month') => 'month', __('Charged') => 'money', __('Waived') => 'money', __('Paid') => 'money', __('Unpaid') => 'money',
        ], $rows->map(fn (object $row): array => [
            'cells' => [$row->member_no, $row->label, $row->month, $row->amount, $row->waived_amount, $row->paid, $row->unpaid], 'href' => $this->link($row->id, $asked),
        ]), [null, __('Total'), null, ...array_map(fn (string $column): string => $this->sum($rows->pluck($column)), ['amount', 'waived_amount', 'paid', 'unpaid'])],
            __('Months up to this one that are not fully paid.'), $this->figures($this->sum($rows->pluck('unpaid')), $rows->unique('id')->count(), $rows->count()));
    }

    /** The twelve months of a year beside each member, as in the book on paper. */
    private function register(Asked $asked): Report
    {
        $now = Fees::thisMonth();
        $known = Fees::dues()->selectRaw('distinct year(month) as year')->orderByDesc('year')->pluck('year')->map(intval(...))->all();
        $years = array_values(array_unique([(int) substr($now, 0, 4), ...$known]));
        $year = $asked->choice('year', __('Year'), array_combine($years, array_map(Show::digits(...), $years)));
        $dues = Fees::dues()->join('members', 'members.id', '=', 'dues.member_id')->whereBetween('month', ["{$year}-01-01", "{$year}-12-01"])
            ->select('members.id', 'member_no', 'month', 'paid', 'unpaid')->selectRaw($this->nameIn('members').' as label')->orderBy('member_no')->get();
        $months = array_map(fn (int $month): string => sprintf('%s-%02d-01', $year, $month), range(1, 12));
        // A coming month that was paid in part is not owed yet.
        $owed = fn (object $due): string => $due->month <= $now ? $due->unpaid : '0.00';
        $rows = $dues->groupBy('id')->map(function (Collection $own) use ($months, $owed, $asked): array {
            $byMonth = $own->keyBy('month');
            $first = $own->firstOrFail();

            return [
                'cells' => [
                    $first->member_no, $first->label,
                    ...array_map(function (string $month) use ($byMonth, $owed): ?string {
                        $due = $byMonth->get($month);

                        return $due === null ? null : (Money::toPaisa($owed($due)) > 0 ? $this->minus('0', $owed($due)) : $due->paid);
                    }, $months),
                    $this->sum($own->pluck('paid')), $this->sum($own->map($owed)),
                ],
                'href' => $this->link($first->id, $asked),
            ];
        })->values();
        [$paid, $unpaid] = [$this->sum($dues->pluck('paid')), $this->sum($dues->map($owed))];

        return new Report(
            [__('No.') => 'code', __('Name') => 'text', ...array_fill_keys(array_map(Show::shortMonth(...), $months), 'fee'), __('Paid') => 'money', __('Unpaid') => 'money'],
            $rows, [null, __('Total'), ...array_fill(0, 12, null), $paid, $unpaid],
            __('Red with a minus is still unpaid. A line means that the month was waived. An empty month was not charged.'),
            [['label' => __('Paid'), 'value' => $paid, 'kind' => 'money'], ['label' => __('Unpaid'), 'value' => $unpaid, 'kind' => 'money'], ['label' => __('Members'), 'value' => $rows->count(), 'kind' => 'number']],
        );
    }

    /** @return list<array{label: string, value: string|int, kind: string}> */
    private function figures(string $unpaid, int $people, int $months): array
    {
        return [
            ['label' => __('Total unpaid'), 'value' => $unpaid, 'kind' => 'money'], ['label' => __('Members who owe'), 'value' => $people, 'kind' => 'number'],
            ['label' => __('Unpaid months'), 'value' => $months, 'kind' => 'number'],
        ];
    }

    private function payments(Asked $asked): Report
    {
        [$from, $to] = $asked->period();
        $member = $asked->member();
        $rows = $this->entries($from, $to)->join('categories', 'categories.id', '=', 'transactions.category_id')->where('system_key', 'membership_fee')
            ->join('members', 'members.id', '=', 'transactions.member_id')->join('financial_accounts', 'financial_accounts.id', '=', 'transactions.financial_account_id')
            ->when($member !== null, fn (Builder $query) => $query->where('transactions.member_id', $member?->id))
            ->select('transactions.id', 'transactions.number', 'transaction_date', 'member_no', 'reference_no', 'effect', 'is_reversal')
            ->selectRaw($this->nameIn('members').' as label, '.$this->nameIn('financial_accounts').' as account')->orderBy('transaction_date')->orderBy('transactions.id')->get();

        return new Report([
            __('Date') => 'date', __('Number') => 'code', __('Member number') => 'code', __('Name') => 'text', __('Account') => 'text', __('Reference number') => 'text', __('Amount') => 'money',
        ], $rows->map(fn (object $row): array => [
            'cells' => [$row->transaction_date, (new Transaction)->forceFill(['number' => $row->number])->code(), $row->member_no, $row->label.($row->is_reversal ? ' ('.__('Reversal').')' : ''), $row->account, $row->reference_no, $row->effect],
            'href' => $asked->can(Ability::TransactionsView) ? "/transactions/{$row->id}" : null,
        ]), [null, null, null, __('Total'), null, null, $this->sum($rows->pluck('effect'))], __('By the date of the payment. A payment that was reversed is shown twice, and adds up to zero.'));
    }

    private function history(Asked $asked): Report
    {
        [$from, $to] = $asked->period();
        $byMonth = $asked->choice('by', __('Show by'), ['month' => __('Month'), 'member' => __('Member')]) === 'month';
        $member = $asked->member();
        $dues = Fees::dues()->whereBetween('month', [substr($from, 0, 7).'-01', $to])->when($member !== null, fn (Builder $query) => $query->where('member_id', $member?->id))
            ->selectRaw('count(*) as entries, sum(dues.amount) as charged, sum(waived_amount) as waived, sum(paid) as paid, sum(unpaid) as unpaid');
        $rows = $byMonth
            ? $dues->groupBy('month')->addSelect('month as label')->orderBy('month')->get()
            : $dues->join('members', 'members.id', '=', 'dues.member_id')->groupBy('members.id', 'member_no', 'name_bn', 'name_en')->addSelect('members.id', 'member_no')->selectRaw($this->nameIn('members').' as label')->orderBy('member_no')->get();
        $sums = [(int) $rows->sum('entries'), ...array_map(fn (string $column): string => $this->sum($rows->pluck($column)), ['charged', 'waived', 'paid', 'unpaid'])];
        $columns = [__('Charged') => 'money', __('Waived') => 'money', __('Paid') => 'money', __('Unpaid') => 'money'];

        return new Report(
            [...($byMonth ? [__('Month') => 'month', __('Members') => 'number'] : [__('Member number') => 'code', __('Name') => 'text', __('Months') => 'number']), ...$columns],
            $rows->map(fn (object $row): array => [
                'cells' => [...($byMonth ? [] : [$row->member_no]), $row->label, (int) $row->entries, $row->charged, $row->waived, $row->paid, $row->unpaid],
                'href' => $byMonth ? null : $this->link($row->id, $asked),
            ]),
            // The same member is in many months, so members cannot be added up.
            $byMonth ? [null, null, ...array_slice($sums, 1)] : [null, __('Total'), ...$sums],
            __('By the month that a fee is for, not by the date of the payment.'),
        );
    }

    private function link(int $memberId, Asked $asked): ?string
    {
        return $asked->can(Ability::FeesView) ? "/fees/members/{$memberId}" : null;
    }
}
