<?php

use App\Enums\CommitteeStatus;
use App\Enums\MemberStatus;
use App\Models\AdvisoryAssignment;
use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Models\Member;
use App\Models\Position;
use App\Services\Settings;

beforeEach(function () {
    $this->travelTo('2026-12-25 12:00:00');
    $this->actingAs(superAdmin());
});

function committee(string $start = '2026-01-01', ?string $end = '2027-12-31', string $type = 'executive'): Committee
{
    return Committee::create(['name_bn' => "কমিটি {$start}", 'type' => $type, 'starts_on' => $start, 'ends_on' => $end, 'status' => 'draft']);
}

function position(string $english): Position
{
    return Position::query()->where('name_en', $english)->sole();
}

/** @return array<string, mixed> */
function seat(Member $member, string $position, string $start = '2026-01-01', ?string $end = null): array
{
    return ['member_id' => $member->id, 'position_id' => position($position)->id, 'started_on' => $start, 'ended_on' => $end];
}

test('starting a new executive committee ends the old one and its places', function () {
    [$first, $second] = [committee(), committee('2026-12-01')];
    [$old, $new] = Member::factory()->count(2)->create();
    $this->post("/committees/{$first->id}/assign", seat($old, 'President'))->assertSessionHasNoErrors();
    $this->post("/committees/{$second->id}/start")->assertSessionHasErrors('committee'); // Nobody is in it.
    $this->post("/committees/{$second->id}/assign", seat($new, 'President', '2026-12-01'))->assertSessionHasNoErrors();
    $this->post("/committees/{$first->id}/start")->assertSessionHasNoErrors();
    $this->post("/committees/{$second->id}/start")->assertSessionHasNoErrors();

    expect($first->fresh())->status->toBe(CommitteeStatus::Ended)->ends_on->toDateString()->toBe('2026-12-01')
        ->and($first->places()->sole()->ended_on->toDateString())->toBe('2026-12-01')
        ->and($second->fresh()->status)->toBe(CommitteeStatus::Active)
        ->and($second->places()->sole()->ended_on)->toBeNull();
});

test('an earlier committee goes straight to the history and does not end the current one', function () {
    [$current, $earlier] = [committee(), committee('2022-01-01', '2023-12-31')];
    $member = Member::factory()->create();
    $gone = Member::factory()->status(MemberStatus::Resigned)->create();
    $this->post("/committees/{$current->id}/assign", seat($member, 'President'));
    $this->post("/committees/{$current->id}/start");
    $this->post("/committees/{$earlier->id}/assign", seat($gone, 'President', '2022-01-01'))->assertSessionHasNoErrors();
    $this->post("/committees/{$earlier->id}/start")->assertSessionHasNoErrors();

    expect($current->fresh()->status)->toBe(CommitteeStatus::Active)
        ->and($earlier->fresh()->status)->toBe(CommitteeStatus::Ended)
        ->and($earlier->places()->sole()->ended_on->toDateString())->toBe('2023-12-31');
});

test('an exclusive position has one holder at a time, and others can have several', function () {
    $committee = committee();
    $members = Member::factory()->count(4)->create();
    $this->post("/committees/{$committee->id}/assign", seat($members[0], 'President', '2026-01-01', '2026-06-01'))->assertSessionHasNoErrors();
    $this->post("/committees/{$committee->id}/assign", seat($members[1], 'President', '2026-05-01'))->assertSessionHasErrors('position_id');
    $this->post("/committees/{$committee->id}/assign", seat($members[1], 'President', '2026-06-01'))->assertSessionHasNoErrors();
    $this->post("/committees/{$committee->id}/assign", seat($members[2], 'Executive Member'))->assertSessionHasNoErrors();
    $this->post("/committees/{$committee->id}/assign", seat($members[3], 'Executive Member'))->assertSessionHasNoErrors();
});

test('one member holds one position in a committee, unless both can be combined', function () {
    $committee = committee();
    $member = Member::factory()->create();
    $this->post("/committees/{$committee->id}/assign", seat($member, 'Treasurer'))->assertSessionHasNoErrors();
    $this->post("/committees/{$committee->id}/assign", seat($member, 'Organizing Secretary'))->assertSessionHasErrors('member_id');
    position('Treasurer')->update(['can_combine' => true]);
    position('Organizing Secretary')->update(['can_combine' => true]);
    $this->post("/committees/{$committee->id}/assign", seat($member, 'Organizing Secretary'))->assertSessionHasNoErrors();
    $this->post("/committees/{$committee->id}/assign", seat($member, 'Organizing Secretary'))->assertSessionHasErrors('member_id');
});

