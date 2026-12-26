<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Settings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

test('guests are sent to the sign-in page', function () {
    $this->get('/dashboard')->assertRedirect('/login');
    $this->get('/login')->assertOk()->assertInertia(fn ($page) => $page->component('Auth/Login'));
});

test('people who cannot sign in see whom to call, and no other detail of the foundation', function () {
    foreach (['/login' => 'Auth/Login', '/forgot-password' => 'Auth/ForgotPassword'] as $url => $name) {
        app(Settings::class)->put(Settings::ORGANIZATION, ['mobile' => null, 'email' => 'office@example.org', 'registration_no' => 'S-12345', 'address_bn' => 'ঢাকা']);
        $this->get($url)->assertInertia(fn ($page) => $page->component($name)->where('phone', null));

        app(Settings::class)->put(Settings::ORGANIZATION, ['mobile' => '01712345678']);
        $this->get($url)->assertInertia(fn ($page) => $page->where('phone', '01712345678'))
            ->assertDontSee('office@example.org')->assertDontSee('S-12345')->assertDontSee('ঢাকা');
    }
});

test('a user signs in with an email address or a mobile number', function (string $typed) {
    $user = User::factory()->create(['email' => 'rahima@example.com', 'mobile' => '01712345678']);

    $this->post('/login', ['login' => $typed, 'password' => 'password1'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
    expect(AuditLog::query()->where('event', 'signed_in')->sole()->user_id)->toBe($user->id);
})->with(['rahima@example.com', ' Rahima@Example.com ', '01712345678', '+880 1712-345678', '০১৭১২৩৪৫৬৭৮']);

test('a wrong password is refused and logged without what was typed', function () {
    $user = User::factory()->create();

    $this->post('/login', ['login' => $user->email, 'password' => 'secret-typed'])->assertSessionHasErrors('login');
    $this->assertGuest();

    $log = AuditLog::query()->where('event', 'sign_in_failed')->sole();
    expect($log->subject_id)->toBe($user->id)->and($log->user_id)->toBeNull()
        ->and($log->toJson())->not->toContain('secret-typed');
});

test('an account without an email or mobile is not matched by an empty sign-in', function () {
    User::factory()->create(['mobile' => null]);

    $this->post('/login', ['login' => '-', 'password' => 'password1'])->assertSessionHasErrors('login');
    $this->assertGuest();
});

test('too many tries are stopped', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $try) {
        $this->post('/login', ['login' => $user->email, 'password' => 'wrong']);
    }

    $this->post('/login', ['login' => $user->email, 'password' => 'password1'])->assertTooManyRequests();
    $this->assertGuest();
});

test('a deactivated user cannot sign in', function () {
    $user = User::factory()->inactive()->create();

    $this->post('/login', ['login' => $user->email, 'password' => 'password1'])
        ->assertSessionHasErrors(['login' => 'Your account has been deactivated.']);
    $this->assertGuest();
});

test('a user who is deactivated while signed in is signed out at the next click', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/dashboard')->assertOk();

    User::query()->whereKey($user->id)->update(['is_active' => false]);
    $this->app['auth']->forgetGuards();

    $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
});

test('nobody can register', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'password1'])->assertStatus(405);
});

test('a forgotten password is reset by email', function () {
    Notification::fake();
    $user = User::factory()->create(['must_change_password' => true]);

    $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
    Notification::assertSentTo($user, ResetPassword::class);

    $this->post('/reset-password', [
        'email' => $user->email, 'token' => Password::createToken($user),
        'password' => 'new-password2', 'password_confirmation' => 'new-password2',
    ])->assertRedirect('/login');

    $this->post('/login', ['login' => $user->email, 'password' => 'new-password2'])->assertRedirect('/dashboard');
    expect($user->fresh()->must_change_password)->toBeFalse();
});
