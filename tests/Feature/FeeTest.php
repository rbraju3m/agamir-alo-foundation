<?php

use App\Enums\MemberStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\FeeAllocation;
use App\Models\FeeExemption;
use App\Models\FeeRate;
use App\Models\Member;
use App\Models\MembershipDue;
use App\Models\MemberType;
use App\Models\ReversalRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Fees;
use App\Services\Ledger;
use App\Services\MemberRegister;
use App\Services\Settings;
use App\Services\Transactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    $this->travelTo('2026-03-15 12:00:00');
    $this->actingAs($this->me = superAdmin());
});

// Whatever a test did, the books must still agree.
afterEach(fn () => expect(app(Ledger::class)->problems())->toBe([]));

/** ৳300 a month for ordinary members from January 2026. */
function feesFrom(string $start = '2026-01-01', string $amount = '300'): FeeRate
{
    app(Settings::class)->put(Settings::FEES, ['start_month' => $start]);

    return FeeRate::create(['member_type_id' => MemberType::query()->orderBy('id')->firstOrFail()->id, 'effective_from' => $start, 'amount' => $amount]);
}

function payer(array $details = [], MemberStatus $status = MemberStatus::Active): Member
{
    return app(MemberRegister::class)->add(['name_bn' => fake()->unique()->name(), 'joined_on' => '2024-05-10', 'member_type_id' => MemberType::query()->orderBy('id')->firstOrFail()->id, ...$details], $status);
}

function feeForm(array $amounts, array $changes = []): array
{
    return [
        'transaction_date' => today()->toDateString(), 'financial_account_id' => account()->id, 'payment_method_id' => (int) DB::table('payment_methods')->min('id'), 'request_key' => (string) Str::uuid(),
        'payments' => collect($amounts)->map(fn (string $amount, int $id): array => ['member_id' => $id, 'amount' => $amount])->values()->all(), ...$changes,
    ];
}

/** Month => what is still unpaid, for every month that is charged. */
function unpaidOf(Member $member): array
{
    return Fees::dues()->where('member_id', $member->id)->orderBy('month')->pluck('unpaid', 'month')->all();
}

function reverseEntry(Transaction $entry): void
{
    app(Transactions::class)->requestReversal($entry, 'ভুল', User::factory()->create());
    app(Transactions::class)->approveReversal(ReversalRequest::query()->latest('id')->firstOrFail(), User::factory()->create());
}

test('the collection page knows what the oldest unpaid month costs', function () {
    feesFrom();
    [$owing, $clear] = [payer(), payer()];
    $one = fn (Member $member) => collect(app(Fees::class)->payers())->firstWhere('id', $member->id)['one'];

    // Not charged yet, partly paid, and nothing left but the coming month.
    expect($one($owing))->toBe('300.00');
    $this->post('/fees/collection', feeForm([$owing->id => '400', $clear->id => '900']))->assertSessionHasNoErrors();
    expect($one($owing))->toBe('200.00')->and($one($clear))->toBe('300.00');
});

test('months are charged once, from the first month or the month after joining', function () {
    feesFrom();
    $old = payer();
    $new = payer(['joined_on' => '2026-01-20']);
    $this->artisan('fees:create-dues')->assertSuccessful();
    $this->artisan('fees:create-dues')->assertSuccessful();

    expect(unpaidOf($old))->toBe(['2026-01-01' => '300.00', '2026-02-01' => '300.00', '2026-03-01' => '300.00'])
        ->and(unpaidOf($new))->toBe(['2026-02-01' => '300.00', '2026-03-01' => '300.00'])
        ->and(AuditLog::query()->where('event', 'dues_created')->sole()->new_values)->toBe(['amount' => '1500.00', 'months' => 5]);

    // Months that were missed are made up for.
    $this->travelTo('2026-06-02');
    expect(app(Fees::class)->createDues())->toBe(6);
});

test('nothing is charged before the first month and a rate are set', function () {
    payer();
    expect(app(Fees::class)->createDues())->toBe(0);
    app(Settings::class)->put(Settings::FEES, ['start_month' => '2026-01-01']);
    expect(app(Fees::class)->createDues())->toBe(0);
});

test('status and type on the first day of a month decide', function () {
    feesFrom();
    $silent = MemberType::query()->orderByDesc('id')->firstOrFail();
    $pending = payer(status: MemberStatus::Pending);
    $quiet = payer(['member_type_id' => $silent->id]);
    $left = payer();
    $register = app(MemberRegister::class);
    $register->changeStatus($left, MemberStatus::Inactive, '2026-02-10', null, null, $this->me);
    $changed = payer();
    $register->update($changed, ['member_type_id' => $silent->id]); // On 15 March, so March still counts.
    $this->travelTo('2026-04-20');
    $register->changeStatus($left, MemberStatus::Active, '2026-04-20', null, null, $this->me);
    $this->travelTo('2026-05-01');
    app(Fees::class)->createDues();

    expect(unpaidOf($pending))->toBe([])->and(unpaidOf($quiet))->toBe([])
        ->and(array_keys(unpaidOf($left)))->toBe(['2026-01-01', '2026-02-01', '2026-05-01'])
        ->and(array_keys(unpaidOf($changed)))->toBe(['2026-01-01', '2026-02-01', '2026-03-01']);
});

test('one payment for three months is one entry, one receipt and three parts', function () {
    feesFrom();
    $member = payer();
    $this->post('/fees/collection', feeForm([$member->id => '৯০০']))->assertSessionHasNoErrors();
    $entry = Transaction::query()->sole();

    expect($entry)->amount->toBe('900.00')->document_no->toBe(1)->member_id->toBe($member->id)
        ->and($entry->category->system_key)->toBe('membership_fee')
        ->and(FeeAllocation::query()->pluck('amount')->all())->toBe(['300.00', '300.00', '300.00'])
        ->and(array_unique(unpaidOf($member)))->toBe(['2026-01-01' => '0.00'])
        ->and(balanceOf($entry->account))->toBe('900.00');
});

