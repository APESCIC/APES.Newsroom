<?php

use App\Http\Middleware\ApplySessionLifetime;
use App\Http\Middleware\EnsureAccountNotLocked;
use App\Http\Middleware\EnsureAuthEpoch;
use App\Http\Middleware\EnsureCanonicalHost;
use App\Http\Middleware\EnsureMagicLinksEnabled;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureStaffDirectorySession;
use App\Http\Middleware\EnsureTokenAbility;
use App\Http\Middleware\EnsureTwoFactorEnrolled;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\NormalizePublicRequest;
use App\Http\Middleware\RequireRecentAuthentication;
use App\Http\Middleware\ResolveRedirects;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrackUserSession;
use App\Support\Dev\DevLogin;
use App\Support\PanelErrorPage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // Laravel's built-in readiness probe (boots the framework only).
        // The richer /health endpoint below additionally verifies DB and
        // Redis connectivity, per issue #3's "safe application readiness"
        // requirement, without exposing configuration or secrets.
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->authenticateSessions();

        // Global so apex hosts are redirected even for unknown paths (OIDC
        // callbacks and typo URLs still land on the canonical host).
        $middleware->prepend(EnsureCanonicalHost::class);

        $middleware->web(prepend: [
            ApplySessionLifetime::class,
        ]);

        $middleware->web(append: [
            EnsureAuthEpoch::class,
            EnsureStaffDirectorySession::class,
            EnsureAccountNotLocked::class,
            TrackUserSession::class,
            EnsureTwoFactorEnrolled::class,
            NormalizePublicRequest::class,
            ResolveRedirects::class,
            HandleInertiaRequests::class,
            SecurityHeaders::class,
        ]);

        $middleware->api(append: [
            SecurityHeaders::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'stripe/webhook',
            'webhooks/mailgun',
        ]);

        // Cloudron terminates TLS and proxies requests from a single,
        // known internal address (CLOUDRON_PROXY_IP). Trust only that
        // address so X-Forwarded-* headers (scheme, host, client IP)
        // are honoured without trusting arbitrary upstream proxies.
        $middleware->trustProxies(at: array_filter([env('CLOUDRON_PROXY_IP')]));

        $middleware->alias([
            'role' => EnsureRole::class,
            'auth.recent' => RequireRecentAuthentication::class,
            'magic-links.enabled' => EnsureMagicLinksEnabled::class,
            'token.ability' => EnsureTokenAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['secret_value']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Throttled form posts go back to the form with an inline error;
        // throttled page loads fall through to the 429 error page below.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*') || $request->isMethod('GET')) {
                return null;
            }

            $seconds = (int) ($e->getHeaders()['Retry-After'] ?? 60);

            return back()
                ->withInput($request->except('password', 'password_confirmation', 'secret_value'))
                ->withErrors(['email' => "Too many attempts. Please try again in {$seconds} seconds."]);
        });

        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*') || $request->is('health') || $request->is('up')) {
                return $response;
            }

            $status = $response->getStatusCode();
            if (! in_array($status, [403, 404, 410, 429, 500, 503], true)) {
                return $response;
            }

            $devFallback = DevLogin::fallbackAfterSwitch($request, $status);
            if ($devFallback !== null) {
                return $devFallback;
            }

            $panel = PanelErrorPage::for($request, $status);
            if ($panel !== null) {
                return Inertia::render('Errors/Panel', $panel)
                    ->toResponse($request)
                    ->setStatusCode($status);
            }

            return Inertia::render('Errors/Show', [
                'status' => $status,
                'title' => match ($status) {
                    403 => 'You do not have access',
                    404 => 'Page not found',
                    410 => 'Gone',
                    429 => 'Too many requests',
                    503 => 'Service unavailable',
                    default => 'Something went wrong',
                },
                'message' => match ($status) {
                    403 => 'Your account does not have permission to open this page.',
                    404 => 'We could not find that page in the APES Newsroom.',
                    410 => 'This content has been permanently removed.',
                    429 => 'Please wait a moment and try again.',
                    503 => 'The newsroom is temporarily unavailable.',
                    default => 'An unexpected error occurred. Please try again later.',
                },
            ])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
