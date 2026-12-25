<?php

use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Category;
use App\Models\FinancialAccount;
use App\Models\Fund;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Services\Ledger;
use App\Support\Money;
use Database\Seeders\FinanceSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    $this->travelTo('2026-12-25 12:00:00');
    $this->actingAs(superAdmin());
});

function accountForm(array $changes = []): array
{
    return ['name_bn' => 'হাতে নগদ', 'type' => 'cash', 'opened_on' => '2026-01-01', 'is_active' => true, 'openings' => [], ...$changes];
}

test('an account is added with what it holds of each fund', function () {
    $this->post('/accounts', accountForm(['openings' => [fundId() => '১০,০০০', fundId(false) => '2500.50']]))->assertSessionHasNoErrors();
    expect(balanceOf(FinancialAccount::query()->sole()))->toBe('12500.50');
    $this->get('/accounts')->assertInertia(fn (Page $page) => $page->where('total', '12500.50')->where('funds.0.balance', '10000.00')->where('funds.1.balance', '2500.50'));
});

test('an opening balance can be corrected, but not after the books are locked or below what was spent', function () {
    $account = account('1000');
    postedEntry('expense', $account, '800', ['transaction_date' => '2026-02-01']);
    $save = fn (array $changes) => $this->put("/accounts/{$account->id}", accountForm(['openings' => [fundId() => '1000'], ...$changes]));

    $save(['openings' => [fundId() => '799']])->assertSessionHasErrors('openings');
    $save(['openings' => [fundId(false) => '1000']])->assertSessionHasErrors('openings'); // The money spent was not Zakat.
    $save(['opened_on' => '2026-02-02'])->assertSessionHasErrors('opened_on');
    $save(['openings' => [fundId() => '900']])->assertSessionHasNoErrors();
    expect(balanceOf($account))->toBe('100.00');

    $this->put('/books/lock', ['locked_until' => '2026-01-31']);
    $save(['openings' => [fundId() => '950']])->assertSessionHasErrors('opened_on');
    $save(['name_bn' => 'নতুন নাম', 'openings' => [fundId() => '900']])->assertSessionHasNoErrors();
    expect(AuditLog::query()->where('event', 'opening_changed')->count())->toBe(1)->and(app(Ledger::class)->problems())->toBe([]);
});

test('an account with money cannot be made inactive', function () {
    $account = account('1000');
    $this->put("/accounts/{$account->id}", accountForm(['openings' => [fundId() => '1000'], 'is_active' => false]))->assertSessionHasErrors('is_active');
    expect($account->fresh()->is_active)->toBeTrue();
    postedEntry('expense', $account, '1000');
    $this->put("/accounts/{$account->id}", accountForm(['openings' => [fundId() => '1000'], 'is_active' => false]))->assertSessionHasNoErrors();
});

test('the account number is encrypted, masked, and logged each time someone sees it', function () {
    $this->post('/accounts', accountForm(['identifier' => '1234567890123']));
    $account = FinancialAccount::query()->sole();
    expect(DB::table('financial_accounts')->value('identifier_encrypted'))->not->toContain('1234567890123');
    $this->get('/accounts')->assertDontSee('1234567890123')->assertInertia(fn (Page $page) => $page->where('accounts.0.identifier', '•••• 0123'));
    $this->get("/accounts/{$account->id}/identifier")->assertJson(['identifier' => '1234567890123']);
    $this->put("/accounts/{$account->id}", accountForm(['identifier' => '']))->assertSessionHasNoErrors();
    expect($account->fresh()->identifier_encrypted)->toBe('1234567890123')
        ->and(AuditLog::query()->where('event', 'identifier_seen')->count())->toBe(1)
        ->and(AuditLog::query()->get()->toJson())->not->toContain('1234567890123');
});

test('a statement starts with what was there before and ends with the balance', function () {
    $account = account('1000');
    postedEntry('income', $account, '500', ['transaction_date' => '2026-03-05']);
    postedEntry('expense', $account, '200', ['transaction_date' => '2026-03-05']);
    postedEntry('income', $account, '50', ['transaction_date' => '2026-04-01']);
    $see = fn (string $from, string $to, string $opening, string $closing, array $running) => $this->get("/accounts/{$account->id}/statement?from={$from}&to={$to}")
        ->assertInertia(fn (Page $page) => $page->where('opening', $opening)->where('closing', $closing)->where('rows', fn ($rows) => collect($rows)->pluck('balance')->all() === $running));

    $see('2026-03-01', '2026-03-31', '1000.00', '1300.00', ['1500.00', '1300.00']);
    $see('2026-04-01', '2026-12-25', '1300.00', '1350.00', ['1350.00']);
    $see('2025-01-01', '2026-02-01', '1000.00', '1000.00', []);
    $see('2026-03-06', '2026-03-31', '1300.00', '1300.00', []);
});