test('money fills the oldest month first and may pay a part', function () {
    feesFrom();
    $member = payer();
    $this->post('/fees/collection', feeForm([$member->id => '500']))->assertSessionHasNoErrors();
    expect(unpaidOf($member))->toBe(['2026-01-01' => '0.00', '2026-02-01' => '100.00', '2026-03-01' => '300.00']);
    $this->post('/fees/collection', feeForm([$member->id => '150.50']))->assertSessionHasNoErrors();
    expect(unpaidOf($member))->toBe(['2026-01-01' => '0.00', '2026-02-01' => '0.00', '2026-03-01' => '249.50']);
    $this->get("/fees/members/{$member->id}")->assertInertia(fn (Page $page) => $page->where('owed', '249.50')->where('paid', '650.50')->where('dues.0.state', 'partial')->where('dues.1.state', 'paid')->has('payments', 2));
});

test('a new rate changes no old month, and an advance keeps the rate of the day it was paid', function () {
    $first = feesFrom();
    $member = payer();
    $type = $first->member_type_id;
    $this->post('/fees/collection', feeForm([$member->id => '1200']))->assertSessionHasNoErrors(); // January to April.
    $this->post('/setup/fee-rates', ['member_type_id' => $type, 'effective_from' => '2026-03-01', 'is_applicable' => true, 'amount' => '400'])->assertSessionHasErrors('effective_from');
    $this->post('/setup/fee-rates', ['member_type_id' => $type, 'effective_from' => '2026-04-15', 'is_applicable' => true, 'amount' => '400'])->assertSessionHasNoErrors();
    $this->travelTo('2026-05-03');
    app(Fees::class)->createDues();

    expect(MembershipDue::query()->orderBy('month')->pluck('amount', 'month')->all())
        ->toBe(['2026-01-01' => '300.00', '2026-02-01' => '300.00', '2026-03-01' => '300.00', '2026-04-01' => '300.00', '2026-05-01' => '400.00'])
        ->and(Fees::owed()->sum('unpaid'))->toBe('400.00');
});

test('people may pay up to the limit ahead, and not more', function () {
    feesFrom();
    app(Settings::class)->put(Settings::FEES, ['max_advance' => 2]);
    $member = payer();
    $this->post('/fees/collection', feeForm([$member->id => '1501']))->assertSessionHasErrors('payments.0.amount');
    expect(Transaction::query()->count())->toBe(0);
    $this->post('/fees/collection', feeForm([$member->id => '1500']))->assertSessionHasNoErrors();
    expect(array_keys(unpaidOf($member)))->toBe(['2026-01-01', '2026-02-01', '2026-03-01', '2026-04-01', '2026-05-01'])
        ->and(Fees::owed()->count())->toBe(0);
});

test('who has no fee cannot pay one, but someone who left can pay what is old', function () {
    feesFrom();
    $silent = payer(['member_type_id' => MemberType::query()->orderByDesc('id')->firstOrFail()->id]);
    $this->post('/fees/collection', feeForm([$silent->id => '100']))->assertSessionHasErrors('payments.0.amount');
    $left = payer();
    app(MemberRegister::class)->changeStatus($left, MemberStatus::Resigned, '2026-02-10', 'নিজের ইচ্ছায়', null, $this->me);
    $this->post('/fees/collection', feeForm([$left->id => '601']))->assertSessionHasErrors('payments.0.amount');
    $this->post('/fees/collection', feeForm([$left->id => '600']))->assertSessionHasNoErrors();
    expect(unpaidOf($left))->toBe(['2026-01-01' => '0.00', '2026-02-01' => '0.00']);
});

test('many payments are saved together or not at all, and only once', function () {
    feesFrom();
    [$a, $b] = [payer(), payer()];
    $this->post('/fees/collection', feeForm([$a->id => '300', $b->id => '999999']))->assertSessionHasErrors('payments.1.amount');
    expect(Transaction::query()->count())->toBe(0)->and(MembershipDue::query()->count())->toBe(0);

    $form = feeForm([$a->id => '300', $b->id => '600']);
    $this->post('/fees/collection', $form)->assertRedirect('/fees/collection?saved='.$form['request_key']);
    $this->post('/fees/collection', $form)->assertSessionHasNoErrors();
    $this->post('/fees/collection', [...$form, 'payments' => [$form['payments'][0]]])->assertSessionHasErrors('transaction_date');
    $this->post('/fees/collection', [...$form, 'request_key' => (string) Str::uuid(), 'payments' => [$form['payments'][0], $form['payments'][0]]])->assertSessionHasErrors('payments.0.member_id');
    expect(Transaction::query()->orderBy('id')->pluck('document_no')->all())->toBe([1, 2]);
    $this->get('/fees/collection?saved='.$form['request_key'])->assertInertia(fn (Page $page) => $page->has('saved', 2)->has('saved.1.months', 2)->has('members', 2));
});

