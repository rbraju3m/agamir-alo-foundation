<?php

namespace App\Http\Controllers;

use App\Enums\Ability;
use App\Models\Role;
use App\Models\User;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function __construct(private readonly Access $access) {}

    public function index(#[CurrentUser] User $viewer): Response
    {
        return Inertia::render('Roles/Index', [
            'roles' => Role::query()->with('permissions')->withCount('users')->orderBy('id')->get()->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'name_bn' => $role->name_bn,
                'is_super_admin' => $role->isSuperAdmin(),
                'is_built_in' => $role->isBuiltIn(),
                'users_count' => $role->users_count,
                'abilities' => $role->isSuperAdmin() ? Ability::names() : $role->permissions->pluck('name'),
                'may_edit' => $this->access->mayEditRole($viewer, $role),
            ]),
            'abilities' => Ability::names(),
        ]);
    }

    public function store(Request $request, #[CurrentUser] User $by): RedirectResponse
    {
        $this->save(new Role(['guard_name' => 'web']), $request, $by);

        return back()->with('success', __('The role has been added.'));
    }

    public function update(Request $request, Role $role, #[CurrentUser] User $by): RedirectResponse
    {
        abort_unless($this->access->mayEditRole($by, $role), 403);
        $this->save($role, $request, $by);

        return back()->with('success', __('The role has been saved.'));
    }

    public function destroy(Role $role, #[CurrentUser] User $by): RedirectResponse
    {
        abort_unless($this->access->mayEditRole($by, $role) && ! $role->isBuiltIn(), 403);

        DB::transaction(function () use ($role): void {
            Role::query()->lockForUpdate()->findOrFail($role->id);

            if ($role->users()->exists()) {
                throw ValidationException::withMessages(['role' => __('This role is in use, so it cannot be deleted.')]);
            }

            $role->delete();
        });

        return back()->with('success', __('The role has been deleted.'));
    }

    private function save(Role $role, Request $request, User $by): void
    {
        $input = $request->validate([
            // The names of built-in roles are fixed, because the system looks some of them up.
            'name' => ['required', 'string', 'max:100', Rule::unique('roles')->ignore($role->id), ...$role->isBuiltIn() ? [Rule::in([$role->name])] : []],
            'name_bn' => ['required', 'string', 'max:100'],
            'abilities' => ['present', 'array'],
            'abilities.*' => ['string', 'distinct', Rule::enum(Ability::class)],
        ]);

        if (! $this->access->holdsAll($by, array_values($input['abilities']))) {
            throw ValidationException::withMessages(['abilities' => __('You cannot give access that you do not have.')]);
        }

        DB::transaction(function () use ($role, $input): void {
            $before = $role->exists ? $role->permissions->pluck('name')->sort()->values()->all() : [];
            $after = array_values($input['abilities']);
            sort($after);

            $role->fill(['name' => $input['name'], 'name_bn' => $input['name_bn']])->save();
            $role->syncPermissions($after);

            if ($before !== $after) {
                Audit::write('permissions_changed', 'roles', $role, $role->auditLabel(), ['permissions' => $before], ['permissions' => $after]);
            }
        });
    }
}
