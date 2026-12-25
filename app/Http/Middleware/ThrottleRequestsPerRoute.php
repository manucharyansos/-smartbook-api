<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Laravel counts all "throttle:N,1" routes of one visitor, or of everyone behind one
 * mobile IP, in a single counter. Page views (/analytics/events) used up the ten
 * sign-ups allowed per minute, and a new owner got 429. Here each route has its own
 * counter; the limits themselves stay the same.
 */
class ThrottleRequestsPerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();

        return sha1(implode('|', [parent::resolveRequestSignature($request), ...$route->methods(), $route->uri()]));
    }
}
