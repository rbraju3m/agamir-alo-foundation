<?php

namespace App\Http\Middleware;

use App\Services\Maintenance;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out everyone but Super Admins while maintenance mode is on. The sign-in page refuses them (see FortifyServiceProvider). */
class EnsureNotUnderMaintenance
{
    public function __construct(private readonly Maintenance $maintenance) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || $user->isSuperAdmin() || $this->maintenance->current() === null) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->expectsJson() && ! $request->hasHeader('X-Inertia')
            ? response()->json(['message' => __('The system is under maintenance.')], 503)
            : redirect()->route('login');
    }
}
