<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'same-origin',
            // Asks Chrome for the model of a phone, for the list of sign-ins.
            'Accept-CH' => 'Sec-CH-UA-Model, Sec-CH-UA-Platform-Version',
        ]);

        return $response;
    }
}