test('a comparison with a statement needs a reason for a difference and changes no money', function () {
    $account = account('1000');
    $send = fn (array $input) => $this->post("/accounts/{$account->id}/reconciliations", ['as_of' => '2026-12-24', ...$input]);
    $send(['statement_balance' => '950'])->assertSessionHasErrors('reason');
    $send(['statement_balance' => '950', 'reason' => 'ব্যাংক চার্জ'])->assertSessionHasNoErrors();
    $send(['statement_balance' => '1,000'])->assertSessionHasNoErrors();
    $send(['statement_balance' => '1000', 'as_of' => '2025-12-31'])->assertSessionHasErrors('as_of');
    expect($account->reconciliations()->pluck('difference')->all())->toBe(['-50.00', '0.00'])->and(balanceOf($account))->toBe('1000.00');
});

test('the check finds books that were changed behind the system', function (Closure $damage) {
    $account = account('1000');
    postedEntry('income', $account);
    postedEntry('income', $account);
    postedEntry('expense', $account);
    $this->artisan('ledger:check')->assertSuccessful();
    $damage();
    $this->artisan('ledger:check')->assertFailed();
})->with([
    'a missing receipt' => fn () => DB::table('transactions')->where('document_no', 1)->where('type', 'income')->delete(),
    'a reversal without its entry' => fn () => DB::table('transactions')->where('type', 'expense')->update(['status' => 'reversed']),
    'an expense without approval' => fn () => DB::table('transactions')->where('type', 'expense')->update(['approved_by' => null]),
    'half a transfer' => fn () => DB::table('transactions')->where('type', 'expense')->update(['type' => 'transfer_out']),
]);

test('lists of finance keep what is in use and what the system needs', function () {
    $item = fn (array $changes = []) => ['name_bn' => 'নতুন', 'sort_order' => 1, 'is_active' => true, ...$changes];
    $fee = Category::query()->where('system_key', 'membership_fee')->sole();
    $general = Fund::query()->where('system_key', 'general')->sole();
    $this->put("/setup/categories/{$fee->id}", $item(['is_active' => false]))->assertSessionHasErrors('is_active');
    $this->put("/setup/categories/{$fee->id}", $item(['name_bn' => 'মাসিক চাঁদা']))->assertSessionHasNoErrors();
    $this->delete("/setup/categories/{$fee->id}")->assertSessionHasErrors('item');
    $this->put("/setup/funds/{$general->id}", $item(['is_restricted' => true]))->assertSessionHasErrors('is_restricted');

    // The same name may be used once for income and once for expense.
    $this->post('/setup/categories', $item(['type' => 'income']))->assertSessionHasNoErrors();
    $this->post('/setup/categories', $item(['type' => 'income']))->assertSessionHasErrors('name_bn');
    $this->post('/setup/categories', $item(['type' => 'expense']))->assertSessionHasNoErrors();

    $entry = postedEntry('income', account());
    $this->delete("/setup/categories/{$entry->category_id}")->assertSessionHasErrors('item');
    $this->delete("/setup/payment-methods/{$entry->payment_method_id}")->assertSessionHasErrors('item');
    $this->post('/setup/funds', $item(['is_restricted' => true]))->assertSessionHasNoErrors();
    $this->delete('/setup/funds/'.Fund::query()->latest('id')->first()->id)->assertSessionHasNoErrors();

    $before = [Category::count(), PaymentMethod::count(), Fund::count()];
    $this->seed(FinanceSeeder::class);
    expect([Category::count(), PaymentMethod::count(), Fund::count()])->toBe($before);
});

test('the NID of a person who received help is encrypted, unique, and shown only to those who write it', function () {
    $form = ['name' => 'করিমন', 'mobile' => '০১৭১২৩৪৫৬৭৮', 'nid' => '1234567890'];
    $this->post('/beneficiaries', $form)->assertSessionHasNoErrors();
    $this->post('/beneficiaries', [...$form, 'name' => 'অন্য কেউ'])->assertSessionHasErrors('nid');
    $person = Beneficiary::query()->sole();
    expect($person->mobile)->toBe('01712345678')->and(DB::table('beneficiaries')->value('nid_encrypted'))->not->toContain('1234567890');
    $this->get("/beneficiaries/{$person->id}")->assertInertia(fn (Page $page) => $page->where('person.nid', '1234567890'));
    $this->put("/beneficiaries/{$person->id}", $form)->assertSessionHasNoErrors();
    expect(AuditLog::query()->where('module', 'beneficiaries')->pluck('event')->all())->toBe(['created']);
    $this->actingAs(userWith('beneficiaries.view'))->get("/beneficiaries/{$person->id}")
        ->assertInertia(fn (Page $page) => $page->where('person.nid', null)->where('person.has_nid', true)->where('help', null));
});

test('the dashboard shows money only to those who may see it', function () {
    postedEntry('income', account('1000'), '500');
    $this->get('/dashboard')->assertInertia(fn (Page $page) => $page->where('accounts.total', '1500.00')->where('money.month.income', '500.00')->where('waiting.expenses', 0));
    $this->actingAs(userWith('members.view'))->get('/dashboard')->assertInertia(fn (Page $page) => $page->where('accounts', null)->where('money', null)->where('waiting', null));
    expect(Transaction::query()->count())->toBe(1);
});

test('amounts in messages are grouped as in Bangladesh', function (int $paisa, string $shown) {
    app()->setLocale('en');
    expect(Money::show($paisa))->toBe($shown);
})->with([[12500000, '৳1,25,000'], [50, '৳0.50'], [-99900, '-৳999'], [1234567890, '৳1,23,45,678.90']]);
