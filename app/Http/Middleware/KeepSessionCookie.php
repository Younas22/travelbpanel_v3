<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Background requests of the results pages (flight / hotel ?_load=1 live searches and the
 * flight date-price calendar) can run for a long time. Their response must not send the
 * session cookie again: if the visitor logs in meanwhile, the old cookie arriving later
 * would replace the new login session and log them out on the next refresh.
 * They still read the session (search values, logged-in agent) as usual.
 */
class KeepSessionCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->boolean('_load') || $request->routeIs('flights.date-price', 'flights.fare-rules', 'flights.ancillary')) {
            $response->headers->removeCookie(config('session.cookie'), config('session.path', '/'), config('session.domain'));
        }

        return $response;
    }
}
