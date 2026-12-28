<?php

use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Category;
use App\Models\Fund;
use App\Models\Member;
use App\Models\ReversalRequest;
use App\Models\Transaction;
use App\Services\Ledger;
use App\Services\Transactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    $this->travelTo('2026-12-25 12:00:00');
    $this->actingAs($this->me = superAdmin());
});

// Whatever a test did, the books must still agree.
afterEach(fn () => expect(app(Ledger::class)->problems())->toBe([]));

test('income is saved as a draft, and counts only after it is posted', function () {
    $account = account('1000');
    $member = Member::factory()->create();
    $this->post('/income', entryForm('income', $account, '১,৫০০.৫০', ['member_id' => $member->id]))->assertSessionHasNoErrors();
    $entry = Transaction::query()->sole();

    expect($entry)->status->toBe(TransactionStatus::Draft)->amount->toBe('1500.50')->document_no->toBeNull()
        ->and(balanceOf($account))->toBe('1000.00');
    $this->post("/income/{$entry->id}/post")->assertSessionHasNoErrors();
    expect($entry->refresh())->status->toBe(TransactionStatus::Posted)->document_no->toBe(1)->effect->toBe('1500.50')
        ->and(balanceOf($account))->toBe('2500.50');
    $this->post("/income/{$entry->id}/post")->assertSessionHasErrors('entry');
});

test('a posted entry cannot be edited, cancelled or deleted, not even by other code', function () {
    $account = account('1000');
    $entry = postedEntry('income', $account);
    $this->get("/income/{$entry->id}/edit")->assertNotFound();
    $this->post("/income/{$entry->id}", entryForm('income', $account, '9999'))->assertSessionHasErrors('entry');
    $this->post("/income/{$entry->id}/cancel", ['reason' => 'x'])->assertSessionHasErrors('entry');
    expect(fn () => $entry->update(['amount' => '1']))->toThrow(LogicException::class)
        ->and(fn () => $entry->fresh()->update(['status' => 'reversed', 'amount' => '1']))->toThrow(LogicException::class)
        ->and(fn () => $entry->fresh()->delete())->toThrow(LogicException::class)
        ->and($entry->fresh()->amount)->toBe('500.00');
});

test('sending the same form twice saves it once, and changed details are not lost silently', function () {
    $form = entryForm('income', account(), '500', ['continue' => true]);
    $this->post('/income', $form)->assertSessionHasNoErrors();
    $this->post('/income', $form)->assertSessionHasNoErrors();
    $this->post('/income', [...$form, 'amount' => '700'])->assertSessionHasErrors('transaction_date');
    expect(Transaction::query()->sole())->amount->toBe('500.00')->status->toBe(TransactionStatus::Posted);

    $this->actingAs(superAdmin())->post('/income', $form)->assertSessionHasErrors('transaction_date');
});

test('amounts must be above zero with two decimals', function (string $amount) {
    $this->post('/income', entryForm('income', account(), $amount))->assertSessionHasErrors('amount');
})->with(['0', '-10', '1.234', 'abc', '']);

test('the date must be allowed', function (string $date) {
    $this->put('/books/lock', ['locked_until' => '2026-03-31'])->assertSessionHasNoErrors();
    $this->post('/income', entryForm('income', account(), changes: ['transaction_date' => $date]))->assertSessionHasErrors('transaction_date');
    expect(Transaction::query()->count())->toBe(0);
})->with(['in the future' => '2026-12-26', 'before the account was opened' => '2025-12-31', 'in a locked month' => '2026-03-31']);

test('a month that was locked after the draft was written stays locked', function () {
    $entry = draftOf('income', changes: ['transaction_date' => '2026-03-10']);
    $this->put('/books/lock', ['locked_until' => '2026-03-31']);
    $this->post("/income/{$entry->id}/post")->assertSessionHasErrors('transaction_date');
    $this->put('/books/lock', ['locked_until' => '2026-12-25'])->assertSessionHasErrors('locked_until');
    $this->put('/books/lock', ['locked_until' => null])->assertSessionHasNoErrors();
    $this->post("/income/{$entry->id}/post")->assertSessionHasNoErrors();
});

