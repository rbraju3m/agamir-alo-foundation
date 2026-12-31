<?php

use App\Enums\MemberStatus;
use App\Enums\TeamRole;
use App\Enums\TeamStatus;
use App\Enums\TransactionType;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Category;
use App\Models\FeeRate;
use App\Models\FinancialAccount;
use App\Models\Member;
use App\Models\MembershipDue;
use App\Models\MemberType;
use App\Models\ReversalRequest;
use App\Models\Team;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Fees;
use App\Services\Ledger;
use App\Services\MemberRegister;
use App\Services\Settings;
use App\Services\Transactions;
use App\Support\Money;
use App\Support\Show;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-12-25 12:00:00');
    $this->actingAs(superAdmin());
});

/** What the page of a report gets. */
function reportPage(string $address): object
{
    return (object) test()->get("/reports/{$address}")->assertOk()->inertiaProps();
}

/** @return array{0: FinancialAccount, 1: Member} Some money of every kind */
function someMoney(): array
{
    $account = account('1000', '200');
    $member = Member::factory()->create();
    postedEntry('income', $account, '700.50', ['member_id' => $member->id, 'transaction_date' => '2026-03-10']);
    postedEntry('income', $account, '99.50', ['transaction_date' => '2026-12-01']);
    postedEntry('expense', $account, '300', ['transaction_date' => '2026-12-02', 'activity_id' => activity()->id]);
    $wrong = postedEntry('expense', $account, '50', ['transaction_date' => '2026-12-03']);
    app(Transactions::class)->requestReversal($wrong, 'ভুল', User::factory()->create());
    app(Transactions::class)->approveReversal(ReversalRequest::query()->sole(), User::factory()->create());

    return [$account, $member];
}

test('every finance report agrees with the ledger', function () {
    [$account] = someMoney();
    $balance = balanceOf($account);
    expect($balance)->toBe('1700.00');

    expect(reportPage('finance/statement')->total[1])->toBe('500.00');

    foreach (['category', 'day', 'month', 'year', 'account', 'method', 'fund', 'member', 'activity'] as $by) {
        $total = reportPage("finance/entries?by={$by}")->total;
        expect(array_slice($total, 2))->toBe(['800.00', '300.00', '500.00']);
    }

    foreach (['month', 'year'] as $by) {
        $summary = reportPage("finance/summary?by={$by}");
        expect(array_slice($summary->total, 1))->toBe(['1200.00', '800.00', '300.00', '1700.00'])->and($summary->rows)->toHaveCount($by === 'month' ? 12 : 1);
    }

    expect(reportPage('finance/position')->total[1])->toBe($balance)
        ->and(reportPage('finance/position?on=2026-03-09')->total[1])->toBe('1200.00')
        ->and(reportPage('finance/accounts')->total)->toBe(['Total', '1200.00', '800.00', '300.00', '0.00', '0.00', $balance])
        ->and(reportPage('finance/funds')->total)->toBe(['Total', '1200.00', '800.00', '300.00', $balance])
        ->and(reportPage('finance/contributions')->total[4])->toBe('700.50')
        ->and(reportPage('finance/statement?from=2026-04-01&to=2026-11-30')->total[1])->toBe('0.00');
});

test('fee reports agree with what the fee pages say', function () {
    $type = MemberType::query()->orderBy('id')->firstOrFail();
    app(Settings::class)->put(Settings::FEES, ['start_month' => '2026-10-01']);
    FeeRate::create(['member_type_id' => $type->id, 'effective_from' => '2026-10-01', 'amount' => '300']);
    [$first, $second] = array_map(fn (string $name): Member => app(MemberRegister::class)->add(['name_bn' => $name, 'joined_on' => '2025-01-01', 'member_type_id' => $type->id], MemberStatus::Active), ['রহিম', 'করিম']);

    app(Fees::class)->createDues();
    $this->post('/fees/collection', [
        'transaction_date' => '2026-12-10', 'financial_account_id' => account()->id, 'payment_method_id' => (int) DB::table('payment_methods')->min('id'), 'request_key' => (string) Str::uuid(),
        'payments' => [['member_id' => $first->id, 'amount' => '750']],
    ])->assertSessionHasNoErrors();

    $owed = (string) Fees::owed()->sum('unpaid');
    expect(Money::toPaisa(reportPage('fees/dues')->total[5]))->toBe(Money::toPaisa($owed))
        ->and(reportPage('fees/dues-months')->total[5])->toBe(Money::fromPaisa(Money::toPaisa($owed)))
        ->and(reportPage('fees/dues-all')->total[6])->toBe(Money::fromPaisa(Money::toPaisa($owed)))
        ->and(reportPage('fees/payments')->total[6])->toBe('750.00')
        ->and(reportPage("fees/payments?member={$second->id}")->rows)->toBe([]);

    foreach (['month', 'member'] as $by) {
        $total = array_slice(reportPage("fees/history?by={$by}&from=2026-10-01")->total, -4);
        expect($total)->toBe(['1800.00', '0.00', '750.00', Money::fromPaisa(Money::toPaisa($owed))]);
    }
});

