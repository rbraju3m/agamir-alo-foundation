<?php

use App\Enums\MemberStatus;
use App\Enums\TransactionType;
use App\Models\Beneficiary;
use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Models\FeeRate;
use App\Models\ImportBatch;
use App\Models\Meeting;
use App\Models\Member;
use App\Models\MembershipDue;
use App\Models\MemberType;
use App\Models\Notice;
use App\Models\PageVisit;
use App\Models\Position;
use App\Models\ReversalRequest;
use App\Models\Setting;
use App\Models\SignIn;
use App\Models\Transaction;
use App\Models\User;
use App\Services\MemberRegister;
use App\Services\Notices;
use App\Services\Settings;
use App\Services\Transactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    $this->travelTo('2026-12-25 12:00:00');
    $this->writer = userWith('transactions.view', 'expenses.create', 'expenses.post', 'income.create', 'income.post', 'reversals.request');
    $this->approver = userWith('transactions.view', 'expenses.approve', 'reversals.approve', 'members.view', 'members.approve');
    $this->outsider = userWith('members.view', 'expenses.approve');
});

/** @return list<string> The kinds that wait for a user, the oldest first. */
function heardBy(User $user): array
{
    return Notice::query()->where('user_id', $user->id)->whereNull('read_at')->orderBy('id')->pluck('kind')->all();
}

/** An expense by the writer that was sent for approval. */
function sentExpense(array $changes = []): Transaction
{
    $expense = draftOf('expense', by: test()->writer, changes: $changes);
    test()->actingAs(test()->writer)->post("/expenses/{$expense->id}/submit")->assertSessionHasNoErrors();

    return $expense;
}

/** What the bell sends to a user. */
function bellOf(User $user): array
{
    return test()->actingAs($user)->getJson('/notifications/recent')->assertOk()->json();
}

test('an expense that waits is told to those who may approve it, and to nobody else', function () {
    $away = userWith('transactions.view', 'expenses.approve');
    $away->update(['is_active' => false]);
    // May approve expenses in general, but not one they wrote.
    $this->writer->roles->first()->givePermissionTo('expenses.approve');
    $expense = sentExpense();

    expect(heardBy($this->approver))->toBe(['expense.approve'])
        ->and(heardBy($this->writer))->toBe([])->and(heardBy($this->outsider))->toBe([])->and(heardBy($away))->toBe([]);

    $row = bellOf($this->approver)['notices'][0];
    expect($row['entry']['id'])->toBe($expense->id)->and($row['entry']['amount'])->toBe('500.00')->and($row['actor'])->toBe($this->writer->name)->and($row['is_read'])->toBeFalse();
});

test('the approval is told to the writer and the sender, and to others who can post it', function () {
    [$sender, $poster, $second] = [userWith('transactions.view', 'expenses.create'), userWith('transactions.view', 'expenses.post'), userWith('transactions.view', 'expenses.approve')];
    $expense = draftOf('expense', by: $this->writer);
    $this->actingAs($sender)->post("/expenses/{$expense->id}/submit");
    expect(heardBy($second))->toBe(['expense.approve']);
    $this->actingAs($this->approver)->post("/expenses/{$expense->id}/approve")->assertSessionHasNoErrors();

    expect(heardBy($this->writer))->toBe(['expense.approved'])->and(heardBy($sender))->toBe(['expense.approved'])->and(heardBy($poster))->toBe(['expense.post'])
        // Nobody else has to decide any more.
        ->and(heardBy($second))->toBe([])->and(heardBy($this->approver))->toBe([]);

    // Whoever posts it is told nothing, and the writer hears that it is done.
    $this->actingAs($poster)->post("/expenses/{$expense->id}/post")->assertSessionHasNoErrors();
    expect(heardBy($poster))->toBe([])->and(heardBy($this->writer))->toBe(['expense.approved', 'entry.posted']);
});

test('an expense that goes back tells the writer and the sender why', function () {
    $sender = userWith('transactions.view', 'expenses.create');
    $expense = draftOf('expense', by: $this->writer);
    $this->actingAs($sender)->post("/expenses/{$expense->id}/submit");
    $this->actingAs($this->approver)->post("/expenses/{$expense->id}/return", ['reason' => 'ভাউচার নেই'])->assertSessionHasNoErrors();

    expect(heardBy($this->writer))->toBe(['expense.returned'])->and(heardBy($sender))->toBe(['expense.returned'])
        ->and(bellOf($this->writer)['notices'][0]['reason'])->toBe('ভাউচার নেই');
});