test('an inactive choice, a category of the other type and the monthly fee are refused', function () {
    $account = account();
    $category = Category::create(['type' => 'income', 'name_bn' => 'পুরোনো', 'is_active' => false]);
    $this->post('/income', entryForm('income', $account, changes: ['category_id' => $category->id]))->assertSessionHasErrors('category_id');
    $this->post('/income', entryForm('income', $account, changes: ['category_id' => Category::query()->where('type', 'expense')->first()->id]))->assertSessionHasErrors('category_id');
    $this->post('/income', entryForm('income', $account, changes: ['category_id' => Category::query()->where('system_key', 'membership_fee')->sole()->id]))->assertSessionHasErrors('category_id');
    $account->update(['is_active' => false]);
    $this->post('/income', entryForm('income', $account))->assertSessionHasErrors('financial_account_id');
});

test('an expense is written, sent, approved by someone else and then posted', function () {
    $account = account('1000');
    $this->post('/expenses', entryForm('expense', $account, '400', ['party_name' => 'রহমান স্টোর', 'continue' => true]))->assertSessionHasNoErrors();
    $expense = Transaction::query()->sole();
    expect($expense->stage())->toBe('waiting');
    $this->post("/expenses/{$expense->id}/post")->assertSessionHasErrors('entry');

    // Not even a Super Admin approves their own expense.
    $this->post("/expenses/{$expense->id}/approve")->assertSessionHasErrors('entry');
    $this->actingAs(superAdmin())->post("/expenses/{$expense->id}/approve")->assertSessionHasNoErrors();
    expect(balanceOf($account))->toBe('1000.00');
    $this->actingAs($this->me)->post("/expenses/{$expense->id}/post")->assertSessionHasNoErrors();
    expect(balanceOf($account))->toBe('600.00')->and($expense->refresh()->documentCode())->toBe('VCH-000001');
});

test('whoever changed or submitted an expense cannot approve it either', function (string $step) {
    $account = account('1000');
    $expense = draftOf('expense', $account);
    [$other, $writer] = [superAdmin(), $expense->creator()->first()];
    $service = app(Transactions::class);

    if ($step === 'changed') {
        $this->actingAs($other)->post("/expenses/{$expense->id}", entryForm('expense', $account, '900'))->assertSessionHasNoErrors();
        $service->submit($expense, $writer);
    } else {
        $service->submit($expense, $other);
    }

    $this->actingAs($other)->post("/expenses/{$expense->id}/approve")->assertSessionHasErrors('entry');
})->with(['changed', 'submitted']);

test('changing an approved expense takes back the approval', function () {
    $account = account('1000');
    $expense = draftOf('expense', $account, by: $this->me);
    app(Transactions::class)->submit($expense, $this->me);
    app(Transactions::class)->approve($expense, superAdmin());
    $same = entryForm('expense', $account);
    $this->post("/expenses/{$expense->id}", $same)->assertSessionHasNoErrors();
    expect($expense->refresh()->stage())->toBe('approved');

    $this->post("/expenses/{$expense->id}", [...$same, 'amount' => '501'])->assertSessionHasNoErrors();
    expect($expense->refresh())->approved_by->toBeNull()->submitted_at->toBeNull();
    $this->post("/expenses/{$expense->id}/post")->assertSessionHasErrors('entry');
});

test('an approver can return an expense with a reason', function () {
    $expense = draftOf('expense', by: $this->me);
    $this->post("/expenses/{$expense->id}/submit");
    $this->actingAs(superAdmin())->post("/expenses/{$expense->id}/return", [])->assertSessionHasErrors('reason');
    $this->post("/expenses/{$expense->id}/return", ['reason' => 'রসিদ দিন'])->assertSessionHasNoErrors();
    expect($expense->refresh())->return_reason->toBe('রসিদ দিন')->and($expense->stage())->toBe('draft');
});