test('unpaid months are listed by month, by member and in the register of a year', function () {
    $type = MemberType::query()->orderBy('id')->firstOrFail();
    app(Settings::class)->put(Settings::FEES, ['start_month' => '2026-10-01']);
    FeeRate::create(['member_type_id' => $type->id, 'effective_from' => '2026-10-01', 'amount' => '300']);
    [$first, $second] = array_map(fn (string $name): Member => app(MemberRegister::class)->add(['name_bn' => $name, 'joined_on' => '2025-01-01', 'member_type_id' => $type->id], MemberStatus::Active), ['রহিম', 'করিম']);
    app(Fees::class)->createDues();
    // The first pays October, November, December, January and a part of February 2027.
    app(Fees::class)->collect(
        [['member_id' => $first->id, 'amount' => '1300', 'reference_no' => null]],
        ['transaction_date' => '2026-12-10', 'financial_account_id' => account()->id, 'payment_method_id' => (int) DB::table('payment_methods')->min('id')], (string) Str::uuid(), User::query()->firstOrFail(),
    );
    app(Fees::class)->collect(
        [['member_id' => $second->id, 'amount' => '400', 'reference_no' => null]],
        ['transaction_date' => '2026-12-10', 'financial_account_id' => account()->id, 'payment_method_id' => (int) DB::table('payment_methods')->min('id')], (string) Str::uuid(), User::query()->firstOrFail(),
    );
    app(Fees::class)->waive(MembershipDue::query()->where('member_id', $second->id)->where('month', '2026-12-01')->sole(), 'অসুস্থ', User::query()->firstOrFail());

    $months = reportPage('fees/dues-months');
    expect(array_column($months->rows, 'cells'))->toBe([['2026-11-01', 1, '600.00', '0.00', '400.00', '200.00']])
        ->and($months->rows[0]['href'])->toBe('/reports/fees/dues-all?month=2026-11-01')
        ->and(array_column($months->figures, 'value'))->toBe(['200.00', 1, 1]);
    expect(array_column(reportPage('fees/dues-all?month=2026-11-01')->rows, 'cells'))->toBe([[1, 'করিম', '2026-11-01', '300.00', '0.00', '100.00', '200.00']])
        ->and(reportPage("fees/dues-all?member={$first->id}")->rows)->toBe([]);

    $register = reportPage('fees/register');
    expect(array_slice($register->rows[0]['cells'], 10))->toBe([null, '300.00', '300.00', '300.00', '900.00', '0.00'])
        ->and(array_slice($register->rows[1]['cells'], 10))->toBe([null, '300.00', '-200.00', '0.00', '400.00', '200.00'])
        ->and(array_slice($register->total, -2))->toBe(['1300.00', '200.00']);
    // A part of a coming month is paid, and nobody owes the rest yet.
    expect(array_slice(reportPage('fees/register?year=2027')->rows[0]['cells'], 2, 3))->toBe(['300.00', '100.00', null])
        ->and(array_slice(reportPage('fees/register?year=2027')->total, -2))->toBe(['400.00', '0.00']);
});

