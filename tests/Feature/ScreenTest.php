<?php

use App\Enums\MemberStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Beneficiary;
use App\Models\Category;
use App\Models\Committee;
use App\Models\FeeRate;
use App\Models\Member;
use App\Models\MemberType;
use App\Models\ReversalRequest;
use App\Models\Team;
use App\Models\User;
use App\Services\Fees;
use App\Services\MemberRegister;
use App\Services\Settings;
use App\Services\Transactions;
use Illuminate\Support\Arr;

/** What only asking for one prop of a page gives, as the panel for approval does. */
function reviewOf(string $url, string $page): mixed
{
    $response = test()->get($url, ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => $page, 'X-Inertia-Partial-Data' => 'review', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())]);

    return $response->assertOk()->json('props.review');
}

test('entries are ordered by date or amount, and an unknown order changes nothing', function () {
    $this->actingAs(superAdmin());
    $account = account('5000');
    foreach (['100' => '2026-01-03', '300' => '2026-01-01', '200' => '2026-01-02'] as $amount => $date) {
        postedEntry('income', $account, (string) $amount, ['transaction_date' => $date]);
    }
    $order = fn (string $sort): array => array_column($this->get("/transactions?sort={$sort}")->assertOk()->inertiaProps('entries.data'), 'amount');

    expect($order('-amount'))->toBe(['300.00', '200.00', '100.00'])
        ->and($order('amount'))->toBe(['100.00', '200.00', '300.00'])
        ->and($order('date'))->toBe(['300.00', '200.00', '100.00'])
        ->and($order('-date'))->toBe(['100.00', '200.00', '300.00'])
        ->and($order('created_by;drop'))->toBe($order('-date'))
        ->and($this->get('/transactions?sort=password')->inertiaProps('sort'))->toBe('-date');
});

test('members are ordered by number, name or the day they joined', function () {
    $this->actingAs(userWith('members.view'));
    foreach ([[901, 'খালেদ', '2020-01-01'], [902, 'আনিস', '2022-01-01'], [903, 'গফুর', '2021-01-01']] as [$number, $name, $joined]) {
        Member::factory()->create(['member_no' => $number, 'name_bn' => $name, 'joined_on' => $joined]);
    }
    $order = fn (string $sort): array => array_column($this->get("/members?sort={$sort}")->assertOk()->inertiaProps('members.data'), 'member_no');

    expect($order('number'))->toBe([901, 902, 903])
        ->and($order('name'))->toBe([902, 901, 903])
        ->and($order('-joined'))->toBe([902, 903, 901])
        ->and($order('nid_hash'))->toBe([901, 902, 903]);
});

test('unpaid fees are ordered by what is owed, and who owes nothing comes last', function () {
    $this->actingAs(superAdmin());
    $type = MemberType::query()->firstOrFail();
    $start = today()->subMonths(4)->startOfMonth();
    app(Settings::class)->put(Settings::FEES, ['start_month' => $start->toDateString()]);
    FeeRate::create(['member_type_id' => $type->id, 'effective_from' => $start->toDateString(), 'amount' => '100']);
    $add = fn (string $name, int $months): Member => app(MemberRegister::class)->add(['name_bn' => $name, 'member_type_id' => $type->id, 'joined_on' => today()->startOfMonth()->subMonths($months)->toDateString()], MemberStatus::Active);
    [$long, $short] = [$add('ক', 5), $add('খ', 2)];
    app(Fees::class)->createDues();
    $order = fn (string $sort): array => array_column($this->get("/fees?sort={$sort}")->assertOk()->inertiaProps('members.data'), 'id');

    expect($order('-owed'))->toBe([$long->id, $short->id])
        ->and($order('owed'))->toBe([$short->id, $long->id])
        ->and($order('since'))->toBe([$long->id, $short->id])
        ->and($order('nothing'))->toBe($order('-owed'));

    // The member page shows the same months as the page of the fees.
    $months = $this->get("/members/{$long->id}")->inertiaProps('fee_months');
    expect($months)->toBe($this->get("/fees/members/{$long->id}")->inertiaProps('dues'))
        ->and($months)->not->toBeEmpty()
        ->and($this->actingAs(userWith('members.view'))->get("/members/{$long->id}")->inertiaProps('fee_months'))->toBe([]);
});

test('a column of a chart leads to entries with the same total, also after a reversal', function () {
    $this->actingAs($admin = superAdmin());
    $account = account('5000');
    postedEntry('income', $account, '700');
    postedEntry('expense', $account, '150');
    $service = app(Transactions::class);
    $service->requestReversal(postedEntry('income', $account, '90'), 'Wrong', $admin);
    $service->approveReversal(ReversalRequest::query()->sole(), User::factory()->create());
    $props = (object) $this->get('/dashboard')->inertiaProps();
    $totals = fn (array $filters): array => $this->get('/transactions?'.Arr::query($filters))->inertiaProps('totals');
    $month = Arr::last($props->money['months']);
    $year = Arr::last($props->money['years']);

    expect($totals(['from' => today()->startOfMonth()->toDateString(), 'to' => today()->toDateString()]))->toBe(Arr::only($month, ['income', 'expense']))
        ->and($totals(['from' => today()->startOfYear()->toDateString(), 'to' => today()->toDateString()]))->toBe(Arr::only($year, ['income', 'expense']))
        ->and($month['income'])->toBe('700.00');

    foreach (['income', 'expense'] as $side) {
        foreach ($props->money["{$side}_by"] as $line) {
            expect($totals(['category' => $line['id'], 'from' => today()->startOfYear()->toDateString(), 'to' => today()->toDateString()])[$side])->toBe($line['amount']);
        }
    }

    expect($props->fees['category'])->toBe(Category::query()->where('system_key', Category::MEMBERSHIP_FEE)->sole()->id)
        ->and($this->actingAs(userWith('fees.view'))->get('/dashboard')->inertiaProps('fees.category'))->toBeNull();
});