test('only active members are assigned, within the dates of the committee', function () {
    $committee = committee();
    $member = Member::factory()->create();
    $this->post("/committees/{$committee->id}/assign", seat(Member::factory()->status(MemberStatus::Pending)->create(), 'President'))->assertSessionHasErrors('member_id');
    $this->post("/committees/{$committee->id}/assign", seat($member, 'President', '2025-12-31'))->assertSessionHasErrors('started_on');
    $this->post("/committees/{$committee->id}/assign", seat($member, 'President', '2028-01-01'))->assertSessionHasErrors('started_on');
    $this->post("/committees/{$committee->id}/assign", seat($member, 'President', '2026-02-01', '2026-01-15'))->assertSessionHasErrors('ended_on');
});

test('replacing a holder ends one place and opens the other', function () {
    $committee = committee();
    [$old, $new] = Member::factory()->count(2)->create();
    $this->post("/committees/{$committee->id}/assign", seat($old, 'Treasurer'));
    $this->post("/committees/{$committee->id}/start");
    $place = $committee->places()->sole();
    $this->post("/committees/{$committee->id}/places/{$place->id}/replace", ['member_id' => $old->id, 'ended_on' => '2026-10-01'])->assertSessionHasErrors('member_id');
    expect($place->fresh()->ended_on)->toBeNull();

    $this->post("/committees/{$committee->id}/places/{$place->id}/replace", ['member_id' => $new->id, 'ended_on' => '2026-10-01', 'reason' => 'কারণ'])->assertSessionHasNoErrors();
    expect($place->fresh())->ended_on->toDateString()->toBe('2026-10-01')->end_reason->toBe('কারণ')
        ->and($committee->places()->open()->sole())->member_id->toBe($new->id)->started_on->toDateString()->toBe('2026-10-01');
});

