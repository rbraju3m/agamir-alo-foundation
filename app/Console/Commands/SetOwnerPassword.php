<?php

namespace App\Console\Commands;

use App\Services\Access;
use App\Services\Owner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;

class SetOwnerPassword extends Command
{
    protected $signature = 'owner:password {--temporary : Make a password that must be changed at the first sign-in, where nothing can be typed}';

    protected $description = "Set the password of the software owner's account, and create the account if it is missing";

    public function handle(Access $access): int
    {
        $owner = Owner::ensure();
        $temporary = (bool) $this->option('temporary');
        $password = $temporary ? Str::password(20, symbols: false) : $this->typedPassword((string) $owner->email);

        DB::transaction(function () use ($owner, $password, $temporary, $access): void {
            $owner->update(['password' => $password, 'must_change_password' => $temporary]);
            $access->signOut($owner);
        });
        $this->components->info("{$owner->email} can now sign in.");

        if ($temporary) {
            $this->line("Temporary password: {$password}");
            $this->line('Sign in now and choose your own. This one stops working then.');
        }

        return self::SUCCESS;
    }

    private function typedPassword(string $email): string
    {
        $password = password("New password for {$email}", required: true, validate: fn (string $value): ?string => Validator::make(
            ['password' => $value], ['password' => [Password::default()]],
        )->errors()->first('password') ?: null);
        password('Password again', required: true, validate: fn (string $again) => $again === $password ? null : 'The passwords are not the same.');

        return $password;
    }
}
