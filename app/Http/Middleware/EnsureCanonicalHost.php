<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Permanently redirect non-canonical hosts (e.g. the apex domain) to the
 * host in APP_URL so OIDC callbacks and canonical links always match.
 * Local *.test hosts and /health are never redirected.
 */
class EnsureCanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestHost = $request->getHost();

        if (str_ends_with(strtolower($requestHost), '.test')) {
            return $next($request);
        }

        $canonicalHost = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (! is_string($canonicalHost) || $canonicalHost === '') {
            return $next($request);
        }

        if (strcasecmp($requestHost, $canonicalHost) === 0) {
            return $next($request);
        }

        if ($request->is('health', 'up')) {
            return $next($request);
        }

        $target = rtrim((string) config('app.url'), '/').$request->getRequestUri();

        return redirect()->away($target, 301);
    }
}
