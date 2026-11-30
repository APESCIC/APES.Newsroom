<?php

namespace App\Services\Admin;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Passkey;
use App\Models\User;
use App\Models\UserSession;
use App\Services\Audit\AuditLogQuery;
use App\Services\Auth\SessionTracker;
use App\Services\Auth\TwoFactor\TwoFactorService;

/**
 * Explicit, allow-listed payloads for the admin user screens. Never pass a
 * User model straight to Inertia: hashes and secrets must not leave the server.
 */
class AdminUserPresenter
{
    private const RECENT_EVENTS = 20;

    private const LOGIN_HISTORY = 25;

    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly SessionTracker $sessions,
        private readonly UserErasureService $erasure,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function row(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'sign_in_method' => self::signInMethod($user),
            'email_verified' => $user->hasVerifiedEmail(),
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'passkeys_count' => (int) ($user->passkeys_count ?? $user->passkeys()->count()),
            'locked' => $user->isLocked(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(User $user, User $actor): array
    {
        $canErase = $actor->can('erase', $user);

        return [
            ...$this->row($user),
            'lock' => $user->isLocked() ? [
                'locked_at' => $user->locked_at?->toIso8601String(),
                'reason' => $user->locked_reason,
                'by' => $user->lockedBy?->only(['id', 'name']),
            ] : null,
            'can' => [
                'manage_security' => $actor->can('manageSecurity', $user),
                'change_role' => $actor->can('changeRole', $user),
                'update' => $actor->can('update', $user),
                'resend_verification' => $actor->can('resendVerification', $user)
                    && ! $user->requiresSso()
                    && ! $user->hasVerifiedEmail(),
                'erase' => $canErase,
            ],
            'erase_mode' => $canErase ? $this->erasure->plannedMode($user) : null,
            'contact_details' => $user->contactDetails(),
            'pending_email' => $this->pendingEmail($user),
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'sso_managed' => $user->requiresSso(),
            'role_source' => $user->auth_provider === 'cloudron_oidc'
                ? ['type' => 'directory', 'groups' => array_values($user->directory_group_snapshot ?? [])]
                : ['type' => 'in_app', 'groups' => []],
            'recovery_codes_remaining' => $user->hasTwoFactorEnabled() ? $this->twoFactor->remainingRecoveryCodes($user) : 0,
            'passkeys' => $user->passkeys()->oldest()->get()->map(fn (Passkey $passkey) => [
                'id' => $passkey->getKey(),
                'name' => $passkey->name,
                'created_at' => $passkey->created_at?->toIso8601String(),
                'last_used_at' => $passkey->last_used_at?->toIso8601String(),
            ])->values()->all(),
            'sessions' => $user->sessions()->live()->latest('last_seen_at')->get()->map(fn (UserSession $session) => [
                'id' => $session->getKey(),
                'browser' => $session->browser,
                'platform' => $session->platform,
                'device_type' => $session->device_type,
                'ip_address' => $session->ip_address,
                'remembered' => $session->remembered,
                'last_seen_at' => $session->last_seen_at?->toIso8601String(),
            ])->values()->all(),
            'api_tokens' => $user->apiTokens()->latest()->get()->map(fn (ApiToken $token) => [
                'id' => $token->id,
                'name' => $token->name,
                'status' => $token->status(),
                'created_at' => $token->created_at?->toIso8601String(),
                'last_used_at' => $token->last_used_at?->toIso8601String(),
            ])->values()->all(),
            'security_events' => $this->securityEvents($user),
            'login_history' => $this->loginHistory($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function editable(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'sso_managed' => $user->auth_provider === 'cloudron_oidc',
            'pending_email' => $this->pendingEmail($user),
            'contact_details' => $user->contactDetails(),
        ];
    }

    /**
     * @return array{email: string, expires_at: string|null}|null
     */
    private function pendingEmail(User $user): ?array
    {
        $pending = $user->emailChangeRequests()->pending()->latest('id')->first();

        return $pending ? [
            'email' => $pending->new_email,
            'expires_at' => $pending->expires_at?->toIso8601String(),
        ] : null;
    }

    /**
     * Recent sign-in activity: attempts, second-factor steps and sign-outs.
     *
     * @return list<array<string, mixed>>
     */
    private function loginHistory(User $user): array
    {
        return AuditLog::query()
            ->where('action', 'like', 'auth.%')
            ->where(fn ($query) => $query
                ->where('actor_id', $user->id)
                ->orWhere(fn ($subject) => $subject
                    ->where('subject_type', $user->getMorphClass())
                    ->where('subject_id', $user->id)))
            ->latest('id')
            ->limit(self::LOGIN_HISTORY)
            ->get()
            ->map(function (AuditLog $log) {
                $device = $this->sessions->describe($log->user_agent);

                return [
                    'id' => $log->id,
                    'action' => $log->action,
                    'result' => self::loginResult($log->action),
                    'method' => self::loginMethod($log),
                    'created_at' => $log->created_at?->toIso8601String(),
                    'ip_address' => $log->ip_address,
                    'browser' => $device['browser'],
                    'platform' => $device['platform'],
                    'device_type' => $device['device_type'],
                ];
            })
            ->values()
            ->all();
    }

    public static function loginResult(string $action): string
    {
        return match ($action) {
            'auth.login', 'auth.passkey_login', 'auth.two_factor_passed', 'auth.oidc_allowed',
            'auth.magic_link_used', 'auth.recovery_code_used' => 'success',
            'auth.failed', 'auth.lockout', 'auth.two_factor_failed', 'auth.oidc_denied',
            'auth.sso_required_refused', 'auth.locked_refused' => 'failure',
            default => 'info',
        };
    }

    private static function loginMethod(AuditLog $log): ?string
    {
        $payload = $log->payload ?? [];
        $explicit = $payload['method'] ?? $payload['via'] ?? null;

        if (is_string($explicit) && $explicit !== '') {
            return $explicit;
        }

        return match (true) {
            str_contains($log->action, 'passkey') => 'passkey',
            str_contains($log->action, 'magic_link') => 'magic_link',
            str_contains($log->action, 'oidc') => 'sso',
            str_contains($log->action, 'recovery_code') => 'recovery_code',
            str_contains($log->action, 'two_factor') => 'totp',
            default => null,
        };
    }

    public static function signInMethod(User $user): string
    {
        if ($user->auth_provider === 'cloudron_oidc') {
            return 'sso';
        }

        return filled($user->password) ? 'password' : 'passwordless';
    }

    /**
     * Account changes made by or to the user, excluding sign-in history.
     *
     * @return list<array<string, mixed>>
     */
    private function securityEvents(User $user): array
    {
        return AuditLog::query()
            ->with('actor:id,name,email')
            ->where(fn ($query) => $query
                ->where(fn ($own) => $own->where('actor_id', $user->id)->where('action', 'like', 'account.%'))
                ->orWhere(fn ($subject) => $subject
                    ->where('subject_type', $user->getMorphClass())
                    ->where('subject_id', $user->id)
                    ->where('action', 'not like', 'auth.%')))
            ->latest('id')
            ->limit(self::RECENT_EVENTS)
            ->get()
            ->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'created_at' => $log->created_at?->toIso8601String(),
                'actor' => $log->actor?->only(['id', 'name', 'email']),
                'ip_address' => $log->ip_address,
                'payload' => AuditLogQuery::payloadPairs($log->payload),
            ])
            ->values()
            ->all();
    }
}
