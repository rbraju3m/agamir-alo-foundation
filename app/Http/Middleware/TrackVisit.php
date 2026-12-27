<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SignIns;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Notes that someone is working, and which pages they open. What they change is in the audit log. */
class TrackVisit
{
    /** Files are not pages, but who opened them matters as much. */
    private const FILES = ['members.documents.show', 'transactions.file', 'activities.file'];

    public function __construct(private readonly SignIns $signIns) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        // Nobody should be kept from working because this could not be written. The error goes to the log file.
        rescue(fn () => $this->signIns->seen($user));
        $response = $next($request);

        if ($this->isPage($request, $response)) {
            rescue(fn () => $this->signIns->opened($request, $user));
        }

        return $response;
    }

    private function isPage(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200 || $request->hasHeader('X-Inertia-Partial-Data') || $request->header('Purpose') === 'prefetch') {
            return false;
        }

        return $request->routeIs(...self::FILES) || $response->headers->has('X-Inertia')
            || str_starts_with((string) $response->headers->get('Content-Type'), 'text/html');
    }
}