test('reversing a payment makes its months due again', function () {
    feesFrom();
    $member = payer();
    $this->post('/fees/collection', feeForm([$member->id => '1000']))->assertSessionHasNoErrors(); // Three months and a part of April.
    $entry = Transaction::query()->sole();
    reverseEntry($entry);

    expect(unpaidOf($member))->toBe(['2026-01-01' => '300.00', '2026-02-01' => '300.00', '2026-03-01' => '300.00'])
        ->and(FeeAllocation::query()->whereNull('released_at')->count())->toBe(0)->and(FeeAllocation::query()->count())->toBe(4)
        ->and(balanceOf($entry->account))->toBe('0.00');

    // April is charged with the rate that counts when it comes, not the one of the reversed payment.
    app(Fees::class)->addRate(MemberType::query()->findOrFail($member->member_type_id), '2026-04-01', true, '400');
    $this->travelTo('2026-04-02');
    app(Fees::class)->createDues();
    expect(unpaidOf($member)['2026-04-01'])->toBe('400.00');
    $this->post('/fees/collection', feeForm([$member->id => '1300']))->assertSessionHasNoErrors();
    expect(Fees::owed()->count())->toBe(0);
});

test('an exemption stops charging, waives what is unpaid and leaves paid money alone', function () {
    feesFrom();
    $member = payer();
    $this->post('/fees/collection', feeForm([$member->id => '400']))->assertSessionHasNoErrors();
    $url = "/fees/members/{$member->id}/exemptions";
    $this->post($url, ['from_month' => '2026-02-01', 'to_month' => '2026-01-01', 'reason' => 'অসুস্থ'])->assertSessionHasErrors('to_month');
    $this->post($url, ['from_month' => '2026-02-20', 'to_month' => null, 'reason' => 'অসুস্থ'])->assertSessionHasNoErrors();
    $this->post($url, ['from_month' => '2026-05-01', 'to_month' => null, 'reason' => 'আবার'])->assertSessionHasErrors('from_month');
    $this->travelTo('2026-05-10');
    app(Fees::class)->createDues();

    expect(array_keys(unpaidOf($member)))->toBe(['2026-01-01', '2026-02-01', '2026-03-01'])->and(Fees::owed()->count())->toBe(0)
        ->and(balanceOf(Transaction::query()->sole()->account))->toBe('400.00')->and(AuditLog::query()->where('event', 'due_waived')->count())->toBe(2);

    $this->post('/fees/exemptions/'.FeeExemption::query()->sole()->id.'/end', ['to_month' => '2026-04-01'])->assertSessionHasNoErrors();
    app(Fees::class)->createDues();
    expect(Fees::owed()->pluck('month')->all())->toBe(['2026-05-01']);
});

