<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\Parts;
use App\Services\Settings;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Page;

/** As a new installation is: the other tests switch every part on. */
function partsAreOff(): void
{
    Setting::query()->where('key', Settings::PARTS)->delete();
    Cache::forget('settings');
}

test('a part that is off is closed and hidden, also for a Super Admin', function (string $who) {
    partsAreOff();
    $user = $who === 'super' ? superAdmin() : userWith('activities.view', 'activities.manage', 'meetings.view', 'reports.activities', 'members.view');
    $this->actingAs($user);

    foreach (['/activities', '/meetings', '/reports/activities'] as $address) {
        $this->get($address)->assertForbidden();
    }

    $this->get('/members')->assertOk();
    $this->get('/dashboard')->assertInertia(fn (Page $page) => $page->where('activities', null)->where('reminders', null)
        ->where('auth.can', fn ($can) => $can->contains('members.view') && $can->intersect(['activities.view', 'activities.manage', 'meetings.view', 'reports.activities'])->isEmpty())
        ->where('hidden', ['meetings.view', 'meetings.manage', 'activities.view', 'activities.manage', 'reports.activities']));
})->with(['super', 'role']);

test('switching a part on brings it back with everything in it', function () {
    $activity = activity();
    $viewer = userWith('activities.view');
    partsAreOff();
    $this->actingAs($viewer)->get("/activities/{$activity->id}")->assertForbidden();

    $this->actingAs(superAdmin())->put('/settings/parts', ['activities' => true, 'meetings' => false])->assertSessionHasNoErrors();
    expect(app(Parts::class)->all())->toBe(['activities' => true, 'meetings' => false]);
    $this->assertDatabaseHas('audit_logs', ['module' => 'settings', 'subject_label' => 'parts']);
    $this->get('/meetings')->assertForbidden();
    $this->actingAs($viewer)->get("/activities/{$activity->id}")->assertOk();
});

test('an expense keeps its activity when it is saved while activities are off', function () {
    $activity = activity();
    $account = account('1000');
    $admin = superAdmin();
    $entry = draftOf('expense', $account, by: $admin, changes: ['activity_id' => $activity->id]);
    partsAreOff();

    $this->actingAs($admin)->post("/expenses/{$entry->id}", entryForm('expense', $account, '700'))->assertSessionHasNoErrors();
    expect($entry->fresh())->amount->toBe('700.00')->activity_id->toBe($activity->id);
});

test('the first steps show what is left, and go away when all is done', function () {
    $admin = superAdmin();
    $steps = fn (): array => collect($this->actingAs($admin)->get('/dashboard')->inertiaProps('steps'))->pluck('is_done', 'name')->all();
    User::query()->whereKeyNot($admin->id)->update(['is_active' => false]);
    expect($steps())->toBe(['details' => false, 'accounts' => false, 'fees' => false, 'committee' => false, 'users' => false]);

    account();
    app(Settings::class)->put(Settings::ORGANIZATION, ['mobile' => '01712345678', 'address_bn' => 'ঢাকা']);
    expect($steps())->toBe(['details' => true, 'accounts' => true, 'fees' => false, 'committee' => false, 'users' => false]);

    $this->actingAs(userWith('members.view'))->get('/dashboard')->assertInertia(fn (Page $page) => $page->where('steps', null));
    $this->actingAs(userWith('accounts.manage'))->get('/dashboard')->assertInertia(fn (Page $page) => $page->where('steps', null));
});
