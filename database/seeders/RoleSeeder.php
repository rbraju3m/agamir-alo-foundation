<?php

namespace Database\Seeders;

use App\Enums\Ability;
use App\Enums\BuiltInRole;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** Safe to run again after each update: it adds what is missing and leaves roles that people changed alone. */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $new = [];

        foreach (Ability::cases() as $ability) {
            if (Permission::query()->firstOrCreate(['name' => $ability->value, 'guard_name' => 'web'])->wasRecentlyCreated) {
                $new[] = $ability;
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (BuiltInRole::cases() as $builtIn) {
            $role = Role::query()->firstOrCreate(['name' => $builtIn->value, 'guard_name' => 'web'], ['name_bn' => $builtIn->banglaName()]);

            // A new permission goes to its default roles once. After that, people decide.
            $role->givePermissionTo(array_column(array_filter($builtIn->abilities(), fn (Ability $ability): bool => in_array($ability, $new, true)), 'value'));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
