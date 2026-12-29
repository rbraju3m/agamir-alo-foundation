<?php

use App\Http\Middleware\EnsureAccountIsReady;
use App\Http\Middleware\EnsureNotUnderMaintenance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RemindOfTheDay;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrackVisit;
use App\Support\Appearance;
use App\Support\Cloudflare;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SecurityHeaders::class, SetLocale::class, EnsureNotUnderMaintenance::class, HandleInertiaRequests::class]);
        // Written by the browser, and only two words from a fixed list.
        $middleware->encryptCookies(except: [Appearance::COOKIE]);
        $middleware->alias(['ready' => EnsureAccountIsReady::class, 'tracked' => TrackVisit::class, 'reminded' => RemindOfTheDay::class]);
        // The live site is behind Cloudflare, which passes on the address of the visitor. Nobody else is believed.
        $middleware->trustProxies(at: Cloudflare::ADDRESSES, headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $status = $response->getStatusCode();

            if ($status === 419) {
                return back()->with('error', __('The page was open too long. Please try again.'));
            }

            // Laravel's own error page is more useful while developing.
            $shown = in_array($status, [403, 404, 429], true) || (in_array($status, [500, 503], true) && ! config('app.debug'));

            if (! $shown || ($request->expectsJson() && ! $request->hasHeader('X-Inertia'))) {
                return $response;
            }

            return Inertia::render('Error', ['status' => $status])->toResponse($request)->setStatusCode($status);
        });
    })->create();