test('all income, all expenses and the cash book agree with the ledger', function () {
    [$account, $member] = someMoney();
    $income = reportPage('finance/income');
    expect($income->rows)->toHaveCount(2)->and($income->total[6])->toBe('800.00')->and($income->rows[0]['cells'][3])->toBe($member->name_en ?? $member->name_bn);
    // The wrong expense and its reversal are both there, and are no money together.
    $expense = reportPage('finance/expense');
    expect($expense->rows)->toHaveCount(3)->and($expense->total[6])->toBe('300.00')->and($expense->figures[1]['value'])->toBe(1);
    expect(reportPage('finance/income?category=999')->total[6])->toBe('800.00'); // Not a category, so all of them.

    foreach (['', "&account={$account->id}"] as $only) {
        $book = reportPage("finance/cashbook?from=2026-04-01{$only}");
        expect($book->rows[0]['cells'][5])->toBe('1900.50')->and(array_slice($book->total, 3))->toBe(['99.50', '300.00', balanceOf($account)])
            ->and(last($book->rows)['cells'][5])->toBe(balanceOf($account));
    }

    $other = account();
    $details = ['transaction_date' => '2026-12-20', 'amount' => '100', 'fund_id' => (int) DB::table('funds')->min('id'), 'reference_no' => null, 'description' => null];
    app(Transactions::class)->transfer($account->id, $other->id, $details, (string) Str::uuid(), User::query()->firstOrFail());
    expect(reportPage('finance/cashbook')->total[5])->toBe('1700.00')
        ->and(reportPage("finance/cashbook?account={$other->id}")->total)->toBe([null, null, 'Total', '100.00', '0.00', '100.00']);
});

test('the monthly cash report runs from the first entry to the last, and says what each amount is made of', function () {
    [$account, $member] = someMoney();
    postedEntry('income', $account, '50', ['member_id' => $member->id, 'transaction_date' => '2026-03-20']);
    $person = Beneficiary::create(['name' => 'Secret Person']);
    postedEntry('expense', $account, '20', ['beneficiary_id' => $person->id, 'transaction_date' => '2026-05-05', 'description' => 'চিকিৎসা']);
    $report = reportPage('finance/monthly');
    $rows = collect($report->rows)->keyBy('cells.0');

    expect(array_column($report->filters, 'value'))->toBe(['2026-03-01', '2026-12-31'])
        ->and($rows)->toHaveCount(10)
        ->and($rows['2026-03-01']['cells'])->toBe(['2026-03-01', '1200.00', '750.50', '0.00', '1950.50'])
        ->and($rows['2026-04-01']['cells'])->toBe(['2026-04-01', '1950.50', '0.00', '0.00', '1950.50'])
        ->and($rows['2026-12-01']['cells'])->toBe(['2026-12-01', '1930.50', '99.50', '300.00', balanceOf($account)])
        ->and($report->total)->toBe(['Total', '1200.00', '850.00', '320.00', balanceOf($account)]);

    // The member gave twice and is one line. A month without entries has only its cash.
    $gave = $rows['2026-03-01']['details'][2];
    expect($gave['lines'])->toHaveCount(1)->and($gave['lines'][0])->toMatchArray(['label' => $member->name_en ?? $member->name_bn, 'value' => '750.50', 'href' => null])
        ->and($gave['href'])->toBe('/reports/finance/income?from=2026-03-01&to=2026-03-31')
        ->and(array_keys($rows['2026-04-01']['details']))->toBe([4])
        ->and($rows['2026-05-01']['details'][3]['lines'][0])->toMatchArray(['label' => 'চিকিৎসা', 'value' => '20.00'])
        ->and(json_encode($report->rows))->not->toContain('Secret Person');

    foreach ($rows as $row) {
        foreach ($row['details'] as $column => $detail) {
            expect($detail['total'])->toBe($row['cells'][$column])
                ->and(array_sum(array_map(fn (array $line): int => Money::toPaisa($line['value']), $detail['lines'])))->toBe(Money::toPaisa($detail['total']));
        }
    }

    // Without the permission to open entries there are no links to them.
    $this->actingAs(userWith('reports.finance'));
    expect(json_encode(reportPage('finance/monthly')->rows))->not->toContain('transactions\\/');
    $this->actingAs(superAdmin())->get('/reports/finance/monthly?from=2026-05-10&to=2026-05-20')->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.cells', ['2026-05-01', '1930.50', '0.00', '0.00', '1930.50']));

    // A file can be only the table, or have the lines of every month under it. The page never changes.
    $csv = fn (string $more): string => $this->get("/reports/finance/monthly?format=csv{$more}")->assertOk()->streamedContent();
    $giver = $member->name_en ?? $member->name_bn;
    expect($csv(''))->not->toContain($giver)
        ->and($csv('&details=1'))->toContain($giver, 'চিকিৎসা', '750.50')->not->toContain('Secret Person')
        ->and(AuditLog::query()->where('module', 'reports')->latest('id')->firstOrFail()->new_values)->toMatchArray(['format' => 'csv', 'details' => true])
        ->and(reportPage('finance/monthly?details=1')->columns)->toHaveCount(5);
    // Each month begins with the cash of the month before, and ends with its own.
    expect($csv('&details=1'))->toContain('"Cash from the previous month",,,,1200.00', '"Total income",,750.50', '"Cash at month end (৳1,200 + ৳750.50 − ৳0)",,,,1950.50', '"Cash from the previous month",,,,1950.50', '"All months together",,850.00,320.00,'.balanceOf($account));
    $this->get('/reports/finance/monthly?format=xlsx&details=1')->assertDownload('finance-monthly-details-2026-12-25.xlsx');
    expect(substr((string) $this->get('/reports/finance/monthly?format=pdf&details=1')->assertDownload('finance-monthly-details-2026-12-25.pdf')->getContent(), 0, 5))->toBe('%PDF-');

    app()->setLocale('bn');
    User::query()->update(['locale' => 'bn']);
    $this->actingAs(User::query()->firstOrFail());
    expect($this->get('/reports/finance/monthly?format=csv')->streamedContent())->toContain('মোট', '2026-03');
});

