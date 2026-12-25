<?php

use App\Enums\BuiltInRole;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;

test('a role is added, changed and logged', function () {
    $this->actingAs(superAdmin());
    $this->post('/roles', ['name' => 'Auditor', 'name_bn' => 'নিরীক্ষক', 'abilities' => ['audit.view']])->assertSessionHasNoErrors();

    $role = Role::findByName('Auditor');
    $user = User::factory()->create()->assignRole($role);
    expect($user->can('audit.view'))->toBeTrue();

    $this->put("/roles/{$role->id}", ['name' => 'Auditor', 'name_bn' => 'নিরীক্ষক', 'abilities' => ['users.view']])->assertSessionHasNoErrors();
    expect($user->fresh()->can('audit.view'))->toBeFalse()->and($user->fresh()->can('users.view'))->toBeTrue();

    $log = AuditLog::query()->where('event', 'permissions_changed')->latest('id')->first();
    expect($log->old_values)->toBe(['permissions' => ['audit.view']])->and($log->new_values)->toBe(['permissions' => ['users.view']]);
});

test('nobody gives a role access that they do not have', function () {
    $this->actingAs(userWith('roles.manage'))
        ->post('/roles', ['name' => 'Sly', 'name_bn' => 'চালাক', 'abilities' => ['settings.manage']])->assertSessionHasErrors('abilities');

    expect(Role::query()->where('name', 'Sly')->exists())->toBeFalse();
});

test('the Super Admin role, one\'s own role and stronger roles cannot be changed', function () {
    $input = ['name' => 'X', 'name_bn' => 'X', 'abilities' => []];
    $manager = userWith('roles.manage');
    $strong = Role::create(['name' => 'Strong', 'guard_name' => 'web'])->givePermissionTo('audit.view');

    $this->actingAs($manager)->put("/roles/{$manager->roles->first()->id}", $input)->assertForbidden();
    $this->put("/roles/{$strong->id}", $input)->assertForbidden();
    $this->delete("/roles/{$strong->id}")->assertForbidden();
    $this->actingAs(superAdmin())->put('/roles/'.roleId(BuiltInRole::SuperAdmin), $input)->assertForbidden();
});

test('built-in roles keep their name and cannot be deleted', function () {
    $id = roleId(BuiltInRole::Viewer);
    $this->actingAs(superAdmin());

    $this->put("/roles/{$id}", ['name' => 'Guest', 'name_bn' => 'অতিথি', 'abilities' => []])->assertSessionHasErrors('name');
    $this->put("/roles/{$id}", ['name' => 'Viewer', 'name_bn' => 'অতিথি', 'abilities' => []])->assertSessionHasNoErrors();
    $this->delete("/roles/{$id}")->assertForbidden();
});

test('only a role that nobody has can be deleted', function () {
    $role = Role::create(['name' => 'Temporary', 'guard_name' => 'web']);
    $user = User::factory()->create()->assignRole($role);
    $this->actingAs(superAdmin());

    $this->delete("/roles/{$role->id}")->assertSessionHasErrors('role');
    $user->removeRole($role);
    $this->delete("/roles/{$role->id}")->assertSessionHasNoErrors();
    expect(Role::query()->whereKey($role->id)->exists())->toBeFalse();
});

test('seeding again keeps the permissions that people chose', function () {
    Role::findByName('Viewer')->givePermissionTo('audit.view');
    $this->seed(RoleSeeder::class);

    expect(Role::findByName('Viewer')->hasPermissionTo('audit.view'))->toBeTrue()->and(Role::query()->count())->toBe(5);
});
