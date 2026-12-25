<?php

namespace App\Console\Commands;

use App\Enums\BuiltInRole;
use App\Models\User;
use App\Services\Audit;
use App\Support\Digits;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateSuperAdmin extends Command
{
    protected $signature = 'admin:create';

    protected $description = 'Create a Super Admin. The first account of a new installation is made with this.';

    public function handle(): int
    {
        $check = fn (string $field, array $rules) => fn (?string $value): ?string => Validator::make(
            [$field => $field === 'mobile' ? Digits::mobile($value) : $value], [$field => $rules],
        )->errors()->first($field) ?: null;

        $name = text('Name', required: true, validate: $check('name', ['max:150']));
        $email = text('Email (leave empty to use a mobile number)', validate: $check('email', ['nullable', 'email', 'max:190', 'unique:users']));
        $mobile = text('Mobile number', required: $email === '', validate: $check('mobile', ['nullable', 'regex:/^01[3-9]\d{8}$/', 'unique:users']));
        $password = password('Password', required: true, validate: $check('password', [Password::default()]));
        password('Password again', required: true, validate: fn (string $again) => $again === $password ? null : 'The passwords are not the same.');

        DB::transaction(function () use ($name, $email, $mobile, $password): void {
            $user = User::create([
                'name' => $name,
                'email' => $email === '' ? null : mb_strtolower($email),
                'mobile' => Digits::mobile($mobile),
                'password' => $password,
            ]);
            $user->assignRole(BuiltInRole::SuperAdmin->value);
            Audit::write('roles_changed', 'users', $user, $user->name, ['roles' => []], ['roles' => [BuiltInRole::SuperAdmin->value]]);
        });

        $this->components->info("{$name} can now sign in.");

        return self::SUCCESS;
    }
}
