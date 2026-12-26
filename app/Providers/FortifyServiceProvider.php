<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use App\Services\Maintenance;
use App\Services\Owner;
use App\Services\Settings;
use App\Support\Digits;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        // Whoever opens these pages, the owner's account is there.
        Fortify::loginView(function (): Response {
            Owner::ensure();

            return Inertia::render('Auth/Login', ['status' => session('status'), 'phone' => self::phone()]);
        });
        Fortify::requestPasswordResetLinkView(function (): Response {
            Owner::ensure();

            return Inertia::render('Auth/ForgotPassword', ['status' => session('status'), 'phone' => self::phone()]);
        });
        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('Auth/ResetPassword', [
            'email' => $request->string('email')->toString(),
            'token' => $request->route('token'),
        ]));

        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::findForSignIn(self::typedLogin($request));

            if ($user === null || ! Hash::check($request->string('password')->toString(), $user->password)) {
                return null;
            }

            // Said only to someone who knows the password.
            if (! $user->is_active && ! $user->isOwner()) {
                throw ValidationException::withMessages(['login' => __('Your account has been deactivated.')]);
            }

            if (! $user->isSuperAdmin() && app(Maintenance::class)->current() !== null) {
                throw ValidationException::withMessages(['login' => __('The system is under maintenance. Only Super Admins can sign in now.')]);
            }

            return $user;
        });

        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->by(self::typedLogin($request).'|'.$request->ip()),
            Limit::perMinute(30)->by($request->ip()),
        ]);
    }

    /** Whom to call for help. It is the only detail of the foundation that these pages get. */
    private static function phone(): ?string
    {
        return app(Settings::class)->get(Settings::ORGANIZATION)['mobile'];
    }

    /** An email address in small letters, or a mobile number as it is saved. */
    public static function typedLogin(Request $request): string
    {
        $typed = mb_strtolower(trim($request->string('login')->toString()));

        return str_contains($typed, '@') ? $typed : (string) Digits::mobile($typed);
    }
}
