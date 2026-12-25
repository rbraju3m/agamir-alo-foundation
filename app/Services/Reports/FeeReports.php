<?php

namespace App\Services\Reports;

use App\Enums\Ability;
use App\Models\Transaction;
use App\Services\Fees;
use Illuminate\Database\Query\Builder;

class FeeReports extends Group
{
    public function titles(): array
    {
        return ['dues' => __('Unpaid fees'), 'payments' => __('Fee payments'), 'history' => __('Charged and paid')];
    }

    public function make(string $name, Asked $asked): Report
    {
        return match ($name) {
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
        ]), [null, __('Total'), (int) $rows->sum('months'), null, null, $this->sum($rows->pluck('unpaid'))], __('Months up to this one that are not fully paid.'));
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
