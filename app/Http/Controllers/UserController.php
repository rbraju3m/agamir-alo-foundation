<?php

namespace App\Http\Controllers;

use App\Enums\Ability;
use App\Http\Requests\UserRequest;
use App\Models\User;
use App\Services\Access;
use App\Support\Digits;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(private readonly Access $access) {}

    public function index(Request $request, #[CurrentUser] User $viewer): Response
    {
        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();

        $users = User::query()->with('roles.permissions', 'permissions', 'member')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', "%{$search}%")
                ->orWhereLike('email', "%{$search}%")
                ->orWhereLike('mobile', '%'.Digits::toLatin($search).'%')))
            ->when(in_array($status, ['active', 'inactive'], true), fn (Builder $query) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')->orderBy('id')
            ->paginate(20)->withQueryString()
            ->through(fn (User $user): array => $this->access->describe($viewer, $user));

        return Inertia::render('Users/Index', [
            'users' => $users,
            'filters' => ['search' => $search, 'status' => $status],
            'roles' => $viewer->can(Ability::UsersManage->value) ? $this->access->roleChoices($viewer) : [],
        ]);
    }

    public function store(UserRequest $request, #[CurrentUser] User $by): RedirectResponse
    {
        DB::transaction(function () use ($request, $by): void {
            $user = User::create($request->details());
            $this->access->syncRoles($by, $user, $request->roleIds());
        });

        return back()->with('success', __('The user has been added.'));
    }

    public function update(UserRequest $request, User $user, #[CurrentUser] User $by): RedirectResponse
    {
        $this->authorizeManaging($by, $user);

        // My account asks for the current password first.
        if ($by->is($user) && $request->filled('password')) {
            throw ValidationException::withMessages(['password' => __('Change your own password on the My account page.')]);
        }

        DB::transaction(function () use ($request, $user, $by): void {
            $user->update($request->details());
            $this->access->syncRoles($by, $user, $request->roleIds());

            if ($request->filled('password')) {
                $this->access->signOut($user);
            }
        });

        return back()->with('success', __('The user has been saved.'));
    }

    public function deactivate(User $user, #[CurrentUser] User $by): RedirectResponse
    {
        $this->authorizeManaging($by, $user);
        DB::transaction(fn () => $this->access->deactivate($by, $user));

        return back()->with('success', __('The user has been deactivated and signed out.'));
    }

    public function activate(User $user, #[CurrentUser] User $by): RedirectResponse
    {
        $this->authorizeManaging($by, $user);
        DB::transaction(fn () => $user->update(['is_active' => true]));

        return back()->with('success', __('The user has been activated.'));
    }

    private function authorizeManaging(User $by, User $user): void
    {
        abort_unless($this->access->mayManageUser($by, $user), 403);
    }
}
