<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends Staff and Admin sessions whose last OIDC directory group check is
 * older than config('rbac.staff_session_max_age_hours'). Public users and
 * accounts that are not Staff/Admin are unaffected.
 */
class EnsureStaffDirectorySession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $request->hasSession()) {
            return $next($request);
        }

        if (! $user->role instanceof Role || ! $user->role->atLeast(Role::Staff)) {
            return $next($request);
        }

        if (! $this->directoryCheckIsStale($user)) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->withErrors(['email' => 'Please sign in with Cloudron again.']);
    }

    private function directoryCheckIsStale(User $user): bool
    {
        $checkedAt = $user->directory_checked_at;

        if ($checkedAt === null) {
            return true;
        }

        $maxAgeHours = (int) config('rbac.staff_session_max_age_hours', 24);

        return $checkedAt->lte(now()->subHours($maxAgeHours));
    }
}
