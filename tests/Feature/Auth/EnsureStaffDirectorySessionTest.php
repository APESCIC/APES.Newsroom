<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\StaffOidcIdentity;
use App\Services\Auth\StaffReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class EnsureStaffDirectorySessionTest extends TestCase
{
    use RefreshDatabase;

    private function nextRequest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    public function test_staff_keep_working_just_under_the_twenty_four_hour_limit(): void
    {
        $staff = User::factory()->staff()->create([
            'directory_checked_at' => now()->subHours(24)->addMinute(),
        ]);

        Auth::login($staff);

        $this->nextRequest()->get('/account')->assertOk();
        $this->assertAuthenticatedAs($staff);
    }

    public function test_staff_are_signed_out_just_over_the_twenty_four_hour_limit(): void
    {
        $staff = User::factory()->staff()->create([
            'directory_checked_at' => now()->subHours(24)->subMinute(),
        ]);

        Auth::login($staff);

        $this->nextRequest()->get('/account')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admins_are_signed_out_when_the_directory_check_is_stale(): void
    {
        $admin = User::factory()->admin()->create([
            'directory_checked_at' => now()->subHours(25),
        ]);

        Auth::login($admin);

        $this->nextRequest()->get('/account')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_public_users_are_never_signed_out_by_the_directory_rule(): void
    {
        $member = User::factory()->create([
            'directory_checked_at' => now()->subDays(30),
        ]);

        Auth::login($member);

        $this->nextRequest()->get('/account')->assertOk();
        $this->assertAuthenticatedAs($member);
    }

    public function test_a_remember_me_cookie_does_not_restore_a_stale_staff_session(): void
    {
        $staff = User::factory()->staff()->create([
            'directory_checked_at' => now()->subHours(25),
            'remember_token' => 'remember-token-value',
        ]);

        Auth::login($staff, remember: true);

        $this->nextRequest()->get('/account')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_signing_in_again_through_oidc_resets_the_timestamp(): void
    {
        $staff = User::factory()->staff()->create([
            'external_id' => 'oidc-sub-1',
            'email' => 'staffer@example.com',
            'directory_checked_at' => now()->subDays(2),
        ]);

        $this->travel(1)->minutes();

        $result = app(StaffReconciler::class)->reconcile(
            new StaffOidcIdentity(
                sub: 'oidc-sub-1',
                email: 'staffer@example.com',
                name: 'Staffer',
                emailVerified: true,
                groups: ['newsroom.staff'],
            )
        );

        $this->assertTrue($result->allowed);
        $this->assertTrue($staff->fresh()->directory_checked_at->greaterThanOrEqualTo(now()->subSecond()));
        $this->assertTrue($staff->fresh()->directory_checked_at->lessThanOrEqualTo(now()));
    }
}
