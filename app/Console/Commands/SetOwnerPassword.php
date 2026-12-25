<?php

namespace App\Console\Commands;

use App\Services\Access;
use App\Services\Owner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;

class SetOwnerPassword extends Command
{
    protected $signature = 'owner:password';

    protected $description = "Set the password of the software owner's account, and create the account if it is missing";

    public function handle(Access $access): int
    {
        $owner = Owner::ensure();
        $password = password("New password for {$owner->email}", required: true, validate: fn (string $value): ?string => Validator::make(
            ['password' => $value], ['password' => [Password::default()]],
        )->errors()->first('password') ?: null);
        password('Password again', required: true, validate: fn (string $again) => $again === $password ? null : 'The passwords are not the same.');

        DB::transaction(function () use ($owner, $password, $access): void {
            $owner->update(['password' => $password, 'must_change_password' => false]);
            $access->signOut($owner);
        });
        $this->components->info("{$owner->email} can now sign in.");

        return self::SUCCESS;
    }
}