test('an expense cannot take more than the account has, now or on a later day', function () {
    $account = account('1000');
    postedEntry('expense', $account, '900', ['transaction_date' => '2026-06-10']);
    postedEntry('income', $account, '5000', ['transaction_date' => '2026-08-01']);
    $try = function (string $date, string $amount) use ($account) {
        $expense = draftOf('expense', $account, $amount, $this->me, ['transaction_date' => $date]);
        app(Transactions::class)->submit($expense, $this->me);
        app(Transactions::class)->approve($expense, superAdmin());

        return $this->post("/expenses/{$expense->id}/post");
    };

    // In February the account had 1,000, but 900 of it was spent in June.
    $try('2026-02-01', '101')->assertSessionHasErrors('amount');
    $try('2026-02-01', '100')->assertSessionHasNoErrors();
    $try('2026-07-01', '0.01')->assertSessionHasErrors('amount');
    $try('2026-08-01', '5000.01')->assertSessionHasErrors('amount');
    $try('2026-08-01', '5000')->assertSessionHasNoErrors();
    expect(balanceOf($account))->toBe('0.00');
});

test('restricted money is spent only from its own fund', function () {
    $account = account('300', '700');
    $post = function (string $amount, int $fund) use ($account) {
        $expense = draftOf('expense', $account, $amount, $this->me, ['fund_id' => $fund]);
        app(Transactions::class)->submit($expense, $this->me);
        app(Transactions::class)->approve($expense, superAdmin());

        return $this->post("/expenses/{$expense->id}/post");
    };

    $post('701', fundId(false))->assertSessionHasErrors('fund_id');
    $post('301', fundId())->assertSessionHasErrors('fund_id'); // The account has 1,000, but 700 of it is Zakat.
    $post('300', fundId())->assertSessionHasNoErrors();

    // Funds that are not restricted may help each other.
    $education = Fund::create(['name_bn' => 'শিক্ষা']);
    postedEntry('income', $account, '200');
    $post('150', $education->id)->assertSessionHasNoErrors();
    $post('51', fundId())->assertSessionHasErrors('fund_id');
    $post('700', fundId(false))->assertSessionHasNoErrors();
});

test('a transfer moves money between accounts without being income or expense', function () {
    [$cash, $bank] = [account('1000'), account()];
    $form = ['transaction_date' => '2026-12-20', 'amount' => '600', 'from_account_id' => $cash->id, 'to_account_id' => $bank->id, 'fund_id' => fundId(), 'request_key' => (string) Str::uuid()];
    $this->post('/transfers', [...$form, 'to_account_id' => $cash->id])->assertSessionHasErrors('to_account_id');
    $this->post('/transfers', [...$form, 'amount' => '1000.01'])->assertSessionHasErrors('amount');
    $this->post('/transfers', $form)->assertSessionHasNoErrors();
    $this->post('/transfers', $form)->assertSessionHasNoErrors(); // A second click.

    expect(Transaction::query()->count())->toBe(2)->and(balanceOf($cash))->toBe('400.00')->and(balanceOf($bank))->toBe('600.00');
    $this->get('/transactions')->assertInertia(fn (Page $page) => $page->where('totals', ['income' => '0.00', 'expense' => '0.00'])->has('entries.data', 2));
});

test('a reversal is asked for by one person and approved by another, and is dated today', function () {
    $account = account('1000');
    $entry = postedEntry('income', $account, '500', ['transaction_date' => '2026-03-05']);
    $this->put('/books/lock', ['locked_until' => '2026-03-31']);
    $this->post("/transactions/{$entry->id}/reversal-request", [])->assertSessionHasErrors('reason');
    $this->post("/transactions/{$entry->id}/reversal-request", ['reason' => '৫০ হবে'])->assertSessionHasNoErrors();
    $this->post("/transactions/{$entry->id}/reversal-request", ['reason' => 'আবার'])->assertSessionHasErrors('reason');
    $request = ReversalRequest::query()->sole();

    $this->post("/reversal-requests/{$request->id}/approve")->assertSessionHasErrors('entry');
    expect(balanceOf($account))->toBe('1500.00');
    $this->actingAs(superAdmin())->post("/reversal-requests/{$request->id}/approve")->assertSessionHasNoErrors();

    $reversal = Transaction::query()->where('is_reversal', true)->sole();
    expect($entry->refresh()->status)->toBe(TransactionStatus::Reversed)
        ->and($reversal)->effect->toBe('-500.00')->reverses_id->toBe($entry->id)->document_no->toBeNull()
        ->and($reversal->transaction_date->toDateString())->toBe('2026-12-25')
        ->and(balanceOf($account))->toBe('1000.00')
        ->and(app(Ledger::class)->balance($account->id, '2026-03-31'))->toBe('1500.00');

    // Once only, and not a reversal of a reversal.
    $this->post("/reversal-requests/{$request->id}/approve")->assertSessionHasErrors('entry');
    $this->post("/transactions/{$entry->id}/reversal-request", ['reason' => 'x'])->assertSessionHasErrors('reason');
    $this->post("/transactions/{$reversal->id}/reversal-request", ['reason' => 'x'])->assertSessionHasErrors('reason');
});

