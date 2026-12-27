<?php

use App\Enums\BuiltInRole;
use App\Models\AuditLog;
use App\Models\Member;
use App\Models\Role;
use App\Models\User;
use App\Services\Access;
use App\Services\Owner;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** @param  array<string, mixed>  $changes */
function userInput(array $changes = []): array
{
    return ['name' => 'Karim Uddin', 'email' => 'karim@example.com', 'mobile' => '01812345678', 'password' => 'temporary1', 'roles' => [], ...$changes];
}

test('a user is added with a role and a temporary password', function () {
    $this->actingAs(superAdmin())->post('/users', userInput(['mobile' => '+৮৮০১৮১২৩৪৫৬৭৮', 'roles' => [roleId(BuiltInRole::Accountant)]]))
        ->assertSessionHasNoErrors();

    $user = User::query()->where('email', 'karim@example.com')->sole();
    expect($user->mobile)->toBe('01812345678')
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->hasRole('Accountant'))->toBeTrue()
        ->and(AuditLog::query()->where('module', 'users')->where('subject_id', $user->id)->pluck('event')->all())->toBe(['created', 'roles_changed']);
});

test('a user needs an email or a mobile number that nobody else has', function () {
    User::factory()->create(['email' => 'taken@example.com', 'mobile' => '01900000000']);
    $this->actingAs(superAdmin());

    $this->post('/users', userInput(['email' => '', 'mobile' => '']))->assertSessionHasErrors(['email', 'mobile']);
    $this->post('/users', userInput(['email' => 'TAKEN@example.com']))->assertSessionHasErrors('email');
    $this->post('/users', userInput(['mobile' => '01900000000']))->assertSessionHasErrors('mobile');
    $this->post('/users', userInput(['mobile' => '12345']))->assertSessionHasErrors('mobile');
    $this->post('/users', userInput(['email' => '']))->assertSessionHasNoErrors();
});

test('a refused role leaves no half-saved user behind', function () {
    $this->actingAs(userWith('users.view', 'users.manage'))
        ->post('/users', userInput(['roles' => [roleId(BuiltInRole::SuperAdmin)]]))->assertSessionHasErrors('roles');

    expect(User::query()->where('email', 'karim@example.com')->exists())->toBeFalse();
});

test('nobody gives or removes a role with more access than their own', function () {
    $manager = userWith('users.view', 'users.manage');
    $strong = Role::create(['name' => 'Strong', 'guard_name' => 'web'])->givePermissionTo('audit.view');
    $user = User::factory()->create();

    $this->actingAs($manager)->put("/users/{$user->id}", userInput(['password' => '', 'roles' => [$strong->id]]))->assertSessionHasErrors('roles');
    expect($user->fresh()->roles)->toBeEmpty();

    $user->assignRole($strong);
    $this->put("/users/{$user->id}", userInput(['password' => '', 'roles' => []]))->assertForbidden();
    $this->post("/users/{$user->id}/deactivate")->assertForbidden();
    expect($user->fresh()->is_active)->toBeTrue();
});

test('only a Super Admin manages a Super Admin', function () {
    $owner = superAdmin();

    $this->actingAs(userWith('users.view', 'users.manage', 'roles.manage', 'settings.manage', 'audit.view'))
        ->put("/users/{$owner->id}", userInput(['roles' => [roleId(BuiltInRole::SuperAdmin)]]))->assertForbidden();
});

test('nobody changes their own roles, password or activity on the users page', function () {
    $user = superAdmin();
    $this->actingAs($user);

    $this->put("/users/{$user->id}", userInput(['password' => '', 'roles' => []]))->assertSessionHasErrors('roles');
    $this->put("/users/{$user->id}", userInput(['roles' => [roleId(BuiltInRole::SuperAdmin)]]))->assertSessionHasErrors('password');
    $this->post("/users/{$user->id}/deactivate")->assertSessionHasErrors('user');

    expect($user->fresh())->is_active->toBeTrue()->and($user->fresh()->isSuperAdmin())->toBeTrue();
});

test('the last active Super Admin stays', function () {
    [$first, $second] = [superAdmin(), superAdmin()];
    Owner::ensure()->syncRoles([]); // The owner of the software does not count here.
    $access = app(Access::class);

    // As when both remove each other at the same moment: the second one to finish is refused.
    $access->deactivate($first, $second);
    expect(fn () => $access->deactivate($second, $first))->toThrow(ValidationException::class)
        ->and(fn () => $access->syncRoles($second, $first, []))->toThrow(ValidationException::class)
        ->and($first->fresh()->is_active)->toBeTrue();
});