test('a draft can be changed and deleted, and history cannot', function () {
    $committee = committee();
    $member = Member::factory()->create();
    $this->post("/committees/{$committee->id}/assign", seat($member, 'Treasurer', '2026-03-01'));
    $details = ['name_bn' => 'নতুন নাম', 'type' => 'executive', 'starts_on' => '2026-04-01', 'ends_on' => '2027-12-31'];
    $this->put("/committees/{$committee->id}", $details)->assertSessionHasErrors('starts_on');
    $this->put("/committees/{$committee->id}", [...$details, 'starts_on' => '2026-02-01'])->assertSessionHasNoErrors();
    $this->post("/committees/{$committee->id}/start")->assertSessionHasNoErrors();
    $this->delete("/committees/{$committee->id}")->assertSessionHasErrors('committee');
    $this->delete("/committees/{$committee->id}/places/{$committee->places()->sole()->id}")->assertSessionHasErrors('committee');
    $this->post("/committees/{$committee->id}/end", ['ended_on' => '2026-12-20'])->assertSessionHasNoErrors();
    $this->put("/committees/{$committee->id}", [...$details, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-20'])->assertSessionHasErrors('starts_on');

    $draft = committee('2026-12-20');
    $this->delete("/committees/{$draft->id}")->assertSessionHasNoErrors();
    expect(Committee::query()->count())->toBe(1);
});

test('a place is only reached through its own committee', function () {
    [$first, $second] = [committee(), committee('2026-02-01')];
    $this->post("/committees/{$first->id}/assign", seat(Member::factory()->create(), 'Treasurer'));
    $place = CommitteeMember::query()->sole();
    $this->post("/committees/{$second->id}/places/{$place->id}/end", ['ended_on' => '2026-12-20'])->assertNotFound();
});

test('someone who resigns or dies loses every place on that day', function () {
    $member = Member::factory()->create();
    $committee = committee();
    $this->post("/committees/{$committee->id}/assign", seat($member, 'Treasurer'));
    $this->post('/advisors', ['member_id' => $member->id, 'designation' => 'উপদেষ্টা', 'started_on' => '2026-01-01'])->assertSessionHasNoErrors();
    $this->post("/members/{$member->id}/status", ['status' => 'inactive', 'effective_on' => '2026-11-01'])->assertSessionHasNoErrors();
    expect(CommitteeMember::query()->open()->count())->toBe(1);

    $this->post("/members/{$member->id}/status", ['status' => 'resigned', 'effective_on' => '2026-12-10', 'reason' => 'ব্যক্তিগত'])->assertSessionHasNoErrors();
    expect(CommitteeMember::query()->sole()->ended_on->toDateString())->toBe('2026-12-10')
        ->and(AdvisoryAssignment::query()->sole()->ended_on->toDateString())->toBe('2026-12-10');
});

test('several advisors serve at once, but not twice with the same designation', function () {
    [$first, $second] = Member::factory()->count(2)->create();
    $input = ['member_id' => $first->id, 'designation' => 'প্রধান উপদেষ্টা', 'started_on' => '2026-01-01'];
    $this->post('/advisors', $input)->assertSessionHasNoErrors();
    $this->post('/advisors', $input)->assertSessionHasErrors('designation');
    $this->post('/advisors', [...$input, 'member_id' => $second->id])->assertSessionHasNoErrors();
    $advisor = $first->advisoryAssignments()->sole();
    $this->post("/advisors/{$advisor->id}/end", ['ended_on' => '2026-06-01'])->assertSessionHasNoErrors();
    $this->post("/advisors/{$advisor->id}/end", ['ended_on' => '2026-06-01'])->assertSessionHasErrors('ended_on');
    $this->post('/advisors', [...$input, 'started_on' => '2026-06-01'])->assertSessionHasNoErrors();
    expect(AdvisoryAssignment::query()->count())->toBe(3);
});

test('types and positions in use are kept', function () {
    $committee = committee();
    $member = Member::factory()->create();
    $this->post("/committees/{$committee->id}/assign", seat($member, 'Treasurer'));
    $this->delete('/setup/positions/'.position('Treasurer')->id)->assertSessionHasErrors('item');
    $this->delete('/setup/positions/'.position('President')->id)->assertSessionHasNoErrors();
    $this->delete("/setup/member-types/{$member->member_type_id}")->assertSessionHasErrors('item');

    $values = ['name_bn' => 'কার্যনির্বাহী সদস্য', 'sort_order' => 5, 'is_active' => true, 'is_exclusive' => true, 'can_combine' => false];
    foreach (Member::factory()->count(2)->create() as $other) {
        $this->post("/committees/{$committee->id}/assign", seat($other, 'Executive Member'));
    }
    $this->put('/setup/positions/'.position('Executive Member')->id, $values)->assertSessionHasErrors('is_exclusive');
    $this->put('/setup/teams', ['default_size' => 7, 'allow_several' => false])->assertSessionHasNoErrors();
    expect(app(Settings::class)->get(Settings::TEAMS))->toBe(['default_size' => 7, 'allow_several' => false]);
});

test('a position is corrected in a draft, but not after the start', function () {
    $committee = committee();
    [$one, $two] = Member::factory()->count(2)->create();
    $this->post("/committees/{$committee->id}/assign", seat($one, 'President'))->assertSessionHasNoErrors();
    $this->post("/committees/{$committee->id}/assign", seat($two, 'Executive Member'))->assertSessionHasNoErrors();
    $place = $committee->places()->where('member_id', $two->id)->sole();
    $change = fn (string $position) => $this->put("/committees/{$committee->id}/places/{$place->id}", ['position_id' => position($position)->id]);

    $change('President')->assertSessionHasErrors(); // Only one person can hold it.
    expect($place->fresh()->position->name_en)->toBe('Executive Member');

    $change('General Secretary')->assertSessionHasNoErrors();
    expect($place->fresh()->position->name_en)->toBe('General Secretary');
    $this->assertDatabaseHas('audit_logs', ['module' => 'committees', 'event' => 'position_changed']);

    $this->post("/committees/{$committee->id}/start")->assertSessionHasNoErrors();
    $change('Executive Member')->assertSessionHasErrors('position_id');
    expect($place->fresh()->position->name_en)->toBe('General Secretary');
});

test('the duty of a position is shown on the committee page', function () {
    $committee = committee();
    $this->post("/committees/{$committee->id}/assign", seat(Member::factory()->create(), 'President'))->assertSessionHasNoErrors();
    $values = ['name_bn' => 'সভাপতি', 'name_en' => 'President', 'sort_order' => 1, 'is_active' => true, 'is_exclusive' => true, 'can_combine' => false];
    $save = fn (string $duty) => $this->put('/setup/positions/'.position('President')->id, [...$values, 'duty' => $duty]);

    $save(str_repeat('ক', 501))->assertSessionHasErrors('duty');
    $save('পুরো সংগঠন পরিচালনা')->assertSessionHasNoErrors();
    $this->get("/committees/{$committee->id}")->assertInertia(fn ($page) => $page->where('places.0.position.duty', 'পুরো সংগঠন পরিচালনা'));

    $save('')->assertSessionHasNoErrors();
    expect(position('President')->duty)->toBeNull();
});
