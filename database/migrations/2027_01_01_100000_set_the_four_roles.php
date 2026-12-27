<?php

use App\Models\Role;
use App\Services\Audit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * The owner decided what Admin, Accountant and Approver may do, and that there is no Viewer.
 *
 * The seeder never changes a role that exists, so this does it once. On a new installation there is nothing to change.
 */
return new class extends Migration
{
    private const SEE = ['members.view', 'advisors.view', 'committees.view', 'teams.view', 'activities.view'];

    private const ROLES = [
        'Admin' => [
            ...self::SEE, 'members.create', 'members.update', 'members.change_status', 'members.sensitive', 'advisors.manage',
            'committees.manage', 'teams.manage', 'meetings.view', 'meetings.manage', 'activities.manage', 'reports.members',
            'reports.activities', 'setup.organization',
        ],
        'Accountant' => [
            ...self::SEE, 'transactions.view', 'income.create', 'income.post', 'expenses.create', 'expenses.post', 'transfers.create',
            'reversals.request', 'beneficiaries.view', 'beneficiaries.manage', 'accounts.view', 'accounts.manage', 'accounts.identifiers',
            'accounts.reconcile', 'fees.view', 'fees.collect', 'reports.fees', 'reports.finance',
        ],
        'Approver' => [
            ...self::SEE, 'members.approve', 'transactions.view', 'expenses.approve', 'reversals.approve', 'beneficiaries.view',
            'accounts.view', 'fees.view', 'fees.exempt', 'meetings.view', 'reports.members', 'reports.activities', 'reports.fees', 'reports.finance',
        ],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (self::ROLES as $name => $abilities) {
                $role = Role::query()->with('permissions')->where('name', $name)->first();

                if ($role === null) {
                    continue;
                }

                $before = $role->permissions->pluck('name')->sort()->values()->all();
                $permissions = Permission::query()->whereIn('name', $abilities)->orderBy('name')->get();
                $after = $permissions->pluck('name')->sort()->values()->all();

                if ($before !== $after) {
                    $role->syncPermissions($permissions);
                    Audit::write('permissions_changed', 'roles', $role, $role->auditLabel(), ['permissions' => $before], ['permissions' => $after]);
                }
            }

            // Where someone has it, it stays as an ordinary role, which can be deleted on the page of roles.
            $viewer = Role::query()->where('name', 'Viewer')->first();

            if ($viewer !== null && ! $viewer->users()->exists()) {
                $viewer->delete();
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // What the roles could do before is in the audit log.
    }
};