test('a month can be waived with a reason, and restored', function () {
    feesFrom();
    $member = payer();
    app(Fees::class)->createDues();
    $due = MembershipDue::query()->orderBy('month')->firstOrFail();
    $this->post("/fees/dues/{$due->id}/waive", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post("/fees/dues/{$due->id}/waive", ['reason' => 'কমিটির সিদ্ধান্ত'])->assertSessionHasNoErrors();
    $this->post("/fees/dues/{$due->id}/waive", ['reason' => 'আবার'])->assertSessionHasErrors('reason');
    expect(Fees::owed()->sum('unpaid'))->toBe('600.00')->and(Transaction::query()->count())->toBe(0);
    $this->post('/fees/collection', feeForm([$member->id => '300']))->assertSessionHasNoErrors();
    expect(unpaidOf($member))->toBe(['2026-01-01' => '0.00', '2026-02-01' => '0.00', '2026-03-01' => '300.00']);
    $this->post("/fees/dues/{$due->id}/restore")->assertSessionHasNoErrors();
    $this->post("/fees/dues/{$due->id}/restore")->assertSessionHasErrors('due');
    expect(unpaidOf($member)['2026-01-01'])->toBe('300.00');
});

test('a wrong rate or first month can be corrected until someone has paid', function () {
    $rate = feesFrom('2025-01-01', '3000');
    $member = payer();
    app(Fees::class)->createDues();
    expect(MembershipDue::query()->count())->toBe(15);
    $this->put('/setup/fees', ['start_month' => '2026-01-01', 'max_advance' => 12])->assertSessionHasNoErrors();
    expect(MembershipDue::query()->count())->toBe(3);
    $this->delete("/setup/fee-rates/{$rate->id}")->assertSessionHasNoErrors();
    expect(MembershipDue::query()->count())->toBe(0);

    $rate = feesFrom();
    $this->post('/fees/collection', feeForm([$member->id => '300']))->assertSessionHasNoErrors();
    $this->delete("/setup/fee-rates/{$rate->id}")->assertSessionHasErrors('rate');
    $this->put('/setup/fees', ['start_month' => '2026-02-01', 'max_advance' => 12])->assertSessionHasErrors('start_month');
    // From the first fee taken here the month stays, also for an earlier one. How far ahead people pay can still change.
    $this->put('/setup/fees', ['start_month' => '2025-12-01', 'max_advance' => 6])->assertSessionHasErrors('start_month');
    $this->put('/setup/fees', ['start_month' => '2026-01-01', 'max_advance' => 6])->assertSessionHasNoErrors();
    $this->put("/setup/fee-rates/{$rate->id}", ['effective_from' => '2026-02-01', 'is_applicable' => true, 'amount' => '300'])->assertSessionHasErrors('effective_from');
    $this->get('/setup/fees')->assertInertia(fn (Page $page) => $page->where('is_locked', true)->where('rates.0.is_locked', true));

    // A payment that was reversed no longer holds the month for everyone.
    reverseEntry(Transaction::query()->sole());
    $this->put('/setup/fees', ['start_month' => '2025-12-01', 'max_advance' => 6])->assertSessionHasNoErrors();
});

test('a type can have no fee from some month on', function () {
    $rate = feesFrom();
    $member = payer();
    $this->post('/setup/fee-rates', ['member_type_id' => $rate->member_type_id, 'effective_from' => '2026-03-01', 'is_applicable' => false, 'amount' => ''])->assertSessionHasNoErrors();
    $this->post('/setup/fee-rates', ['member_type_id' => $rate->member_type_id, 'effective_from' => '2026-05-01', 'is_applicable' => true, 'amount' => '0'])->assertSessionHasErrors('amount');
    app(Fees::class)->createDues();
    expect(array_keys(unpaidOf($member)))->toBe(['2026-01-01', '2026-02-01']);
});

test('the fee list shows who owes, and what is not charged yet', function () {
    feesFrom();
    [$a, $b] = [payer(), payer()];
    $this->get('/fees')->assertInertia(fn (Page $page) => $page->has('members.data', 0)->where('missing', ['months' => 6, 'members' => 2, 'amount' => '1800.00'])->where('is_set_up', true));
    $this->get('/fees/collection')->assertInertia(fn (Page $page) => $page->has('members', 2)->where('members.0.owed', '900.00')->where('members.0.months', 3)->where('members.0.first', '2026-01-01')->where('members.0.last', '2026-03-01')->where('members.0.fee', '300.00'));
    $this->post('/fees/dues')->assertSessionHasNoErrors();
    $this->post('/fees/collection', feeForm([$a->id => '900']));
    $this->get('/fees')->assertInertia(fn (Page $page) => $page->has('members.data', 1)->where('members.data.0.id', $b->id)->where('members.data.0.owed', '900.00')->where('members.data.0.months', 3)
        ->where('totals', ['owed' => '900.00', 'members' => 1, 'collected' => '900.00'])->where('missing', null));
    $this->get('/fees?show=clear')->assertInertia(fn (Page $page) => $page->has('members.data', 1)->where('members.data.0.id', $a->id));
    $this->get('/fees?show=all')->assertInertia(fn (Page $page) => $page->has('members.data', 2));
});

test('the number to call is in the fee list only for those who may see members', function () {
    feesFrom();
    payer(['mobile' => '01711111111']);
    app(Fees::class)->createDues();
    $this->actingAs(userWith('fees.view'))->get('/fees')->assertInertia(fn (Page $page) => $page->where('members.data.0.mobile', null));
    $this->actingAs(userWith('fees.view', 'members.view'))->get('/fees')->assertInertia(fn (Page $page) => $page->where('members.data.0.mobile', '01711111111'));
});

test('a profile offers to take a fee only when one can be taken', function () {
    $offers = fn (Member $member, bool $expected) => $this->get("/members/{$member->id}")->assertInertia(fn (Page $page) => $page->where('may_pay', $expected));
    $member = payer();
    $offers($member, false);
    feesFrom();
    $offers($member, true);
    $offers(payer([], MemberStatus::Pending), false);
    $this->actingAs(userWith('members.view', 'fees.view'));
    $offers($member, false);
});

test('a receipt opens for those who may see fees, but only for fees', function () {
    feesFrom();
    $this->post('/fees/collection', feeForm([payer()->id => '450']))->assertSessionHasNoErrors();
    $fee = Transaction::query()->sole();
    $other = postedEntry('income', account());
    $this->actingAs(userWith('fees.view'))->get("/transactions/{$fee->id}/receipt")->assertInertia(fn (Page $page) => $page->has('entry.months', 2)->where('entry.months.1.is_part', true));
    $this->get("/transactions/{$other->id}/receipt")->assertForbidden();
    $this->get("/transactions/{$fee->id}")->assertForbidden();
});

test('fees on a profile and on the dashboard need their own permission', function () {
    feesFrom();
    $member = payer();
    app(Fees::class)->createDues();
    $this->actingAs(userWith('members.view', 'fees.view'))->get("/members/{$member->id}")->assertInertia(fn (Page $page) => $page->where('fees', ['owed' => '900.00', 'months' => 3]));
    $this->get('/dashboard')->assertInertia(fn (Page $page) => $page->where('fees.owed', '900.00')->where('fees.members', 1));
    $this->actingAs(userWith('members.view', 'transactions.view'))->get("/members/{$member->id}")->assertInertia(fn (Page $page) => $page->where('fees', null));
    $this->get('/dashboard')->assertInertia(fn (Page $page) => $page->where('fees', null));
});

test('waiving the rest of a month keeps the paid part due when that payment is reversed', function () {
    feesFrom('2026-03-01');
    $member = payer();
    $this->post('/fees/collection', feeForm([$member->id => '200']))->assertSessionHasNoErrors();
    $due = MembershipDue::query()->sole();
    $this->post("/fees/dues/{$due->id}/waive", ['reason' => 'বাকিটা মাফ'])->assertSessionHasNoErrors();
    expect(unpaidOf($member))->toBe(['2026-03-01' => '0.00'])->and($due->refresh()->waived_amount)->toBe('100.00');
    reverseEntry(Transaction::query()->sole());
    expect(unpaidOf($member))->toBe(['2026-03-01' => '200.00']);
    $this->post("/fees/dues/{$due->id}/waive", ['reason' => 'সবটা মাফ'])->assertSessionHasNoErrors();
    expect(unpaidOf($member))->toBe(['2026-03-01' => '0.00'])->and($due->refresh()->waived_amount)->toBe('300.00');
    $this->post("/fees/dues/{$due->id}/restore")->assertSessionHasNoErrors();
    expect(unpaidOf($member))->toBe(['2026-03-01' => '300.00']);
});

test('a status written down late leaves charged months to be waived, and charges missing ones', function () {
    feesFrom();
    $member = payer();
    $register = app(MemberRegister::class);
    app(Fees::class)->createDues();
    $register->changeStatus($member, MemberStatus::Inactive, '2026-02-20', null, null, $this->me);
    expect(array_keys(unpaidOf($member)))->toBe(['2026-01-01', '2026-02-01', '2026-03-01']);
    $this->travelTo('2026-05-10');
    $register->changeStatus($member, MemberStatus::Active, '2026-04-30', null, null, $this->me);
    app(Fees::class)->createDues();
    expect(array_keys(unpaidOf($member)))->toBe(['2026-01-01', '2026-02-01', '2026-03-01', '2026-05-01']);
});

test('a type with a fee rate cannot be deleted', function () {
    $type = MemberType::create(['name_bn' => 'নতুন ধরন']);
    FeeRate::create(['member_type_id' => $type->id, 'effective_from' => '2026-01-01', 'amount' => '50']);
    $this->delete("/setup/member-types/{$type->id}")->assertSessionHasErrors();
    expect($type->fresh())->not->toBeNull();
});

test('a coming month that is partly paid is not called unpaid', function () {
    feesFrom('2026-03-01');
    $member = payer();
    $this->post('/fees/collection', feeForm([$member->id => '400']))->assertSessionHasNoErrors();
    $this->get('/fees/collection')->assertInertia(fn (Page $page) => $page->where('members.0.owed', '0.00')->where('members.0.months', 0)->where('members.0.fee', '300.00'));
    $this->travelTo('2026-04-02');
    $this->get('/fees/collection')->assertInertia(fn (Page $page) => $page->where('members.0.owed', '200.00')->where('members.0.first', '2026-04-01'));
});

test('the first month chosen for a member counts instead of the month after joining', function () {
    feesFrom();
    $late = payer(['joined_on' => '2026-03-10']);
    $waited = payer(['joined_on' => '2026-03-10'], MemberStatus::Pending);
    app(MemberRegister::class)->decide($waited, true, '2026-03-12', null, $this->me);
    $other = payer(['joined_on' => '2026-03-10']);
    $start = fn (Member $member, ?string $month) => $this->put('/fees/start-months', ['members' => [['member_id' => $member->id, 'fee_from' => $month]]]);
    $this->get('/fees')->assertInertia(fn (Page $page) => $page->where('totals.owed', '0.00')->where('earliest', '2026-01-01')->missing('starts')
        ->reloadOnly('starts', fn (Page $page) => $page->has('starts', 3)->where('starts.0.fee_from', null)->where('starts.0.usual', '2026-04-01')));

    // Any day of the month will do, and months before the first rate are not charged.
    $this->put('/fees/start-months', ['members' => [['member_id' => $late->id, 'fee_from' => '2026-02-17'], ['member_id' => $waited->id, 'fee_from' => '2025-06-01']]])->assertSessionHasNoErrors();
    expect(array_keys(unpaidOf($late)))->toBe(['2026-02-01', '2026-03-01'])
        ->and(array_keys(unpaidOf($waited)))->toBe(['2026-01-01', '2026-02-01', '2026-03-01'])
        ->and(unpaidOf($other))->toBe([])
        ->and(AuditLog::query()->where('module', 'members')->where('event', 'updated')->where('subject_id', $late->id)->latest('id')->firstOrFail()->new_values)->toHaveKey('fee_from');
    $this->get("/fees/members/{$late->id}")->assertInertia(fn (Page $page) => $page->where('owed', '600.00')->where('first_month', '2026-02-01')->where('member.usual', '2026-04-01'));

    $this->get("/fees/members/{$waited->id}")->assertInertia(fn (Page $page) => $page->where('member.fee_from', '2025-06-01')->where('first_month', '2026-01-01'));

    // Later takes back what was charged, and empty is the month after joining again.
    $start($late, '2026-03-01')->assertSessionHasNoErrors();
    expect(array_keys(unpaidOf($late)))->toBe(['2026-03-01']);
    $start($late, null)->assertSessionHasNoErrors();
    expect(unpaidOf($late))->toBe([]);
});

test('a first month cannot move past a month that was paid, and then nothing is saved', function () {
    feesFrom();
    [$paid, $other] = [payer(), payer()];
    $this->post('/fees/collection', feeForm([$paid->id => '300']))->assertSessionHasNoErrors();
    $this->put('/fees/start-months', ['members' => [['member_id' => $other->id, 'fee_from' => '2026-03-01'], ['member_id' => $paid->id, 'fee_from' => '2026-03-01']]])->assertSessionHasErrors('members.1.fee_from');
    expect($other->fresh()->fee_from)->toBeNull()->and($paid->fresh()->fee_from)->toBeNull()->and(array_keys(unpaidOf($paid)))->toBe(['2026-01-01', '2026-02-01', '2026-03-01']);
});

test('a first month charges nobody who left, is silent or still waits', function () {
    feesFrom();
    $silent = payer(['member_type_id' => MemberType::query()->orderByDesc('id')->firstOrFail()->id]);
    $waiting = payer(['joined_on' => '2026-03-10'], MemberStatus::Pending);
    $left = payer(['joined_on' => '2026-01-20']);
    app(MemberRegister::class)->changeStatus($left, MemberStatus::Inactive, '2026-02-10', null, null, $this->me);
    $this->put('/fees/start-months', ['members' => array_map(fn (Member $member): array => ['member_id' => $member->id, 'fee_from' => '2026-01-01'], [$silent, $waiting, $left])])->assertSessionHasNoErrors();
    expect(unpaidOf($silent))->toBe([])->and(unpaidOf($waiting))->toBe([])->and(array_keys(unpaidOf($left)))->toBe(['2026-01-01', '2026-02-01']);
});

test('a new first month for everyone moves all members except those with their own', function () {
    feesFrom('2026-03-01');
    FeeRate::create(['member_type_id' => MemberType::query()->orderBy('id')->firstOrFail()->id, 'effective_from' => '2025-01-01', 'amount' => '300']);
    [$late, $own, $older] = [payer(['joined_on' => '2026-03-10']), payer(['joined_on' => '2026-03-10']), payer()];
    // A month of their own may lie before the one for everyone.
    $this->put('/fees/start-months', ['members' => [['member_id' => $own->id, 'fee_from' => '2025-12-01']]])->assertSessionHasNoErrors();
    expect(array_keys(unpaidOf($own)))->toBe(['2025-12-01', '2026-01-01', '2026-02-01', '2026-03-01'])->and(unpaidOf($late))->toBe([]);
    $this->get("/fees/members/{$own->id}")->assertInertia(fn (Page $page) => $page->where('first_month', '2025-12-01'));
    $set = fn (string $month, bool $all) => $this->put('/setup/fees', ['start_month' => $month, 'max_advance' => 12, 'for_all' => $all]);

    // Without the tick only the month in the settings changes.
    $set('2026-02-01', false)->assertSessionHasNoErrors();
    expect($late->fresh()->fee_from)->toBeNull();
    $set('2026-01-01', true)->assertSessionHasNoErrors();
    expect(array_keys(unpaidOf($late)))->toBe(['2026-01-01', '2026-02-01', '2026-03-01'])
        ->and(array_keys(unpaidOf($older)))->toBe(['2026-01-01', '2026-02-01', '2026-03-01'])
        ->and($older->fresh()->fee_from)->toBeNull()
        ->and($own->fresh()->fee_from->toDateString())->toBe('2025-12-01');

    // Who had the month of everyone moves along with it, and the own month still stays.
    $set('2026-03-01', true)->assertSessionHasNoErrors();
    expect(array_keys(unpaidOf($late)))->toBe(['2026-03-01'])->and(array_keys(unpaidOf($older)))->toBe(['2026-03-01'])->and(unpaidOf($own))->toHaveCount(4);

    // Saving the same month again moves nobody who joined since.
    $new = payer(['joined_on' => '2026-03-10']);
    $set('2026-03-01', true)->assertSessionHasNoErrors();
    expect($new->fresh()->fee_from)->toBeNull();

    // Past a paid month it is refused, and nothing is saved.
    $this->post('/fees/collection', feeForm([$late->id => '300']))->assertSessionHasNoErrors();
    $set('2026-04-01', true)->assertSessionHasErrors('start_month');
    expect($late->fresh()->fee_from->toDateString())->toBe('2026-03-01')->and(unpaidOf($older))->toHaveCount(1);
});

test('a receipt brings the mobile of the member only to those who may see members', function () {
    feesFrom();
    $member = payer();
    $member->update(['mobile' => '01712345678']);
    $this->post('/fees/collection', feeForm([$member->id => '300']))->assertSessionHasNoErrors();
    $fee = Transaction::query()->sole();
    $collection = "/fees/collection?saved={$fee->collection_batch}";

    $this->actingAs(userWith('fees.collect', 'members.view'))->get($collection)->assertInertia(fn (Page $page) => $page->where('saved.0.mobile', '01712345678'));
    $this->get("/transactions/{$fee->id}/receipt")->assertInertia(fn (Page $page) => $page->where('entry.mobile', '01712345678'));
    $this->actingAs(userWith('fees.collect'))->get($collection)->assertInertia(fn (Page $page) => $page->where('saved.0.mobile', null));
    $this->get("/transactions/{$fee->id}/receipt")->assertInertia(fn (Page $page) => $page->where('entry.mobile', null));
});

test('what is given on top of a fee can be a donation with its own receipt', function () {
    feesFrom();
    $member = payer();
    $gift = Category::query()->where('type', 'income')->whereNull('system_key')->inOrder()->firstOrFail();
    $this->get('/fees/collection')->assertInertia(fn (Page $page) => $page->where('gifts.0.id', $gift->id)->where('gifts', fn ($gifts) => ! collect($gifts)->pluck('name')->contains('Monthly Membership Fee')));
    $form = feeForm([$member->id => '300']);
    $form['payments'][0] += ['donation' => '৭০০', 'donation_category_id' => $gift->id];

    // Sent twice, it is saved once.
    $this->post('/fees/collection', $form)->assertSessionHasNoErrors();
    $this->post('/fees/collection', $form)->assertSessionHasNoErrors();
    [$fee, $donation] = Transaction::query()->with('category', 'account')->orderBy('id')->get()->all();
    expect(Transaction::query()->count())->toBe(2)
        ->and([$fee->amount, $fee->document_no, $fee->category->system_key])->toBe(['300.00', 1, 'membership_fee'])
        ->and([$donation->amount, $donation->document_no, $donation->category_id, $donation->member_id, $donation->collection_batch])->toBe(['700.00', 2, $gift->id, $member->id, $fee->collection_batch])
        ->and($donation->allocations()->count())->toBe(0)
        // Only the oldest month is paid, and nothing ahead.
        ->and(unpaidOf($member))->toBe(['2026-01-01' => '0.00', '2026-02-01' => '300.00', '2026-03-01' => '300.00'])
        ->and(balanceOf($fee->account))->toBe('1000.00')
        ->and(app(Ledger::class)->problems())->toBe([]);
    $this->get('/fees/collection?saved='.$form['request_key'])->assertInertia(fn (Page $page) => $page->has('saved', 2)->has('saved.0.months', 1)->has('saved.1.months', 0));

    // The same form with another donation is not a second click.
    $form['payments'][0]['donation'] = '800';
    $this->post('/fees/collection', $form)->assertSessionHasErrors('transaction_date');

    // Taking back the donation leaves the fee as it is.
    reverseEntry($donation);
    expect(unpaidOf($member)['2026-01-01'])->toBe('0.00')->and(balanceOf($fee->account))->toBe('300.00');
});

test('a donation with a fee is refused as a whole, and only for those who may write income', function () {
    feesFrom();
    $member = payer();
    $fees = Category::query()->where('system_key', Category::MEMBERSHIP_FEE)->sole();
    $gift = Category::query()->where('type', 'income')->whereNull('system_key')->inOrder()->firstOrFail();
    $form = function (array $changes) use ($member): array {
        $form = feeForm([$member->id => '300']);
        $form['payments'][0] = [...$form['payments'][0], ...$changes];

        return $form;
    };
    $this->post('/fees/collection', $form(['donation' => '700', 'donation_category_id' => $fees->id]))->assertSessionHasErrors('category_id');
    $this->post('/fees/collection', $form(['donation' => '700']))->assertSessionHasErrors('payments.0.donation_category_id');
    $this->post('/fees/collection', $form(['donation' => '0', 'donation_category_id' => $gift->id]))->assertSessionHasErrors('payments.0.donation');
    expect(Transaction::query()->count())->toBe(0);

    $this->actingAs(userWith('fees.collect'));
    $this->get('/fees/collection')->assertInertia(fn (Page $page) => $page->has('gifts', 0));
    $this->post('/fees/collection', $form(['donation' => '700', 'donation_category_id' => $gift->id]))->assertForbidden();
    $this->post('/fees/collection', $form([]))->assertSessionHasNoErrors();
    expect(Transaction::query()->count())->toBe(1);
});

test('a fee from the old books pays the month it was written for, not the oldest', function () {
    feesFrom();
    $member = payer();
    $details = ['transaction_date' => '2026-02-01', 'amount' => '300', 'financial_account_id' => account()->id, 'payment_method_id' => (int) DB::table('payment_methods')->min('id'), 'fund_id' => fundId()];
    $key = (string) Str::uuid();
    $entry = app(Fees::class)->recordOld($member->id, '2026-02-01', $details, $key, $this->me);

    expect(app(Fees::class)->recordOld($member->id, '2026-02-01', $details, $key, $this->me)->id)->toBe($entry->id)
        ->and($entry->is_historical)->toBeTrue()
        ->and(FeeAllocation::query()->count())->toBe(1)
        ->and(unpaidOf($member))->toBe(['2026-01-01' => '300.00', '2026-02-01' => '0.00', '2026-03-01' => '300.00'])
        ->and(fn () => app(Fees::class)->recordOld($member->id, '2026-02-01', $details, (string) Str::uuid(), $this->me))->toThrow(ValidationException::class)
        ->and(Transaction::query()->count())->toBe(1);

    reverseEntry($entry);
    expect(unpaidOf($member)['2026-02-01'])->toBe('300.00');
});

test('payments from the old books do not lock the first month or a rate, and stay paid', function () {
    $rate = feesFrom();
    [$member, $other] = [payer(), payer()];
    $details = ['transaction_date' => '2026-02-01', 'financial_account_id' => account()->id, 'payment_method_id' => (int) DB::table('payment_methods')->min('id'), 'fund_id' => fundId()];
    app(Fees::class)->recordOld($member->id, '2026-01-01', [...$details, 'amount' => '300'], (string) Str::uuid(), $this->me);
    $part = app(Fees::class)->recordOld($member->id, '2026-02-01', [...$details, 'amount' => '100'], (string) Str::uuid(), $this->me);
    app(Fees::class)->createDues();
    $this->get('/setup/fees')->assertInertia(fn (Page $page) => $page->where('is_locked', false)->where('rates.0.is_locked', false));
    $change = fn (string $from, string $amount) => $this->put("/setup/fee-rates/{$rate->id}", ['effective_from' => $from, 'is_applicable' => true, 'amount' => $amount]);

    // A later first month: what was paid stays, and nobody owes the rest.
    $this->put('/setup/fees', ['start_month' => '2026-03-01', 'max_advance' => 12])->assertSessionHasNoErrors();
    expect(unpaidOf($member))->toBe(['2026-01-01' => '0.00', '2026-02-01' => '0.00', '2026-03-01' => '300.00'])
        ->and(unpaidOf($other))->toBe(['2026-03-01' => '300.00']);

    // Back to the earlier month and another rate, in one step each.
    $this->put('/setup/fees', ['start_month' => '2025-12-01', 'max_advance' => 12])->assertSessionHasNoErrors();
    $change('2025-12-20', '400')->assertSessionHasNoErrors();
    expect(unpaidOf($member))->toBe(['2025-12-01' => '400.00', '2026-01-01' => '0.00', '2026-02-01' => '0.00', '2026-03-01' => '400.00'])
        ->and(unpaidOf($other))->toBe(['2025-12-01' => '400.00', '2026-01-01' => '400.00', '2026-02-01' => '400.00', '2026-03-01' => '400.00'])
        ->and($rate->fresh())->effective_from->toDateString()->toBe('2025-12-01');

    // An old payment that is reversed is owed like any other month, at the rate of now.
    reverseEntry($part);
    app(Fees::class)->createDues();
    expect(unpaidOf($member)['2026-02-01'])->toBe('400.00');

    // The first fee taken here locks both.
    $this->post('/fees/collection', feeForm([$other->id => '400']))->assertSessionHasNoErrors();
    $change('2026-01-01', '400')->assertSessionHasErrors('effective_from');
    $this->delete("/setup/fee-rates/{$rate->id}")->assertSessionHasErrors('rate');
    $this->put('/setup/fees', ['start_month' => '2026-01-01', 'max_advance' => 12])->assertSessionHasErrors('start_month');
    expect($rate->fresh()->effective_from->toDateString())->toBe('2025-12-01');
});

test('a rate cannot move onto another rate, or into months that another rate charged', function () {
    $rate = feesFrom();
    payer();
    app(Fees::class)->createDues();
    $next = FeeRate::create(['member_type_id' => $rate->member_type_id, 'effective_from' => '2026-06-01', 'amount' => '500']);
    $change = fn (string $from) => $this->put("/setup/fee-rates/{$next->id}", ['effective_from' => $from, 'is_applicable' => true, 'amount' => '500']);
    $change('2026-01-01')->assertSessionHasErrors('effective_from');
    $change('2026-03-01')->assertSessionHasErrors('effective_from');
    $change('2026-04-01')->assertSessionHasNoErrors();
    expect($next->fresh()->effective_from->toDateString())->toBe('2026-04-01');
});

/** A payment from the old books for one month. */
function oldFee(Member $member, string $month, string $amount): Transaction
{
    $details = ['transaction_date' => $month, 'amount' => $amount, 'financial_account_id' => account()->id, 'payment_method_id' => (int) DB::table('payment_methods')->min('id'), 'fund_id' => fundId()];

    return app(Fees::class)->recordOld($member->id, $month, $details, (string) Str::uuid(), test()->me);
}

test('saving a rate without a change leaves the unpaid rest of an old month', function () {
    $rate = feesFrom();
    $member = payer();
    oldFee($member, '2026-01-01', '100');
    $lines = AuditLog::query()->count();
    $change = fn (string $amount) => $this->put("/setup/fee-rates/{$rate->id}", ['effective_from' => '2026-01-01', 'is_applicable' => true, 'amount' => $amount])->assertSessionHasNoErrors();

    $change('300');
    expect(unpaidOf($member)['2026-01-01'])->toBe('200.00')->and(AuditLog::query()->count())->toBe($lines);

    // A real change asks for nothing more, and says so in the audit log.
    $change('400');
    $line = AuditLog::query()->where('event', 'due_settled')->sole();
    expect(unpaidOf($member))->toBe(['2026-01-01' => '0.00', '2026-02-01' => '400.00', '2026-03-01' => '400.00'])
        ->and($line->old_values)->toBe(['amount' => '300.00'])->and($line->new_values)->toBe(['amount' => '100.00'])
        ->and(MembershipDue::query()->where('month', '2026-01-01')->sole()->updated_by)->toBe($this->me->id);
});

test('an old payment that was reversed locks nothing, and its month is charged again', function () {
    $rate = feesFrom();
    $member = payer();
    reverseEntry(oldFee($member, '2026-01-01', '100'));
    oldFee($member, '2026-01-01', '150');
    reverseEntry(oldFee($member, '2026-02-01', '300'));
    $this->get('/setup/fees')->assertInertia(fn (Page $page) => $page->where('is_locked', false)->where('rates.0.is_locked', false));

    // Only what was not reversed counts as paid.
    $this->put("/setup/fee-rates/{$rate->id}", ['effective_from' => '2026-01-01', 'is_applicable' => true, 'amount' => '400'])->assertSessionHasNoErrors();
    expect(unpaidOf($member))->toBe(['2026-01-01' => '0.00', '2026-02-01' => '400.00', '2026-03-01' => '400.00'])
        ->and(MembershipDue::query()->where('month', '2026-01-01')->sole()->amount)->toBe('150.00');

    $this->put('/setup/fees', ['start_month' => '2026-03-01', 'max_advance' => 12])->assertSessionHasNoErrors();
    expect(unpaidOf($member))->toBe(['2026-01-01' => '0.00', '2026-03-01' => '400.00'])->and(app(Ledger::class)->problems())->toBe([]);
});

test('old payments stay paid when a rate is deleted or a member begins later', function () {
    $rate = feesFrom();
    [$moved, $other] = [payer(), payer()];

    foreach ([$moved, $other] as $member) {
        oldFee($member, '2026-01-01', '300');
        oldFee($member, '2026-02-01', '100');
    }

    $this->put('/fees/start-months', ['members' => [['member_id' => $moved->id, 'fee_from' => '2026-03-01']]])->assertSessionHasNoErrors();
    expect(unpaidOf($moved))->toBe(['2026-01-01' => '0.00', '2026-02-01' => '0.00', '2026-03-01' => '300.00'])
        ->and(unpaidOf($other))->toBe(['2026-01-01' => '0.00', '2026-02-01' => '200.00', '2026-03-01' => '300.00']);

    $this->delete("/setup/fee-rates/{$rate->id}")->assertSessionHasNoErrors();
    expect(unpaidOf($moved))->toBe(['2026-01-01' => '0.00', '2026-02-01' => '0.00'])->and(unpaidOf($other))->toBe(['2026-01-01' => '0.00', '2026-02-01' => '0.00']);
});

test('a waived month locks its rate and the first month', function () {
    $rate = feesFrom();
    $member = payer();
    app(Fees::class)->createDues();
    $due = MembershipDue::query()->where('month', '2026-01-01')->sole();
    $this->post("/fees/dues/{$due->id}/waive", ['reason' => 'কমিটির সিদ্ধান্ত'])->assertSessionHasNoErrors();

    $this->get('/setup/fees')->assertInertia(fn (Page $page) => $page->where('rates.0.is_locked', true));
    $this->put("/setup/fee-rates/{$rate->id}", ['effective_from' => '2026-01-01', 'is_applicable' => true, 'amount' => '400'])->assertSessionHasErrors('effective_from');
    $this->delete("/setup/fee-rates/{$rate->id}")->assertSessionHasErrors('rate');
    $this->put('/setup/fees', ['start_month' => '2026-02-01', 'max_advance' => 12])->assertSessionHasErrors('start_month');
    expect($due->fresh())->waived_amount->toBe('300.00')->and(unpaidOf($member)['2026-01-01'])->toBe('0.00');
});
