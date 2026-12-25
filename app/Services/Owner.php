<?php

namespace App\Services;

use App\Enums\BuiltInRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

/** Makes sure that the owner of the software (config/foundation.php) can always sign in with full access. */
class Owner
{
    /** Safe to call at any time. A new account gets a password that nobody knows, until the owner sets one. */
    public static function ensure(): User
    {
        $owner = User::query()->createOrFirst(['email' => config()->string('foundation.owner_email')], [
            'name' => config()->string('foundation.owner_name'), 'password' => Str::password(40),
        ]);

        if (! $owner->is_active) {
            $owner->update(['is_active' => true]);
        }

        // The access does not depend on the role. It is there so that the list of users tells the truth.
        if (! $owner->hasRole(BuiltInRole::SuperAdmin->value) && Role::query()->where('name', BuiltInRole::SuperAdmin->value)->exists()) {
            $owner->assignRole(BuiltInRole::SuperAdmin->value);
            Audit::write('roles_changed', 'users', $owner, $owner->name, null, ['roles' => [BuiltInRole::SuperAdmin->value]]);
        }

        return $owner;
    }
}
