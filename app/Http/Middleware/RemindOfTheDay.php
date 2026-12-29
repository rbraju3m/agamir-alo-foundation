<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Notices;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Makes the reminders of the day at the first page that someone opens (rule N5). */
class RemindOfTheDay
{
    /** In the session: the day this was last done. */
    private const KEY = 'reminded_on';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $today = today()->toDateString();

        if ($user instanceof User && $request->isMethod('GET') && $request->session()->get(self::KEY) !== $today) {
            $request->session()->put(self::KEY, $today);

            // Nobody should be kept from working because of a reminder. The error goes to the log file.
            rescue(function () use ($user, $today): void {
                // The same person can be signed in on two devices.
                if (Cache::add("reminded:{$user->id}:{$today}", true, today()->endOfDay())) {
                    app(Notices::class)->remind($user);
                }
            });
        }

        return $next($request);
    }
}