test('changing or cancelling an expense ends the waiting', function (string $step) {
    $account = account('1000');
    $expense = draftOf('expense', $account, by: $this->writer);
    app(Transactions::class)->submit($expense, $this->writer);
    expect(heardBy($this->approver))->toBe(['expense.approve']);

    $this->actingAs($this->writer)->post(...($step === 'change' ? ["/expenses/{$expense->id}", entryForm('expense', $account, '300')] : ["/expenses/{$expense->id}/cancel", ['reason' => 'ভুল']]))->assertSessionHasNoErrors();
    expect(heardBy($this->approver))->toBe([])->and(heardBy($this->writer))->toBe([]);
})->with(['change', 'cancel']);

test('income waits only when its writer may not post it', function () {
    $clerk = userWith('transactions.view', 'income.create');
    draftOf('income', by: $this->writer);
    expect(Notice::query()->count())->toBe(0);

    $income = draftOf('income', by: $clerk);
    expect(heardBy($this->writer))->toBe(['income.post'])->and(heardBy($clerk))->toBe([]);
    $this->actingAs($this->writer)->post("/income/{$income->id}/cancel", ['reason' => 'দুইবার লেখা'])->assertSessionHasNoErrors();
    expect(heardBy($this->writer))->toBe([])->and(heardBy($clerk))->toBe(['entry.cancelled']);
});

test('a reversal is asked for, and the answer comes back', function (bool $approved) {
    $entry = postedEntry('income', account('1000'));
    $author = $entry->creator()->first();
    $author->assignRole(userWith('transactions.view')->roles->first());
    Notice::query()->delete();
    $this->actingAs($this->writer)->post("/transactions/{$entry->id}/reversal-request", ['reason' => 'ভুল অঙ্ক'])->assertSessionHasNoErrors();
    expect(heardBy($this->approver))->toBe(['reversal.approve'])->and(bellOf($this->approver)['notices'][0]['reason'])->toBe('ভুল অঙ্ক');

    $service = app(Transactions::class);
    $request = ReversalRequest::query()->sole();
    $this->actingAs($this->approver);
    $approved ? $service->approveReversal($request, $this->approver) : $service->refuseReversal($request, 'ঠিক আছে', $this->approver);

    expect(heardBy($this->approver))->toBe([])->and(heardBy($this->writer))->toBe([$approved ? 'reversal.approved' : 'reversal.refused'])
        ->and(heardBy($author))->toBe($approved ? ['entry.reversed'] : []);
})->with([true, false]);

test('a new member is told to those who approve, and the decision to who added them', function (bool $approved) {
    $adder = userWith('members.view', 'members.create');
    $this->actingAs($adder);
    $member = app(MemberRegister::class)->add(['name_bn' => 'রহিম', 'joined_on' => '2026-12-01', 'member_type_id' => MemberType::query()->first()->id]);
    expect(heardBy($this->approver))->toBe(['member.approve'])->and(heardBy($this->outsider))->toBe([])->and(heardBy($adder))->toBe([]);

    $this->actingAs($this->approver)->post("/members/{$member->id}/".($approved ? 'approve' : 'reject'), ['effective_on' => '2026-12-25', 'reason' => 'কারণ'])->assertSessionHasNoErrors();
    expect(heardBy($this->approver))->toBe([])->and(heardBy($adder))->toBe([$approved ? 'member.approved' : 'member.rejected'])
        ->and(bellOf($adder)['notices'][0]['member']['name_bn'])->toBe('রহিম');

    // A later change of status is not a decision about a new member.
    if ($approved) {
        $this->actingAs($this->approver);
        app(MemberRegister::class)->changeStatus($member, MemberStatus::Inactive, '2026-12-25', 'x', null, superAdmin());
        expect(heardBy($adder))->toBe(['member.approved']);
    }
})->with([true, false]);

test('members of an import are one message, which ends with the last of them', function () {
    $importer = superAdmin();
    $this->actingAs($importer);
    $this->post('/imports/members', ['file' => UploadedFile::fake()->createWithContent('a.csv', "নাম\nরহিম\nকরিম\n")])->assertSessionHasNoErrors();
    $batch = ImportBatch::query()->sole();
    $this->put("/imports/members/{$batch->id}/mapping", ['mapping' => $batch->mapping, 'defaults' => ['member_type' => 'সাধারণ সদস্য', 'status' => 'pending', 'joined_on' => '2026-01-01']])->assertSessionHasNoErrors();
    $this->post("/imports/members/{$batch->id}/accept")->assertSessionHasNoErrors();
    expect(heardBy($this->approver))->toBe(['members.approve'])->and(heardBy($importer))->toBe([])->and(bellOf($this->approver)['notices'][0]['waits'])->toBe(['count' => 2]);

    foreach (Member::query()->get() as $index => $member) {
        expect(heardBy($this->approver))->toBe($index < 2 ? ['members.approve'] : []);
        $this->actingAs($importer)->post("/members/{$member->id}/approve", ['effective_on' => '2026-12-25'])->assertSessionHasNoErrors();
    }

    expect(heardBy($this->approver))->toBe([]);
});

