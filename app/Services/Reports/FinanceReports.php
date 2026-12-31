<?php

namespace App\Services\Reports;

use App\Enums\Ability;
use App\Enums\TransactionType;
use App\Models\Category;
use App\Models\FinancialAccount;
use App\Models\Fund;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Services\Fees;
use App\Services\Ledger;
use App\Services\Parts;
use App\Support\Money;
use App\Support\Show;
use Illuminate\Database\Eloquent\Builder as Query;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Items;

/**
 * @phpstan-import-type Detail from Report
 * @phpstan-import-type Line from Report
 */
class FinanceReports extends Group
{
    private const PARTS = ['category' => 'categories', 'account' => 'financial_accounts', 'method' => 'payment_methods', 'fund' => 'funds', 'member' => 'members', 'activity' => 'activities'];

    /** A window beside an amount is not the place for more. The list of all entries has them. */
    private const LINES = 100;

    /** How many kinds of expenses the picture of a month has. */
    private const SPENT = 6;

    public function __construct(private readonly Ledger $ledger) {}

    public function titles(): array
    {
        return [
            'statement' => __('Income and expense statement'), 'monthly' => __('Monthly cash report'), 'income' => __('All income'), 'expense' => __('All expenses'), 'cashbook' => __('Cash book'), 'entries' => __('Income and expenses'), 'summary' => __('Monthly and yearly summary'),
            'position' => __('Financial position'), 'accounts' => __('Account movements'), 'funds' => __('Fund movements'), 'contributions' => __('Contributions of members'),
        ];
    }

    public function make(string $name, Asked $asked): Report
    {
        return match ($name) {
            'monthly' => $this->monthly($asked),
            'income' => $this->listed($asked, true),
            'expense' => $this->listed($asked, false),
            'cashbook' => $this->cashbook($asked),
            'entries' => $this->grouped($asked),
            'summary' => $this->summary($asked),
            'position' => $this->position($asked),
            'accounts' => $this->movements($asked, Ledger::ACCOUNT),
            'funds' => $this->movements($asked, Ledger::FUND),
            'contributions' => $this->contributions($asked),
            default => $this->statement($asked),
        };
    }

    /** Income and expenses by category, and what is left of them. */
    private function statement(Asked $asked): Report
    {
        [$from, $to] = $asked->period();
        $sums = $this->entries($from, $to)->join('categories', 'categories.id', '=', 'transactions.category_id')->whereIn('transactions.type', ['income', 'expense'])
            ->groupBy('transactions.type', 'categories.id', 'sort_order', 'name_bn', 'name_en')->select('transactions.type')
            ->selectRaw($this->nameIn('categories')." as label, sum(if(transactions.type = 'income', effect, -effect)) as amount")->orderBy('sort_order')->orderBy('categories.id')->get();
        $rows = [];
        $totals = [];

        foreach (['income' => [__('Income'), __('Total income')], 'expense' => [__('Expense'), __('Total expense')]] as $type => [$title, $sum]) {
            $own = $sums->where('type', $type);
            $totals[$type] = $this->sum($own->pluck('amount'));
            $rows = [
                ...$rows,
                ['cells' => [$title, null], 'style' => 'heading'],
                ...$own->map(fn (object $row): array => ['cells' => [$row->label, $row->amount]])->values()->all(),
                ['cells' => [$sum, $totals[$type]], 'style' => 'total'],
            ];
        }

        return new Report([__('Category') => 'text', __('Amount') => 'money'], $rows, [__('Income minus expense'), $this->minus($totals['income'], $totals['expense'])], __('Transfers between accounts are neither income nor expense.'));
    }

