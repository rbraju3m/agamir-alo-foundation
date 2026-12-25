<?php

use App\Enums\MemberStatus;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\FeeRate;
use App\Models\FinancialAccount;
use App\Models\Member;
use App\Models\MemberType;
use App\Models\ReversalRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Fees;
use App\Services\Ledger;
use App\Services\MemberRegister;
use App\Services\Settings;
use App\Services\Transactions;
use App\Support\Money;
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
        ->and(reportPage('fees/payments')->total[6])->toBe('750.00')
        ->and(reportPage("fees/payments?member={$second->id}")->rows)->toBe([]);

    foreach (['month', 'member'] as $by) {
        $total = array_slice(reportPage("fees/history?by={$by}&from=2026-10-01")->total, -4);
        expect($total)->toBe(['1800.00', '0.00', '750.00', Money::fromPaisa(Money::toPaisa($owed))]);
    }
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
});

test('a report is downloaded with its totals, by those who may, and that is logged', function () {
    someMoney();
    $csv = $this->get('/reports/finance/statement?format=csv')->assertOk()->assertDownload('finance-statement-2026-12-25.csv')->streamedContent();
    expect($csv)->toContain('Income minus expense', '500.00');
    $log = AuditLog::query()->where('module', 'reports')->sole();
    expect($log)->event->toBe('exported')->new_values->toMatchArray(['report' => 'finance/statement', 'format' => 'csv', 'from' => '2026-01-01']);

    $excel = $this->get('/reports/finance/entries?format=xlsx')->streamedContent();
    expect(substr($excel, 0, 2))->toBe('PK');
    $this->actingAs(userWith('reports.finance'))->get('/reports/finance/statement')->assertInertia(fn ($page) => $page->where('may_export', false));
    $this->get('/reports/finance/statement?format=csv')->assertForbidden();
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
    $all = collect(['statement', 'entries', 'summary', 'position', 'accounts', 'funds', 'contributions'])->map(fn (string $name): string => json_encode(reportPage("finance/{$name}")));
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