test('an import that is undone takes its message away', function () {
    $batch = ImportBatch::create(['kind' => 'members', 'original_name' => 'a.csv', 'file_hash' => str_repeat('a', 64), 'headers' => ['name'], 'status' => 'accepted', 'row_count' => 1]);
    Notice::create(['user_id' => $this->approver->id, 'kind' => 'members.approve', 'subject_type' => 'ImportBatch', 'subject_id' => $batch->id, 'data' => ['count' => 1]]);
    $this->actingAs(superAdmin())->post("/imports/members/{$batch->id}/undo")->assertSessionHasNoErrors();
    expect(Notice::query()->count())->toBe(0);
});

test('the old books, fees and refused changes tell nobody', function () {
    $account = account('1000');
    $form = Arr::except(entryForm('expense', $account, '100', ['transaction_date' => '2026-02-01']), 'request_key');
    $this->actingAs($this->writer);
    app(Transactions::class)->recordOld(TransactionType::Expense, $form, (string) Str::uuid(), $this->writer);
    app(Transactions::class)->takeDonation(Arr::except(entryForm('income', $account), ['fund_id', 'request_key']), (string) Str::uuid(), $this->writer);
    expect(Transaction::query()->count())->toBe(2)->and(Notice::query()->count())->toBe(0);

    DB::beginTransaction();
    sentExpense();
    expect(Notice::query()->count())->toBeGreaterThan(0);
    DB::rollBack();
    expect(Notice::query()->count())->toBe(0);
});

test('someone who received help stays hidden, and a lost permission hides everything', function () {
    $helped = Beneficiary::create(['name' => 'করিমন বিবি']);
    $expense = sentExpense(['beneficiary_id' => $helped->id]);
    $answer = json_encode($this->actingAs($this->approver)->getJson('/notifications/recent')->json(), JSON_UNESCAPED_UNICODE);
    expect($answer)->not->toContain('করিমন')->toContain('"kind":"hidden"')
        ->and(json_encode(Notice::query()->get(), JSON_UNESCAPED_UNICODE))->not->toContain('করিমন')->not->toContain('500');

    $this->approver->roles->first()->revokePermissionTo('transactions.view');
    $row = bellOf($this->approver->fresh())['notices'][0];
    expect($row['entry'])->toBeNull()->and($row['reason'])->toBeNull();
    $this->post("/notifications/{$row['id']}/open")->assertRedirect('/notifications');
    expect($expense->id)->toBeInt();
});

test('the bell counts what is new, and opening a notice reads it', function () {
    $expense = sentExpense();
    $bell = bellOf($this->approver);
    expect($bell['news'])->toBe(['count' => 1, 'last' => $bell['notices'][0]['id']])->and($bell['unread'])->toBe(1);
    sentExpense();

    // What came after the list was shown is still new.
    $this->actingAs($this->approver)->post('/notifications/seen', ['last' => $bell['notices'][0]['id']])->assertOk()->assertJsonPath('news.count', 1);
    expect(bellOf($this->approver))->unread->toBe(2);

    $this->post("/notifications/{$bell['notices'][0]['id']}/open")->assertRedirect("/transactions/{$expense->id}");
    $this->get('/notifications?show=unread')->assertInertia(fn (Page $page) => $page->component('Notifications/Index')->has('notices.data', 1)->where('unread', 1)->where('news.count', 0));
    $this->post('/notifications/read')->assertRedirect();
    $this->get('/notifications')->assertInertia(fn (Page $page) => $page->has('notices.data', 2)->where('unread', 0)->where('news.count', 0)->where('show', 'all'));
});

test('nobody opens or reads the notices of someone else', function () {
    $this->getJson('/notifications/recent')->assertUnauthorized();
    sentExpense();
    $notice = Notice::query()->where('user_id', $this->approver->id)->sole();
    $this->actingAs($this->outsider)->post("/notifications/{$notice->id}/open")->assertNotFound();
    $this->post('/notifications/read');
    $this->post('/notifications/seen', ['last' => 999999]);
    expect($notice->fresh())->read_at->toBeNull()->seen_at->toBeNull()->and(bellOf($this->outsider)['notices'])->toBe([]);
});

test('asking for news does not count as working', function () {
    $this->post('/login', ['login' => $this->approver->email, 'password' => 'password1']);
    $this->travel(30)->minutes();
    $this->getJson('/notifications/recent')->assertOk();
    expect(SignIn::query()->sole()->last_seen_at->toDateTimeString())->toBe('2026-12-25 12:00:00')->and(PageVisit::query()->count())->toBe(0);
});

