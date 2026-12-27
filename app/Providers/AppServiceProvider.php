<?php

namespace App\Providers;

use App\Enums\Ability;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Audit;
use App\Services\Parts;
use App\Services\SignIns;
use App\Support\Device;
use App\Support\Digits;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /** Registered here so that it comes before the check of the permission package, whose yes would be final. */
    public function register(): void
    {
        $this->callAfterResolving(GateContract::class, fn (GateContract $gate) => $gate->before(
            fn (User $user, string $ability): ?bool => app(Parts::class)->hides($ability) ? false : null,
        ));
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // A proxy such as Cloudflare may ask the server over http, and browsers refuse http files on an https page.
        if (str_starts_with(config()->string('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);

        Gate::define(Ability::CHOOSE_MEMBERS, fn (User $user): bool => $user->canAny(array_column(Ability::thatChooseMembers(), 'value')));

        Gate::define(Ability::MAINTAIN, fn (User $user): bool => $user->isSuperAdmin());

        Gate::define(Ability::SEE_RECEIPT, fn (User $user, Transaction $entry): bool => $user->can(Ability::TransactionsView->value)
            || ($user->canAny([Ability::FeesView->value, Ability::FeesCollect->value]) && Transaction::query()->whereKey($entry->id)->fees()->exists()));

        $this->logSignIns();
    }

    private function logSignIns(): void
    {
        Event::listen(function (Login $event): void {
            if ($event->user instanceof User) {
                app(SignIns::class)->start($event->user, Auth::viaRemember());
                Audit::write('signed_in', 'access', $event->user, $event->user->name, userId: $event->user->id);
            }
        });

        Event::listen(function (Logout $event): void {
            if ($event->user instanceof User) {
                Audit::write('signed_out', 'access', $event->user, $event->user->name, userId: $event->user->id);
                app(SignIns::class)->end($event->user);
            }
        });

        // Only for accounts that exist. What was typed is not kept, as it may be a password in the wrong box.
        Event::listen(function (Failed $event): void {
            $typed = mb_strtolower(trim((string) ($event->credentials['login'] ?? '')));
            $user = User::findForSignIn(str_contains($typed, '@') ? $typed : (string) Digits::mobile($typed));

            if ($user !== null) {
                Audit::write('sign_in_failed', 'access', $user, $user->name, new: array_filter(['device' => Device::inWords(request())]) ?: null);
            }
        });
    }
}