test('a refused request leaves the entry as it was, and another can be made', function () {
    $entry = postedEntry('income', account());
    $this->post("/transactions/{$entry->id}/reversal-request", ['reason' => 'ভুল']);
    $request = ReversalRequest::query()->sole();
    $this->post("/reversal-requests/{$request->id}/refuse", ['reason' => 'ঠিক আছে'])->assertSessionHasNoErrors();
    expect($entry->fresh()->status)->toBe(TransactionStatus::Posted);
    $this->post("/transactions/{$entry->id}/reversal-request", ['reason' => 'আবার'])->assertSessionHasNoErrors();
});

test('reversing a transfer from either side reverses both', function (string $side) {
    [$cash, $bank] = [account('1000'), account()];
    app(Transactions::class)->transfer($cash->id, $bank->id, ['transaction_date' => '2026-12-20', 'amount' => '600', 'fund_id' => fundId(), 'reference_no' => null, 'description' => null], (string) Str::uuid(), $this->me);
    $entry = Transaction::query()->where('type', $side)->sole();
    $this->post("/transactions/{$entry->id}/reversal-request", ['reason' => 'ভুল হিসাব'])->assertSessionHasNoErrors();
    $this->get("/transactions/{$entry->id}")->assertInertia(fn (Page $page) => $page->has('requests', 1));
    $this->actingAs(superAdmin())->post('/reversal-requests/'.ReversalRequest::query()->sole()->id.'/approve')->assertSessionHasNoErrors();
    expect(balanceOf($cash))->toBe('1000.00')->and(balanceOf($bank))->toBe('0.00')->and(Transaction::query()->count())->toBe(4);
})->with(['transfer_out', 'transfer_in']);

test('income can be reversed after it was spent, with a warning, and spending stops until it is put right', function () {
    $account = account();
    $entry = postedEntry('income', $account);
    postedEntry('expense', $account, '400');
    $this->get("/transactions/{$entry->id}")->assertInertia(fn (Page $page) => $page->where('reversal_overdraws', true));
    app(Transactions::class)->requestReversal($entry, 'চেক ফেরত', $this->me);
    app(Transactions::class)->approveReversal(ReversalRequest::query()->sole(), superAdmin());
    expect(balanceOf($account))->toBe('-400.00');
    postedEntry('income', $account, '300');
    expect(fn () => postedEntry('expense', $account, '1'))->toThrow(ValidationException::class);
});

test('receipts and vouchers are numbered separately without gaps, also after a refused posting', function () {
    $account = account('100');
    foreach (['10', '20'] as $amount) {
        postedEntry('income', $account, $amount);
    }
    expect(fn () => postedEntry('expense', $account, '500'))->toThrow(ValidationException::class);
    app(Transactions::class)->cancel(draftOf('income', $account), 'ভুল', $this->me);

    expect(postedEntry('expense', $account, '5')->documentCode())->toBe('VCH-000001')
        ->and(postedEntry('income', $account, '30')->documentCode())->toBe('RCP-000003');
});

test('an address for income does not open an expense', function () {
    $expense = draftOf('expense');
    $this->post("/income/{$expense->id}/post")->assertNotFound();
    $this->post("/income/{$expense->id}/cancel", ['reason' => 'x'])->assertNotFound();
    $this->get("/income/{$expense->id}/edit")->assertNotFound();
    $income = draftOf('income');
    $this->post("/expenses/{$income->id}/approve")->assertNotFound();
});