/** What the picture of a month is made of, asked for as the page does. */
function sharedMonth(string $month): ?array
{
    return test()->get("/reports/finance/monthly?share={$month}", [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Reports/Show', 'X-Inertia-Partial-Data' => 'shared_month',
    ])->assertOk()->json('props.shared_month');
}

test('the picture of a month has the amounts of the monthly cash report, and no names', function () {
    [$account] = someMoney();
    $person = Beneficiary::create(['name' => 'Secret Person']);
    postedEntry('expense', $account, '20', ['beneficiary_id' => $person->id, 'transaction_date' => '2026-05-05', 'description' => 'For Secret Person']);
    $this->actingAs(userWith('reports.finance'));
    $page = reportPage('finance/monthly');
    expect(property_exists($page, 'shared_month'))->toBeFalse();

    foreach ($page->rows as ['cells' => [$month, , $income, $expense, $cash]]) {
        $shared = sharedMonth($month);
        expect($shared)->toMatchArray(['month' => $month, 'income' => $income, 'expense' => $expense, 'cash' => $cash, 'fees' => null])
            ->and(array_sum(array_map(fn (array $part): int => Money::toPaisa($part['amount']), $shared['spent'])))->toBe(Money::toPaisa($expense))
            ->and(json_encode($shared))->not->toContain('Secret');
    }

    // The month that is not over says until when it is.
    expect(sharedMonth('2026-12-01')['until'])->toBe('2026-12-25')->and(sharedMonth('2026-05-01')['until'])->toBeNull();

    foreach (['', '2026-13-01', '2026-05-02', 'nothing'] as $wrong) {
        expect(sharedMonth($wrong))->toBeNull();
    }

    $this->actingAs(userWith('reports.fees'))->get('/reports/finance/monthly?share=2026-05-01')->assertForbidden();
});

test('the picture of a month puts small expenses together', function () {
    $account = account('1000');
    $categories = Category::query()->where('type', 'expense')->orderBy('id')->take(8)->get();

    foreach ($categories as $index => $category) {
        postedEntry('expense', $account, (string) (10 + $index), ['category_id' => $category->id, 'transaction_date' => '2026-05-05']);
    }

    $spent = sharedMonth('2026-05-01')['spent'];
    expect(array_column($spent, 'amount'))->toBe(['17.00', '16.00', '15.00', '14.00', '13.00', '33.00'])->and($spent[5]['name'])->toBe('All other expenses');
});

test('the picture of a month counts who has paid the whole fee of it', function () {
    $members = Member::factory()->count(5)->create();
    $states = [['paid' => '300'], ['paid' => '100'], [], ['waived' => '300'], ['waived' => '100', 'paid' => '200']];

    foreach ($members as $index => $member) {
        $due = $member->dues()->create(['month' => '2026-05-01', 'amount' => '300', 'source' => 'system']);
        $state = $states[$index];
        DB::table('membership_dues')->where('id', $due->id)->update(['waived_amount' => $state['waived'] ?? 0, 'waived_at' => isset($state['waived']) ? now() : null]);

        if (isset($state['paid'])) {
            $entry = postedEntry('income', account(), $state['paid'], ['member_id' => $member->id, 'transaction_date' => '2026-05-05']);
            DB::table('fee_allocations')->insert(['transaction_id' => $entry->id, 'membership_due_id' => $due->id, 'amount' => $state['paid']]);
        }
    }

    // Someone whose whole month was waived had nothing to pay.
    expect(sharedMonth('2026-05-01')['fees'])->toBe(['paid' => 2, 'all' => 4]);
});