test('the panel for approval opens only for an approver, and nobody approves their own expense in it', function () {
    $writer = userWith('transactions.view', 'expenses.create', 'expenses.approve');
    $person = Beneficiary::create(['name' => 'Secret Person']);
    $expense = draftOf('expense', by: $writer, changes: ['beneficiary_id' => $person->id]);
    app(Transactions::class)->submit($expense, $writer);
    $url = "/transactions?stage=waiting&review={$expense->id}";

    // It is not sent with the list itself.
    $this->actingAs($writer)->get($url)->assertInertia(fn ($page) => $page->missing('review')->etc());
    expect(reviewOf($url, 'Transactions/Index')['may_approve'])->toBeFalse();
    $this->post("/expenses/{$expense->id}/approve");
    expect($expense->refresh()->approved_at)->toBeNull();

    $this->actingAs(userWith('transactions.view'));
    expect(reviewOf($url, 'Transactions/Index'))->toBeNull();

    $this->actingAs($approver = userWith('transactions.view', 'expenses.approve'));
    $review = reviewOf($url, 'Transactions/Index');
    expect($review['may_approve'])->toBeTrue()
        ->and($review['files'])->toBeNull()
        ->and(json_encode($review))->not->toContain('Secret Person');
    $this->from('/transactions?stage=waiting')->post("/expenses/{$expense->id}/approve")->assertRedirect('/transactions?stage=waiting');
    expect($expense->refresh()->approved_by)->toBe($approver->id);
});

test('who waits to become a member is shown to an approver, without the NID', function () {
    $member = Member::factory()->create(['status' => MemberStatus::Pending, 'nid_encrypted' => '1234567890', 'nid_hash' => Member::hashNid('1234567890')]);
    $url = "/members?status=pending&review={$member->id}";

    $this->actingAs(userWith('members.view'));
    expect(reviewOf($url, 'Members/Index'))->toBeNull();

    $this->actingAs(userWith('members.view', 'members.approve'));
    $review = reviewOf($url, 'Members/Index');
    expect($review['id'])->toBe($member->id)
        ->and($review['has_nid'])->toBeTrue()
        ->and(json_encode($review))->not->toContain('1234567890')->not->toContain($member->nid_hash);
});

test('the search finds each kind of record only for those who may open it', function () {
    $this->actingAs(superAdmin());
    $words = 'সন্ধান';
    $member = Member::factory()->create(['name_bn' => "{$words} মিয়া", 'member_no' => 987]);
    Committee::create(['name_bn' => "{$words} কমিটি", 'type' => 'executive', 'starts_on' => '2026-01-01', 'status' => 'draft']);
    Team::create(['name_bn' => "{$words} দল", 'size' => 5, 'formed_on' => '2026-01-01', 'status' => 'forming']);
    $account = account('5000', details: ['name_bn' => "{$words} হিসাব"]);
    activity(['name' => "{$words} কাজ"]);
    $person = Beneficiary::create(['name' => "{$words} গোপন"]);
    $entry = postedEntry('expense', $account, '100', ['beneficiary_id' => $person->id]);
    postedEntry('income', $account, '50', ['description' => $words]);
    $find = fn (string $search): array => $this->getJson('/search?'.Arr::query(['search' => $search]))->assertOk()->json();

    $kinds = ['members' => 'members.view', 'entries' => 'transactions.view', 'committees' => 'committees.view', 'teams' => 'teams.view', 'accounts' => 'accounts.view', 'activities' => 'activities.view', 'meetings' => 'meetings.view'];
    expect(array_keys($find($words)))->toEqualCanonicalizing(array_keys($kinds))
        ->and($find($words)['entries'])->toHaveCount(2);

    foreach ($kinds as $kind => $ability) {
        $this->actingAs(userWith($ability));
        expect(array_keys($find($words)))->toBe([$kind]);

        if ($kind !== 'meetings') {
            expect($find($words)[$kind])->toHaveCount(1);
        }
    }

    $this->actingAs(userWith());
    expect($find($words))->toBe([]);

    // Who was helped is neither found by name nor named.
    $this->actingAs(userWith('transactions.view'));
    expect($find('গোপন')['entries'])->toBe([])
        ->and(array_column($find($entry->documentCode())['entries'], 'id'))->toContain($entry->id)
        ->and(json_encode($find($entry->documentCode()), JSON_UNESCAPED_UNICODE))->not->toContain('গোপন');

    $this->actingAs(userWith('members.view'));
    expect($find('৯৮৭')['members'][0]['id'])->toBe($member->id)
        ->and($find('স'))->toBe([])
        ->and($find(''))->toBe([]);
});

test('the search leaves out a part that is switched off, for a Super Admin too', function () {
    activity(['name' => 'সন্ধান কাজ']);
    app(Settings::class)->put(Settings::PARTS, ['activities' => false, 'meetings' => false]);

    expect($this->actingAs(superAdmin())->getJson('/search?search=সন্ধান')->assertOk()->json())->not->toHaveKeys(['activities', 'meetings']);
});