test('who may not see beneficiaries does not learn who was helped', function () {
    $person = Beneficiary::create(['name' => 'করিমন বেওয়া']);
    $account = account('1000');
    $expense = postedEntry('expense', $account, '100', ['beneficiary_id' => $person->id]);
    $file = $expense->attachments()->create(['path' => 'x.pdf', 'original_name' => 'prescription.pdf', 'mime' => 'application/pdf', 'size' => 1]);
    $clerk = userWith('transactions.view', 'transactions.export', 'expenses.create', 'accounts.view');

    foreach (["/transactions/{$expense->id}", "/transactions/{$expense->id}/receipt", '/transactions', "/accounts/{$account->id}/statement"] as $path) {
        $this->actingAs($clerk)->get($path)->assertOk()->assertDontSee('করিমন', false)->assertDontSee(trim((string) json_encode('করিমন'), '"'), false);
    }

    $this->get('/transactions?search=করিমন')->assertInertia(fn (Page $page) => $page->has('entries.data', 0));
    $this->get("/transactions/{$expense->id}/attachments/{$file->id}")->assertForbidden();
    expect($this->get('/transactions/export?format=csv')->streamedContent())->not->toContain('করিমন');

    // Saving does not remove a person that the clerk cannot see.
    $draft = draftOf('expense', $account, '50', changes: ['beneficiary_id' => $person->id]);
    $this->post("/expenses/{$draft->id}", entryForm('expense', $account, '60'))->assertSessionHasNoErrors();
    expect($draft->refresh())->amount->toBe('60.00')->beneficiary_id->toBe($person->id);
});

test('downloaded amounts are numbers, and typed text is never a formula', function () {
    postedEntry('expense', account('1000'), '100.50', ['party_name' => '=1+1']);
    $this->actingAs(superAdmin());

    expect($this->get('/transactions/export?format=csv')->assertOk()->streamedContent())->toContain(',-100.50', "'=1+1");

    $path = (string) tempnam(sys_get_temp_dir(), 'test');
    file_put_contents($path, $this->get('/transactions/export?format=xlsx')->assertOk()->streamedContent());
    expect(file_get_contents("zip://{$path}#xl/worksheets/sheet1.xml"))->toContain('<v>-100.5</v>');
    unlink($path);
});

test('files are private, and only those of a draft can be deleted', function () {
    Storage::fake();
    $this->post('/income', entryForm('income', account(), changes: ['files' => [UploadedFile::fake()->image('slip.jpg')]]))->assertSessionHasNoErrors();
    $this->post('/income', entryForm('income', account(), changes: ['files' => [UploadedFile::fake()->create('virus.exe', 5)]]))->assertSessionHasErrors('files.0');
    $entry = Transaction::query()->sole();
    $file = $entry->attachments()->sole();
    $this->get("/transactions/{$entry->id}/attachments/{$file->id}")->assertOk();
    $this->get('/transactions/'.draftOf('income')->id."/attachments/{$file->id}")->assertNotFound();
    $this->post("/income/{$entry->id}/post");
    $this->delete("/income/{$entry->id}/attachments/{$file->id}")->assertSessionHasErrors('entry');
    $this->post("/income/{$entry->id}/attachments", ['files' => [UploadedFile::fake()->create('late.pdf', 5, 'application/pdf')]])->assertSessionHasNoErrors();
    Storage::assertExists($file->path);
    expect($entry->attachments()->count())->toBe(2);
});

test('the list is filtered, and its totals follow the filters and leave out drafts', function () {
    $account = account('1000');
    postedEntry('income', $account, '500', ['transaction_date' => '2026-05-01', 'reference_no' => 'BK99']);
    postedEntry('income', $account, '70', ['transaction_date' => '2026-06-01']);
    postedEntry('expense', $account, '200', ['transaction_date' => '2026-06-02']);
    draftOf('income', $account, '9999');
    $see = fn (string $query, int $rows, string $income, string $expense) => $this->get("/transactions?{$query}")->assertOk()
        ->assertInertia(fn (Page $page) => $page->has('entries.data', $rows)->where('totals', ['income' => $income, 'expense' => $expense]));

    $see('', 4, '570.00', '200.00');
    $see('from=2026-06-01&to=2026-06-30', 2, '70.00', '200.00');
    $see('type=income&min=১০০', 2, '500.00', '0.00');
    $see('search=bk99', 1, '500.00', '0.00');
    $see('search=RCP-000002', 1, '70.00', '0.00');
    $see('stage=draft', 1, '0.00', '0.00');
    $see('stage=reversal_waiting', 0, '0.00', '0.00');
    $this->get('/transactions?stage=nonsense')->assertSessionHasErrors('stage');
});

