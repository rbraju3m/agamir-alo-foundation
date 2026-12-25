<?php

use App\Enums\MemberStatus;
use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\AuditLog;
use App\Models\Member;
use App\Models\Team;
use App\Models\Transaction;
use App\Services\Ledger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->travelTo('2026-12-25 12:00:00');
    $this->actingAs(superAdmin());
});

afterEach(fn () => expect(app(Ledger::class)->problems())->toBe([]));

function activityForm(array $changes = []): array
{
    return [
        'name' => 'স্বাস্থ্য ক্যাম্প', 'activity_type_id' => ActivityType::query()->firstOrFail()->id, 'starts_on' => '2026-12-20', 'ends_on' => null, 'location' => 'কুমিল্লা',
        'estimated_budget' => '৫,০০০', 'status' => 'ongoing', 'description' => '', 'notes' => '', 'teams' => [], 'responsible_teams' => [], ...$changes,
    ];
}

function teamOf(string $name, int $people = 0): Team
{
    $team = Team::create(['name_bn' => $name, 'size' => 5, 'status' => 'active', 'formed_on' => '2026-01-01']);

    foreach (Member::factory()->count($people)->create() as $member) {
        $team->places()->create(['member_id' => $member->id, 'role' => 'member', 'started_on' => '2026-01-01']);
    }

    return $team;
}

test('an activity is written with its teams, and changes are logged', function () {
    [$first, $second] = [teamOf('ক দল'), teamOf('খ দল')];
    $this->post('/activities', activityForm(['teams' => [$first->id], 'responsible_teams' => [$second->id]]))->assertSessionHasNoErrors();
    $activity = Activity::query()->sole();
    expect($activity->estimated_budget)->toBe('5000.00')->and($activity->teams()->wherePivot('is_responsible', true)->pluck('teams.id')->all())->toBe([$second->id]);

    $this->put("/activities/{$activity->id}", activityForm(['status' => 'completed', 'responsible_teams' => [$second->id]]))->assertSessionHasNoErrors();
    $log = AuditLog::query()->where('module', 'activities')->latest('id')->first();
    expect($log)->event->toBe('updated')->new_values->toMatchArray(['status' => 'completed', 'teams' => ['খ দল']]);
});

test('a future activity can only be planned', function () {
    $this->post('/activities', activityForm(['starts_on' => '2027-01-10']))->assertSessionHasErrors('status');
    $this->post('/activities', activityForm(['starts_on' => '2027-01-10', 'status' => 'planned']))->assertSessionHasNoErrors();
    $this->post('/activities', activityForm(['ends_on' => '2026-12-01']))->assertSessionHasErrors('ends_on');
});

test('a whole team is added at once, and whoever is there already stays', function () {
    $activity = activity();
    $team = teamOf('ক দল', 3);
    $one = $team->places()->first()->member_id;
    $this->post("/activities/{$activity->id}/members", ['member_id' => $one, 'duty' => 'তালিকা'])->assertSessionHasNoErrors();
    $this->post("/activities/{$activity->id}/members", ['member_id' => $one])->assertSessionHasErrors('member_id');
    $this->post("/activities/{$activity->id}/members", ['team_id' => $team->id, 'duty' => 'বিতরণ'])->assertSessionHasNoErrors();
    expect($activity->places()->count())->toBe(3)->and($activity->places()->where('member_id', $one)->sole()->duty)->toBe('তালিকা');
    $this->post("/activities/{$activity->id}/members", ['team_id' => $team->id])->assertSessionHasErrors('team_id');
});

test('a member who left can be added to a past activity only', function () {
    $gone = Member::factory()->status(MemberStatus::Resigned)->create();
    $this->post('/activities/'.activity()->id.'/members', ['member_id' => $gone->id])->assertSessionHasNoErrors();
    $today = activity(['name' => 'আজকের কাজ', 'starts_on' => '2026-12-25']);
    $this->post("/activities/{$today->id}/members", ['member_id' => $gone->id])->assertSessionHasErrors('member_id');
});

