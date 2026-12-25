<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out deactivated users, and asks for a new password when the current one is temporary. */
class EnsureAccountIsReady
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active && ! $user->isOwner()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', __('Your account has been deactivated.'));
        }

        if ($user?->must_change_password && ! $request->routeIs('account.*')) {
            return redirect()->route('account.show');
        }

        return $next($request);
    }
}
