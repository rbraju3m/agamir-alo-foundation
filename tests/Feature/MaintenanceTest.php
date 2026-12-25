<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Maintenance;

test('maintenance signs out everyone but Super Admins, until it is turned off', function () {
    $clerk = userWith('members.view');
    $this->actingAs($admin = superAdmin())->put('/maintenance', ['message' => 'নতুন সংস্করণ বসছে', 'until_date' => today()->toDateString(), 'until_time' => '18:30'])->assertSessionHasNoErrors();
    $this->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->where('maintenance', ['message' => 'নতুন সংস্করণ বসছে', 'until' => today()->toDateString().' 18:30']));

    $this->actingAs($clerk->fresh())->get('/members')->assertRedirect('/login');
    $this->assertGuest();
    $this->get('/login')->assertOk()->assertInertia(fn ($page) => $page->where('maintenance.message', 'নতুন সংস্করণ বসছে'));
    $this->post('/login', ['login' => $clerk->email, 'password' => 'password1'])->assertSessionHasErrors('login');
    $this->assertGuest();
    $this->post('/login', ['login' => $admin->email, 'password' => 'password1'])->assertRedirect('/dashboard');

    $this->delete('/maintenance')->assertSessionHasNoErrors();
    $this->actingAs($clerk->fresh())->get('/members')->assertOk();
    expect(AuditLog::query()->where('module', 'settings')->pluck('subject_label')->unique()->all())->toBe(['maintenance']);
});

test('a wrong password does not tell that there is maintenance', function () {
    app(Maintenance::class)->start(null, null);
    $user = User::factory()->create();
    $this->post('/login', ['login' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors(['login' => __('auth.failed')]);
});

test('only a Super Admin turns it on, and the time needs a day', function () {
    $this->actingAs(userWith('settings.manage', 'users.manage'))->put('/maintenance', [])->assertForbidden();
    $this->delete('/maintenance')->assertForbidden();
    $this->actingAs(superAdmin())->put('/maintenance', ['until_time' => '10:00'])->assertSessionHasErrors('until_date');
    $this->put('/maintenance', ['until_date' => today()->subDay()->toDateString()])->assertSessionHasErrors('until_date');
    expect(app(Maintenance::class)->current())->toBeNull();
});

test('it can be ended on the command line', function () {
    app(Maintenance::class)->start(null, null);
    $this->artisan('maintenance:off')->assertSuccessful();
    expect(app(Maintenance::class)->current())->toBeNull();
});
