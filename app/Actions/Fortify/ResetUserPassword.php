<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\Access;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    public function __construct(private readonly Access $access) {}

    /** @param  array<string, string>  $input */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, ['password' => ['required', 'string', Password::default(), 'confirmed']])->validate();

        DB::transaction(function () use ($user, $input): void {
            $user->forceFill(['password' => $input['password'], 'must_change_password' => false])->save();
            $this->access->signOut($user);
        });
    }
}
