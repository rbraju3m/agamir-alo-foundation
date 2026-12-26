<?php

use App\Enums\BuiltInRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Maintenance;
use App\Services\Owner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

function owner(): User
{
    return User::query()->where('email', config('foundation.owner_email'))->sole();
}

test('the account of the owner exists as soon as the sign-in page opens', function () {
    DB::table('users')->delete();
    $before = AuditLog::query()->where('event', 'roles_changed')->count();
    $this->get('/login')->assertOk();

    expect(owner())->is_active->toBeTrue()->and(owner()->hasRole(BuiltInRole::SuperAdmin->value))->toBeTrue();
    $this->get('/login');
    expect(User::query()->count())->toBe(1)->and(AuditLog::query()->where('event', 'roles_changed')->count())->toBe($before + 1);
});

test('an account that was switched off in the database comes back', function () {
    DB::table('users')->where('id', owner()->id)->update(['is_active' => false]);
    $this->get('/login');
    expect(owner()->is_active)->toBeTrue();
});

test('the owner opens everything, also without a role and during maintenance', function () {
    owner()->syncRoles([]);
    app(Maintenance::class)->start(null, null);
    $this->actingAs(owner());

    foreach (['/users', '/roles', '/audit-log', '/transactions', '/reports/finance', '/settings'] as $page) {
        $this->get($page)->assertOk();
    }
});

test('nobody else can change, switch off or give a password to the owner', function () {
    $owner = owner();
    $form = ['name' => 'Someone', 'email' => $owner->email, 'mobile' => '', 'member_id' => null, 'password' => 'Password-123', 'roles' => []];
    $this->actingAs(superAdmin());
    $this->put("/users/{$owner->id}", $form)->assertForbidden();
    $this->post("/users/{$owner->id}/deactivate")->assertForbidden();
    expect(owner()->only('name', 'password'))->toBe($owner->only('name', 'password'));

    // The last guard, for code that forgets to ask.
    expect(fn () => $owner->fresh()->update(['is_active' => false]))->toThrow(LogicException::class)
        ->and(fn () => $owner->fresh()->update(['email' => 'other@example.com']))->toThrow(LogicException::class)
        ->and(fn () => $owner->fresh()->delete())->toThrow(LogicException::class);
});

test('the owner changes their own name but not the email', function () {
    $owner = owner();
    $role = roleId(BuiltInRole::SuperAdmin);
    $form = ['name' => 'New Name', 'email' => 'other@example.com', 'mobile' => '', 'member_id' => null, 'password' => '', 'roles' => [$role]];
    $this->actingAs($owner)->put("/users/{$owner->id}", $form)->assertSessionHasErrors('email');
    $this->put("/users/{$owner->id}", [...$form, 'email' => $owner->email])->assertSessionHasNoErrors();
    expect(owner()->name)->toBe('New Name');
});

test('the owner sets the password on the command line, which ends other sessions', function () {
    DB::table('sessions')->insert(['id' => 'phone', 'user_id' => owner()->id, 'payload' => '', 'last_activity' => time()]);
    $this->artisan('owner:password')
        ->expectsQuestion('New password for '.owner()->email, 'Made-up-12345')
        ->expectsQuestion('Password again', 'Made-up-12345')
        ->assertSuccessful();

    expect(DB::table('sessions')->where('user_id', owner()->id)->count())->toBe(0);
    $this->post('/login', ['login' => owner()->email, 'password' => 'Made-up-12345'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs(Owner::ensure());
});

test('where nothing can be typed, the owner gets a temporary password that must be changed', function () {
    expect(Artisan::call('owner:password', ['--temporary' => true, '--no-interaction' => true]))->toBe(0);
    preg_match('/Temporary password: (\S+)/', Artisan::output(), $found);

    $this->post('/login', ['login' => owner()->email, 'password' => $found[1]]);
    $this->assertAuthenticatedAs(Owner::ensure());
    $this->get('/members')->assertRedirect('/account');

    $this->put('/account/password', ['current_password' => $found[1], 'password' => 'Made-up-12345', 'password_confirmation' => 'Made-up-12345'])->assertSessionHasNoErrors();
    $this->get('/members')->assertOk();
});

test('secrets of a user never reach a page', function () {
    expect(owner()->toArray())->not->toHaveKeys(['password', 'remember_token']);
});