test('the questions of the bell do not use up the attempts for a password', function () {
    $this->actingAs($this->writer);
    collect(range(1, 12))->each(fn () => $this->getJson('/notifications/recent')->assertOk());
    $this->put('/account/password', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
});

test('what the system does by itself is told without a name', function () {
    app(MemberRegister::class)->add(['name_bn' => 'রহিম', 'joined_on' => '2026-12-01', 'member_type_id' => MemberType::query()->first()->id]);
    expect(bellOf($this->approver)['notices'][0])->kind->toBe('member.approve')->actor->toBeNull();
});

test('each day begins with what is still waiting, once, and never piles up', function () {
    sentExpense();
    $this->actingAs($this->approver)->get('/dashboard')->assertOk();
    // Today's own message is enough.
    expect(heardBy($this->approver))->toBe(['expense.approve']);

    foreach (['2026-12-26 09:00:00', '2026-12-27 09:00:00'] as $morning) {
        $this->travelTo($morning);
        $this->get('/dashboard')->assertOk();
        $this->get('/members')->assertOk();
        expect(heardBy($this->approver))->toBe(['expense.approve', 'remind.expenses']);
    }

    // Another device, or an emptied cache, does not make it new again.
    $this->post('/notifications/read');
    session()->forget('reminded_on');
    Cache::flush();
    $this->get('/dashboard')->assertOk();
    expect(heardBy($this->approver))->toBe([])->and(Notice::query()->where('kind', 'remind.expenses')->count())->toBe(1);

    // The writer cannot approve their own, so they are not reminded of it.
    $this->actingAs($this->writer)->get('/dashboard');
    expect(heardBy($this->writer))->toBe([]);
    $this->actingAs($this->approver)->post('/notifications/'.Notice::query()->where('kind', 'remind.expenses')->sole()->id.'/open')->assertRedirect('/transactions?stage=waiting');
});

test('those who take fees are reminded of the unpaid ones, with who owes most', function () {
    $type = MemberType::query()->first()->id;
    FeeRate::create(['member_type_id' => $type, 'effective_from' => '2026-01-01', 'amount' => '100']);
    $members = Member::factory()->count(6)->create(['member_type_id' => $type]);

    foreach ($members as $index => $member) {
        MembershipDue::create(['member_id' => $member->id, 'month' => '2026-12-01', 'amount' => (string) (($index + 1) * 100), 'source' => 'monthly']);
    }

    $cashier = userWith('fees.view', 'fees.collect');
    $this->actingAs($cashier)->get('/dashboard')->assertOk();
    $waits = bellOf($cashier)['notices'][0]['waits'];
    expect(heardBy($cashier))->toBe(['remind.fees'])->and($waits['count'])->toBe(6)->and($waits['total'])->toBe('2100.00')
        ->and($waits['people'])->toHaveCount(5)->and($waits['people'][0])->toMatchArray(['id' => $members[5]->id, 'amount' => '600.00']);

    $onlyLooks = userWith('fees.view');
    $this->actingAs($onlyLooks)->get('/dashboard');
    expect(heardBy($onlyLooks))->toBe([]);
});

test('two meetings missed in a row are a reminder, but not while meetings are off', function (bool $isOn) {
    $committee = Committee::create(['name_bn' => 'কমিটি', 'type' => 'executive', 'starts_on' => '2026-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
    $member = Member::factory()->create();
    CommitteeMember::create(['committee_id' => $committee->id, 'member_id' => $member->id, 'position_id' => Position::query()->first()->id, 'started_on' => '2026-01-01']);

    foreach (['2026-02-01', '2026-03-01'] as $day) {
        Meeting::create(['committee_id' => $committee->id, 'title' => 'সভা', 'held_on' => $day, 'status' => 'held'])->attendances()->create(['member_id' => $member->id, 'status' => 'absent']);
    }

    Setting::query()->where('key', Settings::PARTS)->sole()->update(['value' => ['activities' => true, 'meetings' => $isOn]]);
    Cache::flush();
    $viewer = userWith('meetings.view');
    $this->actingAs($viewer)->get('/dashboard')->assertOk();
    expect(heardBy($viewer))->toBe($isOn ? ['remind.meetings'] : []);
})->with([true, false]);

test('a reminder that fails does not stop the page', function () {
    $this->mock(Notices::class)->shouldReceive('remind')->andThrow(new RuntimeException('x'));
    $this->actingAs($this->approver)->get('/dashboard')->assertOk();
});

test('old notices are removed', function () {
    $of = fn (string $made, ?string $read) => Notice::create(['user_id' => $this->writer->id, 'kind' => 'remind.fees', 'created_at' => $made, 'read_at' => $read]);
    [$of('2026-08-01', '2026-08-02'), $of('2025-12-01', null)];
    $kept = [$of('2026-08-01', null)->id, $of('2026-08-01', '2026-12-01')->id];
    $this->artisan('model:prune', ['--model' => [Notice::class]]);
    expect(Notice::query()->pluck('id')->all())->toBe($kept);
});
