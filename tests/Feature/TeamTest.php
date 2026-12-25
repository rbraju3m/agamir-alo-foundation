<?php

use App\Enums\TeamRole;
use App\Enums\TeamStatus;
use App\Models\Member;
use App\Models\Team;
use App\Services\Settings;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    $this->travelTo('2026-12-25 12:00:00');
    $this->actingAs(superAdmin());
});

function team(int $size = 3): Team
{
    return Team::create(['name_bn' => 'দল '.Team::query()->count(), 'size' => $size, 'formed_on' => '2026-01-01', 'status' => 'forming']);
}

function joinTeam(Team $team, Member $member, string $role = 'member', string $on = '2026-02-01'): TestResponse
{
    return test()->post("/teams/{$team->id}/assign", ['member_id' => $member->id, 'role' => $role, 'started_on' => $on]);
}

test('a team becomes active only with one leader', function () {
    $team = team();
    [$leader, $other] = Member::factory()->count(2)->create();
    joinTeam($team, $other)->assertSessionHasNoErrors();
    $this->post("/teams/{$team->id}/activate")->assertSessionHasErrors('team');
    joinTeam($team, $leader, 'leader')->assertSessionHasNoErrors();
    joinTeam($team, Member::factory()->create(), 'leader')->assertSessionHasErrors('role');
    $this->post("/teams/{$team->id}/activate")->assertSessionHasNoErrors();
    expect($team->fresh()->status)->toBe(TeamStatus::Active);
});

test('a team is not larger than its size, and nobody is in it twice', function () {
    $team = team(2);
    [$first, $second, $third] = Member::factory()->count(3)->create();
    joinTeam($team, $first)->assertSessionHasNoErrors();
    joinTeam($team, $first)->assertSessionHasErrors('member_id');
    joinTeam($team, $second)->assertSessionHasNoErrors();
    joinTeam($team, $third)->assertSessionHasErrors('member_id');
    $details = ['name_bn' => $team->name_bn, 'formed_on' => '2026-01-01'];
    $this->put("/teams/{$team->id}", [...$details, 'size' => 1])->assertSessionHasErrors('size');
    $this->put("/teams/{$team->id}", [...$details, 'size' => 3])->assertSessionHasNoErrors();
    joinTeam($team, $third)->assertSessionHasNoErrors();
});

test('a member may be in several teams unless the settings forbid it', function () {
    $member = Member::factory()->create();
    joinTeam(team(), $member)->assertSessionHasNoErrors();
    joinTeam(team(), $member)->assertSessionHasNoErrors();
    app(Settings::class)->put(Settings::TEAMS, ['allow_several' => false]);
    joinTeam(team(), $member)->assertSessionHasErrors('member_id');
});

test('changing the leader keeps both roles in the history, even in a full team', function (bool $stays) {
    $team = team(2);
    [$old, $new] = Member::factory()->count(2)->create();
    joinTeam($team, $old, 'leader');
    joinTeam($team, $new);
    $this->post("/teams/{$team->id}/activate");
    $place = $team->places()->where('role', TeamRole::Leader)->sole();
    $this->post("/teams/{$team->id}/places/{$place->id}/end", ['ended_on' => '2026-06-01'])->assertSessionHasErrors('ended_on');
    $this->post("/teams/{$team->id}/leader", ['member_id' => $new->id, 'started_on' => '2026-06-01', 'old_stays' => $stays])->assertSessionHasNoErrors();

    $open = $team->places()->open()->get();
    expect($open->where('role', TeamRole::Leader)->sole()->member_id)->toBe($new->id)
        ->and($open)->toHaveCount($stays ? 2 : 1)
        ->and($team->places()->count())->toBe($stays ? 4 : 3)
        ->and($team->fresh()->status)->toBe(TeamStatus::Active);
})->with([true, false]);

test('a team whose leader is not active any more returns to forming', function () {
    $team = team();
    $leader = Member::factory()->create();
    joinTeam($team, $leader, 'leader');
    $this->post("/teams/{$team->id}/activate");
    $this->post("/members/{$leader->id}/status", ['status' => 'inactive', 'effective_on' => '2026-12-01'])->assertSessionHasNoErrors();

    expect($team->fresh()->status)->toBe(TeamStatus::Forming);
    $this->get('/teams')->assertInertia(fn (Page $page) => $page->where('teams.0.without_leader', true)->where('teams.0.incomplete', true));
    $this->get('/dashboard')->assertInertia(fn (Page $page) => $page->where('teams.without_leader', 1));
    $this->post("/teams/{$team->id}/activate")->assertSessionHasErrors('team');
});

test('deactivating a team ends its places and keeps them', function () {
    $team = team();
    $member = Member::factory()->create();
    joinTeam($team, $member, 'leader');
    $this->post("/teams/{$team->id}/deactivate", ['ended_on' => '2026-01-15'])->assertSessionHasErrors('ended_on');
    $this->post("/teams/{$team->id}/deactivate", ['ended_on' => '2026-12-01'])->assertSessionHasNoErrors();
    expect($team->fresh()->status)->toBe(TeamStatus::Inactive)->and($team->places()->sole()->ended_on->toDateString())->toBe('2026-12-01');
    joinTeam($team, $member)->assertSessionHasErrors('member_id');
    $this->post("/teams/{$team->id}/reopen")->assertSessionHasNoErrors();
    joinTeam($team, $member, 'member', '2026-12-10')->assertSessionHasNoErrors();
});