test('deactivating ends every session, and activating lets the user back in', function () {
    $user = User::factory()->create(['remember_token' => 'remembered']);
    DB::table('sessions')->insert(['id' => 'phone', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $this->actingAs(superAdmin());

    $this->post("/users/{$user->id}/deactivate")->assertSessionHasNoErrors();
    expect($user->fresh())->is_active->toBeFalse()->remember_token->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);

    $this->post("/users/{$user->id}/activate");
    expect($user->fresh()->is_active)->toBeTrue();
});

test('a new temporary password signs the user out', function () {
    $user = User::factory()->create();
    DB::table('sessions')->insert(['id' => 'phone', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    $this->actingAs(superAdmin())->put("/users/{$user->id}", userInput())->assertSessionHasNoErrors();
    expect($user->fresh()->must_change_password)->toBeTrue()->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
});

test('the list is searched and filtered', function () {
    User::factory()->create(['name' => 'Salma Begum', 'mobile' => '01511111111']);
    User::factory()->inactive()->create(['name' => 'Old Clerk']);
    $this->actingAs(superAdmin(['name' => 'Owner']));

    $names = fn (string $query) => collect($this->get("/users?{$query}")->inertiaProps('users.data'))->pluck('name')->all();
    expect($names('search=salma'))->toBe(['Salma Begum'])
        ->and($names('search='.urlencode('০১৫১১')))->toBe(['Salma Begum'])
        ->and($names('status=inactive'))->toBe(['Old Clerk'])
        ->and($names(''))->toHaveCount(4);
});

test('nobody else can become a Super Admin, and the role can be taken from someone who has it', function () {
    $user = User::factory()->create();
    $other = superAdmin();
    $this->actingAs(Owner::ensure());

    $this->post('/users', userInput(['roles' => [roleId(BuiltInRole::SuperAdmin)]]))->assertSessionHasErrors('roles');
    $this->put("/users/{$user->id}", userInput(['password' => '', 'roles' => [roleId(BuiltInRole::SuperAdmin)]]))->assertSessionHasErrors('roles');
    expect($user->fresh()->isSuperAdmin())->toBeFalse()
        ->and(collect($this->get('/users')->inertiaProps('roles'))->firstWhere('is_super_admin', true)['may_give'])->toBeFalse();

    $this->put("/users/{$other->id}", userInput(['password' => '', 'roles' => [roleId(BuiltInRole::Approver)]]))->assertSessionHasNoErrors();
    expect($other->fresh())->isSuperAdmin()->toBeFalse()->hasRole('Approver')->toBeTrue();
});

test('a member becomes a user with a role, and gets exactly the access of that role', function () {
    $member = Member::factory()->create(['mobile' => '01812345678', 'email' => 'karim@example.com']);
    $role = Role::create(['name' => 'Fee taker', 'name_bn' => 'চাঁদা গ্রহণকারী', 'guard_name' => 'web'])->givePermissionTo('fees.view', 'fees.collect');
    $this->actingAs(superAdmin());

    expect($this->get("/members/{$member->id}")->inertiaProps('login.user'))->toBeNull();
    $this->post('/users', userInput(['member_id' => $member->id, 'roles' => [$role->id]]))->assertSessionHasNoErrors();

    $login = $this->get("/members/{$member->id}")->inertiaProps('login');
    expect($login['user']['roles'][0]['name'])->toBe('Fee taker')
        ->and(collect($login['roles'])->firstWhere('id', $role->id)['abilities'])->toEqualCanonicalizing(['fees.view', 'fees.collect']);

    // One member has one account.
    $this->post('/users', userInput(['email' => 'second@example.com', 'mobile' => '', 'member_id' => $member->id]))->assertSessionHasErrors('member_id');

    $user = User::query()->where('member_id', $member->id)->sole();
    $user->update(['must_change_password' => false]);
    $this->actingAs($user)->get('/fees')->assertOk();
    $this->get('/transactions')->assertForbidden();
    $this->get('/users')->assertForbidden();
});

test('the login account and contact of a member are sent only to those who may see or add users', function () {
    $member = Member::factory()->create(['mobile' => '01812345678']);

    $this->actingAs(userWith('members.view'));
    expect($this->get("/members/{$member->id}")->inertiaProps('login'))->toBeNull()
        ->and($this->getJson('/members/choices?contact=1')->json('0'))->not->toHaveKey('mobile');

    $this->actingAs(userWith('members.view', 'users.view'));
    expect($this->get("/members/{$member->id}")->inertiaProps('login'))->toBe(['user' => null, 'roles' => []])
        ->and($this->get('/users')->inertiaProps('roles'))->toBe([]);

    $this->actingAs(userWith('users.manage'));
    expect($this->getJson('/members/choices?contact=1')->json('0.mobile'))->toBe('01812345678');
});
