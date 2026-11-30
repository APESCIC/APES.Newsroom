<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\UserSessionRevoker;
use Illuminate\Console\Command;

/**
 * Scheduled safety net for Cloudron staff sessions (#838).
 *
 * Without LDAP the app cannot refresh directory groups in the background.
 * Staff and admin sessions older than the configured max age since the last
 * OIDC groups check are revoked so the person must sign in again.
 */
class ReconcileStaffRolesCommand extends Command
{
    protected $signature = 'staff:reconcile-roles';

    protected $description = 'Revoke staff and admin sessions whose last directory check is older than the configured maximum';

    public function handle(UserSessionRevoker $sessions, AuditLogger $audit): int
    {
        $maxAgeHours = (int) config('rbac.staff_session_max_age_hours', 24);
        $cutoff = now()->subHours($maxAgeHours);

        $staleUsers = User::query()
            ->whereIn('role', [Role::Staff->value, Role::Admin->value])
            ->where(function ($query) use ($cutoff) {
                $query->whereNull('directory_checked_at')
                    ->orWhere('directory_checked_at', '<=', $cutoff);
            })
            ->get();

        $revoked = 0;

        foreach ($staleUsers as $user) {
            $sessions->revoke($user);

            $audit->record(null, 'staff.session_revoked', $user, [
                'reason' => 'directory_check_stale',
                'source' => 'staff:reconcile-roles',
                'directory_checked_at' => $user->directory_checked_at?->toIso8601String(),
                'max_age_hours' => $maxAgeHours,
            ]);

            $revoked++;
            $this->line("Revoked stale session for {$user->email}");
        }

        $this->info("Staff session reconciliation complete: {$revoked} revoked.");

        return self::SUCCESS;
    }
}