test('receipts show the amount in words, and drafts have none', function () {
    $entry = postedEntry('income', account(), '1525.50');
    $this->get("/transactions/{$entry->id}/receipt")->assertInertia(fn (Page $page) => $page->where('in_words', 'One thousand five hundred twenty-five taka and fifty paisa only')->where('entry.document', 'RCP-000001'));
    $this->get('/transactions/'.draftOf('income')->id.'/receipt')->assertNotFound();
});

test('every step is in the audit log with readable values', function () {
    $account = account('1000');
    $entry = postedEntry('expense', $account);
    app(Transactions::class)->requestReversal($entry, 'ভুল', $this->me);
    $lines = AuditLog::query()->where('module', 'finance')->orderBy('id')->get();
    expect($lines->pluck('event')->all())->toBe(['created', 'submitted', 'approved', 'posted', 'reversal_requested'])
        ->and($lines[0]->new_values)->toMatchArray(['account' => $account->name_bn, 'amount' => '500.00'])
        ->and($lines[2]->user_id)->toBe($entry->approved_by === null ? null : $lines[2]->user_id);
});

test('a member profile shows contributions only with permission to see the ledger', function () {
    $member = Member::factory()->create();
    postedEntry('income', account(), '500', ['member_id' => $member->id]);
    $this->get("/members/{$member->id}")->assertInertia(fn (Page $page) => $page->where('contributions.total', '500.00')->has('contributions.entries', 1));
    $this->actingAs(userWith('members.view'))->get("/members/{$member->id}")->assertInertia(fn (Page $page) => $page->where('contributions', null));
});

test('an old entry is posted without approval or a receipt number, and new numbers have no gap', function () {
    $account = account('1000');
    $old = fn (string $type, string $amount, string $key) => app(Transactions::class)->recordOld(TransactionType::from($type), Arr::except(entryForm($type, $account, $amount, ['transaction_date' => '2026-02-01']), 'request_key'), $key, $this->me);
    $keys = [(string) Str::uuid(), (string) Str::uuid()];
    $income = $old('income', '300', $keys[0]);
    $expense = $old('expense', '1200', $keys[1]);

    expect($old('income', '300', $keys[0])->id)->toBe($income->id)
        ->and($income)->is_historical->toBeTrue()->document_no->toBeNull()->status->toBe(TransactionStatus::Posted)
        ->and($expense)->is_historical->toBeTrue()->document_no->toBeNull()->approved_by->toBeNull()
        ->and(balanceOf($account))->toBe('100.00')
        ->and(postedEntry('income', $account)->document_no)->toBe(1)
        ->and(postedEntry('expense', $account, '50')->document_no)->toBe(1);
    $this->get("/transactions/{$expense->id}")->assertInertia(fn (Page $page) => $page->where('entry.is_historical', true)->where('entry.has_receipt', false));
    $this->get("/transactions/{$income->id}/receipt")->assertNotFound();
});

test('an old expense cannot spend what was not there', function () {
    $form = Arr::except(entryForm('expense', account('1000'), '1001', ['transaction_date' => '2026-02-01']), 'request_key');
    expect(fn () => app(Transactions::class)->recordOld(TransactionType::Expense, $form, (string) Str::uuid(), $this->me))->toThrow(ValidationException::class)
        ->and(Transaction::query()->count())->toBe(0);
});

test('no form can mark an entry as old', function () {
    $this->post('/income', entryForm('income', account(), changes: ['is_historical' => true]))->assertSessionHasNoErrors();
    expect(Transaction::query()->sole()->is_historical)->toBeFalse();
});
