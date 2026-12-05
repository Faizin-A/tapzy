<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

class TrustedProxies extends TrustProxies
{
    public function handle(Request $request, Closure $next)
    {
        $headers = Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO
            | Request::HEADER_X_FORWARDED_PREFIX
            | Request::HEADER_X_FORWARDED_AWS_ELB;
        $proxies = config('trustedproxy.proxies', []);

        // Reset the framework's static trusted proxy state on every request.
        $request::setTrustedProxies([], $headers);

        if ($proxies !== []) {
            $request::setTrustedProxies($proxies, $headers);
        }

        return $next($request);
    }
}