test('the monthly cash report shows a hundred lines of an amount, and its file has all of them', function () {
    $account = account('1000');
    $form = Arr::except(entryForm('expense', $account, '1', ['transaction_date' => '2026-05-05']), 'request_key');

    foreach (range(1, 101) as $number) {
        app(Transactions::class)->recordOld(TransactionType::Expense, [...$form, 'description' => "Line {$number}."], (string) Str::uuid(), User::query()->firstOrFail());
    }

    $detail = reportPage('finance/monthly')->rows[0]['details'][3];
    expect($detail['lines'])->toHaveCount(100)->and($detail)->toMatchArray(['more' => 1, 'total' => '101.00']);
    $file = $this->get('/reports/finance/monthly?format=csv&details=1')->assertOk()->streamedContent();
    expect($file)->toContain('Line 1.', 'Line 100.', 'Line 101.');
});

test('member and activity reports list everyone once', function () {
    someMoney();
    Member::factory()->count(2)->create();
    expect(reportPage('members/list')->rows)->toHaveCount(Member::query()->count());

    foreach (['by-status', 'by-type', 'advisors', 'committee', 'teams'] as $name) {
        reportPage("members/{$name}");
    }

    $budget = reportPage('activities/budget');
    expect($budget->rows)->toHaveCount(1)->and(json_encode($budget->rows))->toContain('300.00');
    reportPage('activities/list');
    reportPage('activities/participation');
    $this->get('/reports/members/nothing')->assertNotFound();

    foreach (['members', 'activities', 'fees', 'finance'] as $group) {
        $this->get("/reports/{$group}")->assertInertia(fn ($page) => $page->component('Reports/Index')->where('group', $group)->has('reports.0.title'));
    }
});