    /** What came in and went out each month and what was left, from the first entry to the last. Every amount says what it is made of. */
    private function monthly(Asked $asked): Report
    {
        $days = Transaction::query()->inLedger()->whereIn('type', ['income', 'expense'])->toBase()->selectRaw('min(transaction_date) as first, max(transaction_date) as last')->first();
        [$from, $to] = $asked->period(
            isset($days->first) ? today()->parse($days->first)->startOfMonth()->toDateString() : null,
            isset($days->last) ? today()->parse($days->last)->endOfMonth()->toDateString() : null,
        );
        $months = $this->inOrder($from, $to)->whereIn('type', ['income', 'expense'])->get()->groupBy(fn (Transaction $entry): string => $entry->transaction_date->format('Y-m-01'));
        $rows = [];

        foreach ($this->spans($from, $to, false) as $month => [$first, $last]) {
            [$in, $out] = ($months->get($month) ?? new Collection)->partition(fn (Transaction $entry): bool => $entry->type === TransactionType::Income);
            $income = $this->sum($in->pluck('effect'));
            $expense = $this->minus('0', $this->sum($out->pluck('effect')));
            $closing = $this->total($last);
            $before = $this->minus($closing, $income, $this->minus('0', $expense));
            $left = [
                ['label' => __('Cash from the previous month'), 'text' => '', 'value' => $before, 'href' => null],
                ['label' => __('Income'), 'text' => '', 'value' => $income, 'href' => null],
                ['label' => __('Expense'), 'text' => '', 'value' => $this->minus('0', $expense), 'href' => null],
            ];
            $rows[] = ['cells' => [$month, $before, $income, $expense, $closing], 'details' => array_filter([
                2 => $this->madeOf($in, true, $first, $last, $asked),
                3 => $this->madeOf($out, false, $first, $last, $asked),
                4 => ['lines' => $left, 'total' => $closing, 'more' => 0, 'href' => null],
            ])];
        }

        $cells = array_column($rows, 'cells');
        [$start, $income, $expense, $end] = [$cells[0][1] ?? '0.00', $this->sum(array_column($cells, 2)), $this->sum(array_column($cells, 3)), $cells[count($cells) - 1][4] ?? '0.00'];
        $note = __('The cash is the money in all accounts together. What an account held when it was opened here counts at the start.');
        $figures = [
            ['label' => __('At the start'), 'value' => $start, 'kind' => 'money'], ['label' => __('Total income'), 'value' => $income, 'kind' => 'money'],
            ['label' => __('Total expense'), 'value' => $expense, 'kind' => 'money'], ['label' => __('Cash at the end'), 'value' => $end, 'kind' => 'money'],
        ];

        if ($asked->wantsDetails()) {
            return new Report([
                __('SL') => 'serial', __('Details') => 'text', __('Category') => 'text', __('Income') => 'money', __('Expense') => 'money', __('Cash') => 'money',
            ], $this->writtenOut($rows), [null, __('All months together'), null, $income, $expense, $end], $note, $figures);
        }

        return new Report([
            __('Month') => 'month', __('Cash from the previous month') => 'money', __('Income') => 'money', __('Expense') => 'money', __('Cash at month end') => 'money',
        ], $rows, [__('Total'), $start, $income, $expense, $end], $note, $figures);
    }

