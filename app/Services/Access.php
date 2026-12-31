<?php

namespace App\Services;

use App\Enums\Ability;
use App\Enums\BuiltInRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who may give access to whom. Nobody can give or manage access they do not have themselves.
 *
 * These rules are not policies, because a Super Admin passes every policy check.
 */
class Access
{
    /** @return list<string> */
    public function abilitiesOf(User $user): array
    {
        return $user->isSuperAdmin() ? Ability::names() : array_values($user->getAllPermissions()->pluck('name')->all());
    }

    public function mayGiveRole(User $by, Role $role): bool
    {
        // Only the owner is a Super Admin (rule U8), and Owner::ensure() gives them the role.
        if ($role->isSuperAdmin()) {
            return false;
        }

        return $by->isSuperAdmin() || $this->holdsAll($by, $role->permissions->pluck('name')->all());
    }

    public function mayManageUser(User $by, User $user): bool
    {
        if ($user->isOwner()) {
            return $by->is($user);
        }

        if ($by->isSuperAdmin()) {
            return true;
        }

        return ! $user->isSuperAdmin() && $this->holdsAll($by, $this->abilitiesOf($user));
    }

    public function mayEditRole(User $by, Role $role): bool
    {
        return ! $role->isSuperAdmin() && ! $by->hasRole($role->name) && $this->mayGiveRole($by, $role);
    }

    /**
     * What the pages and the form of users need to know about one.
     *
     * @return array<string, mixed>
     */
    public function describe(User $viewer, User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'mobile' => $user->mobile,
            'member' => $user->member?->summary(),
            'photo' => $user->photoUrl($viewer),
            'has_own_photo' => $user->photo_path !== null,
            'is_active' => $user->is_active,
            'is_owner' => $user->isOwner(),
            'roles' => $user->roles->map->only(['id', 'name', 'name_bn'])->values(),
            'may_manage' => $this->mayManageUser($viewer, $user),
        ];
    }

    /**
     * The roles to choose from in the form of a user.
     *
     * @return list<array<string, mixed>>
     */
    public function roleChoices(User $viewer): array
    {
        return array_values(Role::query()->with('permissions')->orderBy('id')->get()->map(fn (Role $role): array => [
            'id' => $role->id,
            'name' => $role->name,
            'name_bn' => $role->name_bn,
            'may_give' => $this->mayGiveRole($viewer, $role),
            'is_super_admin' => $role->isSuperAdmin(),
            'abilities' => $role->permissions->pluck('name')->all(),
        ])->all());
    }

    /** @param  list<string>  $abilities */
    public function holdsAll(User $by, array $abilities): bool
    {
        return array_diff($abilities, $this->abilitiesOf($by)) === [];
    }

    /** @param  list<int>  $roleIds */
    public function syncRoles(User $by, User $user, array $roleIds): void
    {
        $before = Role::query()->with('permissions')->whereKey($user->roles->modelKeys())->orderBy('id')->get();
        $after = Role::query()->with('permissions')->whereKey($roleIds)->orderBy('id')->get();

        if ($before->pluck('id')->all() === $after->pluck('id')->all()) {
            return;
        }

        if ($by->is($user)) {
            $this->refuse('roles', __('You cannot change your own roles.'));
        }

        if ($after->diff($before)->contains(fn (Role $role): bool => $role->isSuperAdmin())) {
            $this->refuse('roles', __('Only the owner of the software can be a Super Admin.'));
        }

        $changed = $after->merge($before)->unique('id')
            ->reject(fn (Role $role): bool => $before->contains('id', $role->id) && $after->contains('id', $role->id));

        if ($changed->contains(fn (Role $role): bool => ! $by->isSuperAdmin() && ! $this->mayGiveRole($by, $role))) {
            $this->refuse('roles', __('You cannot give or remove a role with more access than your own.'));
        }

        if ($user->isSuperAdmin() && ! $after->contains(fn (Role $role): bool => $role->isSuperAdmin())) {
            $this->keepOneSuperAdmin($user, 'roles');
        }

        $user->syncRoles($after);
        $names = fn (Collection $roles): array => ['roles' => $roles->pluck('name')->all()];
        Audit::write('roles_changed', 'users', $user, $user->auditLabel(), $names($before), $names($after));
    }

    public function deactivate(User $by, User $user): void
    {
        if ($by->is($user)) {
            $this->refuse('user', __('You cannot deactivate your own account.'));
        }

        if ($user->isSuperAdmin()) {
            $this->keepOneSuperAdmin($user, 'user');
        }

        $user->update(['is_active' => false]);
        $this->signOut($user);
    }

    /** End every session of a user, including "Remember me". */
    public function signOut(User $user): void
    {
        $user->forceFill(['remember_token' => null])->save();
        DB::table(config()->string('session.table'))->where('user_id', $user->id)->delete();
        app(SignIns::class)->endAll($user);
    }

    /** Locks the Super Admins, so two of them cannot remove each other at the same moment. */
    private function keepOneSuperAdmin(User $leaving, string $field): void
    {
        $others = User::role(BuiltInRole::SuperAdmin->value)->orderBy('users.id')->lockForUpdate()->get()
            ->filter(fn (User $user): bool => $user->is_active && ! $user->is($leaving));

        if ($others->isEmpty()) {
            $this->refuse($field, __('At least one active Super Admin must remain.'));
        }
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