test('a report is downloaded with its totals, by those who may, and that is logged', function () {
    someMoney();
    $csv = $this->get('/reports/finance/statement?format=csv')->assertOk()->assertDownload('finance-statement-2026-12-25.csv')->streamedContent();
    expect($csv)->toContain('Income minus expense', '500.00');
    $log = AuditLog::query()->where('module', 'reports')->sole();
    expect($log)->event->toBe('exported')->new_values->toMatchArray(['report' => 'finance/statement', 'format' => 'csv', 'from' => '2026-01-01']);

    $pdf = $this->get('/reports/finance/income?format=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload('finance-income-2026-12-25.pdf');
    expect(substr((string) $pdf->getContent(), 0, 5))->toBe('%PDF-');
    $this->assertDatabaseHas('audit_logs', ['module' => 'reports', 'event' => 'exported', 'new_values->format' => 'pdf']);
    $excel = $this->get('/reports/finance/entries?format=xlsx')->streamedContent();
    expect(substr($excel, 0, 2))->toBe('PK');
    $this->actingAs(userWith('reports.finance'))->get('/reports/finance/statement')->assertInertia(fn ($page) => $page->where('may_export', false));
    $this->get('/reports/finance/statement?format=csv')->assertForbidden();
    $this->get('/reports/finance/statement?format=pdf')->assertForbidden();
    $this->get('/reports/fees')->assertForbidden();
});

test('a wrong date or choice falls back, and an end before the start is mended', function () {
    $filters = collect(reportPage('finance/entries?from=2026-02-31&to=nonsense&by=%27')->filters)->pluck('value', 'name')->all();
    expect($filters)->toBe(['from' => '2026-01-01', 'to' => '2026-12-25', 'by' => 'category']);
    reportPage('finance/summary?from=2026-12-01&to=2026-01-01');
});

test('names of people who received help never reach a finance report', function () {
    [$account] = someMoney();
    $person = Beneficiary::create(['name' => 'Secret Person']);
    postedEntry('expense', $account, '100', ['beneficiary_id' => $person->id]);
    $all = collect(['statement', 'monthly', 'income', 'expense', 'cashbook', 'entries', 'summary', 'position', 'accounts', 'funds', 'contributions'])->map(fn (string $name): string => json_encode(reportPage("finance/{$name}")));
    expect($all->implode(''))->not->toContain('Secret Person');
});

test('the dashboard agrees with the ledger, and shows each part only to those who may see it', function () {
    [$account] = someMoney();
    $page = (object) $this->get('/dashboard')->inertiaProps();
    expect($page->accounts['total'])->toBe(balanceOf($account))
        ->and($page->money['all'])->toBe(['income' => '800.00', 'expense' => '300.00'])
        ->and($page->money['month'])->toBe(['income' => '99.50', 'expense' => '300.00'])
        ->and($page->money['months'])->toHaveCount(12)
        ->and($page->activities['ongoing'])->toBe(1)
        ->and(app(Ledger::class)->problems())->toBe([])
        ->and(Transaction::query()->count())->toBe(5);

    $parts = ['members', 'committee', 'advisors', 'teams', 'accounts', 'money', 'waiting', 'fees', 'activities', 'reminders', 'recent', 'changes'];
    $this->actingAs(userWith())->get('/dashboard')->assertInertia(fn ($page) => collect($parts)->each(fn (string $part) => $page->where($part, null)));
    $this->actingAs(userWith('members.view'))->get('/dashboard')->assertInertia(fn ($page) => $page->where('money', null)->where('members.active', Member::query()->count())->etc());
});

test('every report can be opened, and be made as a PDF, in both languages', function (string $language) {
    someMoney();
    $type = MemberType::query()->orderBy('id')->firstOrFail();
    app(Settings::class)->put(Settings::FEES, ['start_month' => '2026-10-01']);
    FeeRate::create(['member_type_id' => $type->id, 'effective_from' => '2026-10-01', 'amount' => '300']);
    app(MemberRegister::class)->add(['name_bn' => 'রহিম <b>', 'joined_on' => '2025-01-01', 'member_type_id' => $type->id], MemberStatus::Active);
    app(Fees::class)->createDues();
    User::query()->update(['locale' => $language]);
    $this->actingAs(User::query()->firstOrFail());

    foreach (['members', 'activities', 'fees', 'finance'] as $group) {
        $first = reportPage($group);

        foreach ($first->reports as $report) {
            $page = reportPage("{$group}/{$report['name']}");
            expect(array_unique(array_map(count(...), [...array_column($page->rows, 'cells'), ...($page->total === null ? [] : [$page->total])])))->each->toBe(count($page->columns));
            expect(substr((string) $this->get("/reports/{$group}/{$report['name']}?format=pdf")->assertOk()->getContent(), 0, 5))->toBe('%PDF-');
        }
    }
})->with(['bn', 'en']);

test('dates and amounts on paper look like those on the screen', function () {
    app()->setLocale('bn');
    // The letter য় can be written in two ways that look the same.
    $months = str_replace("\u{09DF}", "\u{09AF}\u{09BC}", [Show::month('2026-01-01'), Show::month('2026-02-01'), 'জানুয়ারি ২০২৬', 'ফেব্রুয়ারি ২০২৬']);
    expect(array_slice($months, 0, 2))->toBe(array_slice($months, 2))
        ->and([Show::date('2026-01-05'), Show::money('-1250.50'), Show::number(1250)])->toBe(['৫ জানু, ২০২৬', '−৳১,২৫০.৫০', '১,২৫০']);
    app()->setLocale('en');
    expect([Show::month('2026-01-01'), Show::date('2026-01-05'), Show::money('0.00')])->toBe(['January 2026', '5 Jan 2026', '৳0']);
});

test('reports about members count their rows and leave out the member number', function () {
    $this->actingAs(superAdmin());
    $members = collect([701, 702, 703])->map(fn (int $number): Member => Member::factory()->create(['member_no' => $number, 'status' => MemberStatus::Active, 'mobile' => null]));
    $list = reportPage('members/list');
    expect($list->columns[0])->toMatchArray(['title' => __('SL'), 'kind' => 'serial'])
        ->and(array_map(fn (array $row): mixed => $row['cells'][0], $list->rows))->toBe(range(1, count($list->rows)))
        ->and(json_encode($list->rows))->not->toContain('701,')
        ->and($list->total[0])->toBeNull();

    // Each team starts from 1 again, below its heading.
    foreach (['ক', 'খ'] as $index => $name) {
        $team = Team::create(['name_bn' => $name, 'size' => 5, 'formed_on' => '2026-01-01', 'status' => TeamStatus::Forming]);
        $members->take(2 - $index)->each(fn (Member $member) => $team->places()->create(['member_id' => $member->id, 'role' => TeamRole::Member, 'started_on' => '2026-01-01']));
    }

    expect(array_map(fn (array $row): mixed => $row['cells'][0], reportPage('members/teams')->rows))->toBe([null, 1, 2, null, 1]);

    foreach (['/reports/members/list?format=csv', '/members/export?format=csv'] as $address) {
        expect($this->get($address)->assertOk()->streamedContent())->toContain(__('SL'), "\n1,")->not->toContain('701');
    }
});