    /**
     * One month in a few figures, to share with everyone. It has no names, only sums and how many (rule F31).
     *
     * @param  string  $month  Its first day
     * @return array{month: string, until: string|null, income: string, expense: string, spent: list<array{name: string, amount: string}>, cash: string, fees: array{paid: int, all: int}|null}|null
     */
    public function ofMonth(string $month): ?array
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])-01$/', $month) !== 1) {
            return null;
        }

        $last = today()->parse($month)->endOfMonth()->toDateString();
        $sums = $this->entries($month, $last)->selectRaw(self::INCOME.' as income, '.self::EXPENSE.' as expense')->first();
        $spent = $this->entries($month, $last)->where('transactions.type', 'expense')->join('categories', 'categories.id', '=', 'transactions.category_id')
            ->groupBy('categories.id', 'name_bn', 'name_en')->selectRaw($this->nameIn('categories').' as name, '.self::EXPENSE.' as amount')
            ->having('amount', '<>', 0)->orderByDesc('amount')->orderBy('categories.id')->get()
            ->map(fn (object $row): array => ['name' => (string) $row->name, 'amount' => (string) $row->amount]);

        // The small ones together, so that the picture stays easy to read.
        if ($spent->count() > self::SPENT) {
            $spent = $spent->take(self::SPENT - 1)->push(['name' => __('All other expenses'), 'amount' => $this->sum($spent->skip(self::SPENT - 1)->pluck('amount'))]);
        }

        $fees = Fees::dues()->where('month', $month)->whereColumn('amount', '>', 'waived_amount')->selectRaw('count(*) as everyone, coalesce(sum(unpaid <= 0), 0) as paid')->first();

        return [
            'month' => $month,
            'until' => $last > today()->toDateString() ? today()->toDateString() : null,
            'income' => $sums->income ?? '0.00',
            'expense' => $sums->expense ?? '0.00',
            'spent' => array_values($spent->all()),
            'cash' => $this->total($last),
            'fees' => (int) ($fees->everyone ?? 0) === 0 ? null : ['paid' => (int) $fees->paid, 'all' => (int) $fees->everyone],
        ];
    }

    /**
     * For a file: every month like a page of a cash book. What was left of the month before, the income and its total,
     * the expenses and their total, and what is left now.
     *
     * @param  list<array{cells: list<string>, details: array<int, Detail>}>  $rows
     * @return list<array{cells: list<string|int|null>, style?: 'heading'|'total', page?: true}>
     */
    private function writtenOut(array $rows): array
    {
        $all = [];

        foreach ($rows as ['cells' => [$month, $before, $income, $expense, $closing], 'details' => $details]) {
            $all[] = ['cells' => [null, Show::month($month), null, null, null, null], 'style' => 'heading', 'page' => true];
            $all[] = ['cells' => [null, __('Cash from the previous month'), null, null, null, $before], 'style' => 'total'];

            foreach ([2 => [__('Income'), __('Total income')], 3 => [__('Expense'), __('Total expense')]] as $column => [$title, $total]) {
                $lines = $details[$column]['lines'] ?? [];
                $amount = fn (string $value): array => $column === 2 ? [$value, null, null] : [null, $value, null];

                if ($lines !== []) {
                    $all[] = ['cells' => [null, $title, null, null, null, null], 'style' => 'total'];
                }

                foreach ($lines as $index => $line) {
                    $all[] = ['cells' => [$index + 1, $line['label'], $line['text'], ...$amount($line['value'])]];
                }

                $all[] = ['cells' => [null, $total, null, ...$amount($column === 2 ? $income : $expense)], 'style' => 'total'];
            }

            // Such as: Cash at month end (৳100 + ৳50 − ৳20).
            $sum = Show::money($before).' + '.Show::money($income).' − '.Show::money($expense);
            $all[] = ['cells' => [null, __('Cash at month end')." ({$sum})", null, null, null, $closing], 'style' => 'heading'];
        }

        return $all;
    }

    /**
     * Who gave the money, each member once, or what it was spent on.
     *
     * @param  Items<int, Transaction>  $entries
     * @return Detail|null
     */
    private function madeOf(Items $entries, bool $isIncome, string $from, string $to, Asked $asked): ?array
    {
        if ($entries->isEmpty()) {
            return null;
        }

        $amount = fn (Transaction $entry): string => $isIncome ? $entry->effect : $this->minus('0', $entry->effect);
        $lines = $entries->groupBy(fn (Transaction $entry): string => $isIncome && $entry->member_id !== null ? "member {$entry->member_id}" : "entry {$entry->id}")
            ->map(function (Items $own) use ($isIncome, $amount, $asked): array {
                $entry = $own->firstOrFail();
                $what = $own->map(fn (Transaction $entry): string => $this->what($entry))->unique()->implode(' + ');
                $name = $isIncome ? $this->who($entry) : (string) $entry->description;

                return [
                    'label' => $name === '' ? $what : $name, 'text' => $name === '' ? '' : $what,
                    'value' => $this->sum($own->map($amount)), 'href' => $own->count() === 1 ? $this->entryLink($entry, $asked) : null,
                ];
            })->values();

        // A file has all of them.
        $most = $asked->wantsDetails() ? $lines->count() : self::LINES;

        return [
            'lines' => $lines->take($most)->all(), 'total' => $this->sum($entries->map($amount)), 'more' => max(0, $lines->count() - $most),
            'href' => '/reports/finance/'.($isIncome ? 'income' : 'expense').'?'.http_build_query(['from' => $from, 'to' => $to]),
        ];
    }

    /**
     * The first and last day of every month or year in a period.
     *
     * @return array<string, array{string, string}>
     */
    private function spans(string $from, string $to, bool $byYear): array
    {
        $spans = [];

        // A period of more than ten years by month is a mistake in typing.
        for ($start = today()->toImmutable()->parse($from); $start->toDateString() <= $to && count($spans) < 120; $start = $end->addDay()) {
            $end = $byYear ? $start->endOfYear()->startOfDay() : $start->endOfMonth()->startOfDay();
            $spans[$start->format($byYear ? 'Y' : 'Y-m-01')] = [$start->toDateString(), min($end->toDateString(), $to)];
        }

        return $spans;
    }

    /** Every single entry of income, or of expenses. */
    private function listed(Asked $asked, bool $isIncome): Report
    {
        [$from, $to] = $asked->period();
        $type = $isIncome ? 'income' : 'expense';
        $category = $asked->choice('category', __('Category'), ['' => __('All')] + $this->choices(Category::query()->where('type', $type)->inOrder()->get()));
        $account = $asked->choice('account', __('Account'), ['' => __('All')] + $this->choices(FinancialAccount::query()->orderBy('id')->get()));
        $entries = $this->inOrder($from, $to)->where('type', $type)->when($category !== '', fn (Query $query) => $query->where('category_id', $category))
            ->when($account !== '', fn (Query $query) => $query->where('financial_account_id', $account))->get();
        $amount = fn (Transaction $entry): string => $isIncome ? $entry->effect : $this->minus('0', $entry->effect);
        $total = $this->sum($entries->map($amount));

        return new Report([
            __('Date') => 'date', ($isIncome ? __('Receipt number') : __('Voucher number')) => 'code', __('Category') => 'text',
            ...($isIncome ? [__('Giver') => 'text', __('Account') => 'text', __('Payment method') => 'text'] : [__('Receiver') => 'text', __('Description') => 'text', __('Account') => 'text']),
            __('Amount') => 'money',
        ], $entries->map(fn (Transaction $entry): array => [
            'cells' => [
                $entry->transaction_date->toDateString(), $entry->documentCode() ?? $entry->code(), $this->what($entry), $this->who($entry),
                ...($isIncome ? [$this->called($entry->account), $this->called($entry->method)] : [$entry->description, $this->called($entry->account)]), $amount($entry),
            ],
            'href' => $this->entryLink($entry, $asked),
        ]), [null, null, __('Total'), null, null, null, $total], __('An entry that was reversed is shown twice, and adds up to zero.'), [
            ['label' => $isIncome ? __('Total income') : __('Total expense'), 'value' => $total, 'kind' => 'money'],
            ['label' => __('Entries'), 'value' => $entries->sum(fn (Transaction $entry): int => $entry->is_reversal ? -1 : 1), 'kind' => 'number'],
        ]);
    }

    /** What came in and went out, line by line, with what was left each time. */
    private function cashbook(Asked $asked): Report
    {
        [$from, $to] = $asked->period();
        $account = $asked->choice('account', __('Account'), ['' => __('All')] + $this->choices(FinancialAccount::query()->orderBy('id')->get()));
        // Moving money between two accounts changes nothing when all accounts are looked at together.
        $entries = $this->inOrder($from, $to)->when($account !== '', fn (Query $query) => $query->where('financial_account_id', $account), fn (Query $query) => $query->whereIn('type', ['income', 'expense']))->get();
        $end = $account === '' ? $this->total($to) : $this->ledger->balance((int) $account, $to);
        $left = $start = Money::toPaisa($end) - Money::toPaisa($this->sum($entries->pluck('effect')));
        [$in, $out] = [0, 0];
        $rows = [['cells' => [$from, null, __('At the start'), null, null, Money::fromPaisa($start)], 'style' => 'heading']];

        foreach ($entries as $entry) {
            $moved = Money::toPaisa($entry->effect);
            // A reversal takes away from the side that its entry was on.
            $isIn = in_array($entry->type, [TransactionType::Income, TransactionType::TransferIn], true);
            $isIn ? $in += $moved : $out -= $moved;
            $left += $moved;
            $details = array_filter([$this->what($entry), $this->who($entry), $account === '' ? $this->called($entry->account) : null]);
            $rows[] = [
                'cells' => [
                    $entry->transaction_date->toDateString(), $entry->documentCode() ?? $entry->code(), implode(' · ', $details),
                    $isIn ? Money::fromPaisa($moved) : null, $isIn ? null : Money::fromPaisa(-$moved), Money::fromPaisa($left),
                ],
                'href' => $this->entryLink($entry, $asked),
            ];
        }

        return new Report([
            __('Date') => 'date', __('Number') => 'code', __('Details') => 'text', __('Money in') => 'money', __('Money out') => 'money', __('Balance') => 'money',
        ], $rows, [null, null, __('Total'), Money::fromPaisa($in), Money::fromPaisa($out), $end], __('Money that an account held when it was opened here counts at the start.'), [
            ['label' => __('At the start'), 'value' => Money::fromPaisa($start), 'kind' => 'money'], ['label' => __('Money in'), 'value' => Money::fromPaisa($in), 'kind' => 'money'],
            ['label' => __('Money out'), 'value' => Money::fromPaisa($out), 'kind' => 'money'], ['label' => __('At the end'), 'value' => $end, 'kind' => 'money'],
        ]);
    }

    /** @return Query<Transaction> */
    private function inOrder(string $from, string $to): Query
    {
        return Transaction::query()->inLedger()->with(['account', 'category', 'method', 'member', 'beneficiary'])
            ->whereBetween('transaction_date', [$from, $to])->orderBy('transaction_date')->orderBy('id');
    }

    /**
     * @param  Collection<int, Category>|Collection<int, FinancialAccount>  $items
     * @return array<int, string>
     */
    private function choices(Collection $items): array
    {
        return $items->mapWithKeys(fn (Category|FinancialAccount $item): array => [$item->id => $this->called($item)])->all();
    }

    private function called(Category|FinancialAccount|PaymentMethod|null $item): string
    {
        return $this->name($item?->name_bn, $item?->name_en);
    }

    private function what(Transaction $entry): string
    {
        $name = $entry->category === null ? ($entry->type === TransactionType::TransferIn ? __('Transfer in') : __('Transfer out')) : $this->called($entry->category);

        return $name.($entry->is_reversal ? ' ('.__('Reversal').')' : '');
    }

    /** A report is passed on, so a person who received help is never named in it, whoever makes it. */
    private function who(Transaction $entry): string
    {
        $party = $entry->party(false);

        return match ($party['kind'] ?? null) {
            null => '',
            'hidden' => __('A person who received help'),
            default => $this->name($party['name_bn'], $party['name']),
        };
    }

    private function entryLink(Transaction $entry, Asked $asked): ?string
    {
        return $asked->can(Ability::TransactionsView) ? "/transactions/{$entry->id}" : null;
    }

    /** Income and expenses by a day, a month, a category and so on. */
    private function grouped(Asked $asked): Report
    {
        [$from, $to] = $asked->period();
        $names = [
            'category' => __('Category'), 'day' => __('Day'), 'month' => __('Month'), 'year' => __('Year'), 'account' => __('Account'), 'method' => __('Payment method'),
            'fund' => __('Fund'), 'member' => __('Member'),
            ...(app(Parts::class)->isOn(Parts::ACTIVITIES) ? ['activity' => __('Activity')] : []),
        ];
        $by = $asked->choice('by', __('Show by'), $names);
        $query = $this->entries($from, $to)->whereIn('transactions.type', ['income', 'expense'])
            ->selectRaw(self::COUNT.' as entries, '.self::INCOME.' as income, '.self::EXPENSE.' as expense');

        if (isset(self::PARTS[$by])) {
            $table = self::PARTS[$by];
            $label = $by === 'activity' ? 'activities.name' : $this->nameIn($table);
            $column = ['account' => 'financial_account_id', 'method' => 'payment_method_id'][$by] ?? "{$by}_id";
            $query->leftJoin($table, "{$table}.id", '=', "transactions.{$column}")->groupBy("{$table}.id")->selectRaw("min({$label}) as label, {$table}.id as part")
                ->orderByRaw("{$table}.id is null")->orderByRaw(self::INCOME.' + '.self::EXPENSE.' desc')->orderBy("{$table}.id");
        } else {
            $day = ['day' => 'transaction_date', 'month' => "date_format(transaction_date, '%Y-%m-01')", 'year' => 'cast(year(transaction_date) as char)'][$by];
            $query->selectRaw("{$day} as label, 1 as part")->groupByRaw($day)->orderByRaw($day);
        }

        $rows = $query->get();
        $income = $this->sum($rows->pluck('income'));
        $expense = $this->sum($rows->pluck('expense'));

        return new Report([
            $names[$by] => ['day' => 'date', 'month' => 'month', 'year' => 'code'][$by] ?? 'text', __('Entries') => 'number', __('Income') => 'money', __('Expense') => 'money', __('Income minus expense') => 'money',
        ], $rows->map(fn (object $row): array => ['cells' => [
            $row->part === null ? __('Not named') : (string) $row->label, (int) $row->entries, $row->income, $row->expense, $this->minus($row->income, $row->expense),
        ]]), [isset(self::PARTS[$by]) || $by === 'year' ? __('Total') : null, (int) $rows->sum('entries'), $income, $expense, $this->minus($income, $expense)]);
    }

    /** What there was at the start and the end of every month or year. */
    private function summary(Asked $asked): Report
    {
        [$from, $to] = $asked->period();
        $byYear = $asked->choice('by', __('Show by'), ['month' => __('Month'), 'year' => __('Year')]) === 'year';
        $part = $byYear ? 'year(transaction_date)' : "date_format(transaction_date, '%Y-%m-01')";
        $sums = $this->entries($from, $to)->whereIn('transactions.type', ['income', 'expense'])->groupByRaw($part)
            ->selectRaw("{$part} as part, ".self::INCOME.' as income, '.self::EXPENSE.' as expense')->get()->keyBy('part');
        $rows = [];

        foreach ($this->spans($from, $to, $byYear) as $key => [, $last]) {
            $own = $sums->get($key);
            $closing = $this->total($last);
            $income = $own->income ?? '0.00';
            $expense = $own->expense ?? '0.00';
            $rows[] = ['cells' => [(string) $key, $this->minus(Money::fromPaisa(Money::toPaisa($closing) + Money::toPaisa($expense)), $income), $income, $expense, $closing]];
        }

        $cells = array_column($rows, 'cells');

        return new Report([
            ($byYear ? __('Year') : __('Month')) => $byYear ? 'code' : 'month', __('At the start') => 'money', __('Income') => 'money', __('Expense') => 'money', __('At the end') => 'money',
        ], $rows, [null, $cells[0][1] ?? null, $this->sum(array_column($cells, 2)), $this->sum(array_column($cells, 3)), $cells[count($cells) - 1][4] ?? null], __('Money that an account held when it was opened here counts at the start.'));
    }

    /** What the foundation has on a day. The accounts and the funds show the same money in two ways. */
    private function position(Asked $asked): Report
    {
        $on = $asked->date('on', __('On'), today()->toDateString());
        $rows = [];
        $total = '0.00';

        foreach ([[Ledger::ACCOUNT, __('Where the money is'), FinancialAccount::query()->orderBy('id')->get()], [Ledger::FUND, __('What the money is for'), Fund::query()->inOrder()->get()]] as [$by, $title, $owners]) {
            $balances = $this->ledger->balances($by, $on);
            $total = $this->sum($balances);
            $rows[] = ['cells' => [$title, null], 'style' => 'heading'];

            foreach ($owners as $owner) {
                if ($owner->is_active || Money::toPaisa($balances[$owner->id] ?? '0.00') !== 0) {
                    $rows[] = ['cells' => [$this->name($owner->name_bn, $owner->name_en), $balances[$owner->id] ?? '0.00']];
                }
            }

            $rows[] = ['cells' => [__('Total'), $total], 'style' => 'total'];
        }

        return new Report([__('Name') => 'text', __('Balance') => 'money'], $rows, [__('All money of the foundation'), $total]);
    }

    /** What went in and out of each account or fund. */
    private function movements(Asked $asked, string $by): Report
    {
        [$from, $to] = $asked->period();
        $isAccount = $by === Ledger::ACCOUNT;
        $closing = $this->ledger->balances($by, $to);
        $moved = $this->entries($from, $to)->groupBy($by)->select($by)->selectRaw(self::INCOME.' as income, '.self::EXPENSE." as expense,
            coalesce(sum(if(transactions.type = 'transfer_in', effect, 0)), 0) as came, coalesce(sum(if(transactions.type = 'transfer_out', -effect, 0)), 0) as went, sum(effect) as net")->get()->keyBy($by);
        $rows = [];

        foreach ($isAccount ? FinancialAccount::query()->orderBy('id')->get() : Fund::query()->inOrder()->get() as $owner) {
            $own = $moved->get($owner->id);
            $end = $closing[$owner->id] ?? '0.00';

            if (! $owner->is_active && $own === null && Money::toPaisa($end) === 0) {
                continue;
            }

            $rows[] = [
                'cells' => [
                    $this->name($owner->name_bn, $owner->name_en), $this->minus($end, $own->net ?? '0.00'), $own->income ?? '0.00', $own->expense ?? '0.00',
                    ...($isAccount ? [$own->came ?? '0.00', $own->went ?? '0.00'] : []), $end,
                ],
                'href' => $isAccount && $asked->can(Ability::AccountsView) ? "/accounts/{$owner->id}/statement?".http_build_query(['from' => $from, 'to' => $to]) : null,
            ];
        }

        $columns = [
            ($isAccount ? __('Account') : __('Fund')) => 'text', __('At the start') => 'money', __('Income') => 'money', __('Expense') => 'money',
            ...($isAccount ? [__('Transfer in') => 'money', __('Transfer out') => 'money'] : []), __('At the end') => 'money',
        ];
        $total = [__('Total')];

        foreach (range(1, count($columns) - 1) as $column) {
            $total[] = $this->sum(array_column(array_column($rows, 'cells'), $column));
        }

        return new Report($columns, $rows, $total, __('Money that an account held when it was opened here counts at the start.'));
    }

    /** What members gave: everyone together, or every entry of one member. */
    private function contributions(Asked $asked): Report
    {
        [$from, $to] = $asked->period();
        $member = $asked->member();
        $income = $this->entries($from, $to)->where('transactions.type', 'income')->join('members', 'members.id', '=', 'transactions.member_id');

        if ($member === null) {
            $rows = $income->join('categories', 'categories.id', '=', 'transactions.category_id')->groupBy('members.id', 'member_no', 'members.name_bn', 'members.name_en')->select('members.id', 'member_no')
                ->selectRaw($this->nameIn('members')." as label, coalesce(sum(if(system_key <=> 'membership_fee', effect, 0)), 0) as fees, sum(effect) as amount")->orderByDesc('amount')->orderBy('member_no')->get();

            return new Report([
                __('Name') => 'text', __('Monthly fees') => 'money', __('Other money') => 'money', __('Total') => 'money',
            ], $rows->map(fn (object $row): array => [
                'cells' => [$row->label, $row->fees, $this->minus($row->amount, $row->fees), $row->amount], 'href' => $asked->can(Ability::MembersView) ? "/members/{$row->id}" : null,
            ]), [__('Total'), $this->sum($rows->pluck('fees')), $this->minus($this->sum($rows->pluck('amount')), $this->sum($rows->pluck('fees'))), $this->sum($rows->pluck('amount'))], isNumbered: true);
        }

        $rows = $income->where('members.id', $member->id)->join('categories', 'categories.id', '=', 'transactions.category_id')->join('funds', 'funds.id', '=', 'transactions.fund_id')
            ->select('transactions.id', 'number', 'transaction_date', 'effect', 'is_reversal')->selectRaw($this->nameIn('categories').' as category, '.$this->nameIn('funds').' as fund')
            ->orderBy('transaction_date')->orderBy('transactions.id')->get();

        return new Report([__('Date') => 'date', __('Number') => 'code', __('Category') => 'text', __('Fund') => 'text', __('Amount') => 'money'], $rows->map(fn (object $row): array => [
            'cells' => [$row->transaction_date, (new Transaction)->forceFill(['number' => $row->number])->code(), $row->category.($row->is_reversal ? ' ('.__('Reversal').')' : ''), $row->fund, $row->effect],
            'href' => $asked->can(Ability::TransactionsView) ? "/transactions/{$row->id}" : null,
        ]), [null, null, __('Total'), null, $this->sum($rows->pluck('effect'))]);
    }

    private function total(string $on): string
    {
        return $this->sum($this->ledger->balances(Ledger::ACCOUNT, $on));
    }
}