test('who took part is recorded, and they stay in the list', function () {
    $activity = activity();
    $this->post("/activities/{$activity->id}/members", ['team_id' => teamOf('ক দল', 2)->id]);
    [$came, $missed] = $activity->places()->get()->all();
    $this->put("/activities/{$activity->id}/participation", ['people' => [
        ['id' => $came->id, 'duty' => 'খাবার', 'participated' => true], ['id' => $missed->id, 'duty' => null, 'participated' => false],
    ]])->assertSessionHasNoErrors();
    expect($came->fresh())->participated->toBeTrue()->duty->toBe('খাবার')->and($missed->fresh()->participated)->toBeFalse();

    $this->delete("/activities/{$activity->id}/members/{$came->id}")->assertSessionHasErrors('person');
    $this->delete("/activities/{$activity->id}/members/{$missed->id}")->assertSessionHasNoErrors();
    $this->put("/activities/{$activity->id}/participation", ['people' => [['id' => $missed->id, 'duty' => null, 'participated' => true]]])->assertSessionHasErrors('people');
    $this->get("/members/{$came->member_id}")->assertInertia(fn ($page) => $page->where('activities.0.participated', true)->where('activities.0.duty', 'খাবার'));
});

test('expenses count towards the activity once they are posted, and going over the budget only warns', function () {
    $activity = activity(['estimated_budget' => '600']);
    $account = account('5000');
    postedEntry('expense', $account, '500', ['activity_id' => $activity->id]);
    draftOf('expense', $account, '900', changes: ['activity_id' => $activity->id]);
    $this->get("/activities/{$activity->id}")->assertInertia(fn ($page) => $page->where('activity.spent', '500.00')->where('activity.over_budget', false)->has('expenses', 2));

    $draft = Transaction::query()->latest('id')->first();
    $this->get("/transactions/{$draft->id}")->assertInertia(fn ($page) => $page->where('entry.over_budget', true)->where('draft.activity_id', $activity->id));
    $more = postedEntry('expense', $account, '200', ['activity_id' => $activity->id]);
    $this->get("/activities/{$activity->id}")->assertInertia(fn ($page) => $page->where('activity.spent', '700.00')->where('activity.over_budget', true));
    $this->get("/transactions?activity={$activity->id}")->assertInertia(fn ($page) => $page->has('entries.data', 3));
    expect($more->activity_id)->toBe($activity->id);
});

test('income has no activity', function () {
    $this->post('/income', entryForm('income', account(), changes: ['activity_id' => activity()->id]))->assertSessionHasNoErrors();
    expect(Transaction::query()->sole()->activity_id)->toBeNull();
});

test('an activity with expenses is cancelled, not deleted', function () {
    $activity = activity();
    draftOf('expense', changes: ['activity_id' => $activity->id]);
    $this->delete("/activities/{$activity->id}")->assertSessionHasErrors('activity');
    $other = activity(['name' => 'ভুল']);
    $this->delete("/activities/{$other->id}")->assertRedirect('/activities');
    expect(Activity::query()->pluck('id')->all())->toBe([$activity->id]);
});

test('papers are private, and go with the activity', function () {
    Storage::fake();
    $activity = activity();
    $this->post("/activities/{$activity->id}/attachments", ['files' => [UploadedFile::fake()->image('ছবি.png')]])->assertSessionHasNoErrors();
    $this->post("/activities/{$activity->id}/attachments", ['files' => [UploadedFile::fake()->create('page.html', 1, 'text/html')]])->assertSessionHasErrors();
    $file = $activity->attachments()->sole();
    $this->get("/activities/{$activity->id}/attachments/{$file->id}")->assertOk();
    $other = activity(['name' => 'অন্য']);
    $this->get("/activities/{$other->id}/attachments/{$file->id}")->assertNotFound();
    $this->delete("/activities/{$activity->id}")->assertSessionHasNoErrors();
    Storage::assertMissing($file->path);
});

test('expenses of an activity are hidden from those who may not see money', function () {
    postedEntry('expense', account('1000'), '500', ['activity_id' => activity()->id]);
    $this->actingAs(userWith('activities.view'))->get('/activities/'.activity()->id)->assertInertia(fn ($page) => $page->where('expenses', null));
});
