<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\User;
use App\Services\Auth\LdapGroupLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ReconcileStaffRolesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_revokes_stale_staff_sessions_without_calling_ldap(): void
    {
        $stale = User::factory()->staff()->create([
            'directory_checked_at' => now()->subHours(25),
        ]);
        $fresh = User::factory()->staff()->create([
            'directory_checked_at' => now()->subHours(1),
        ]);
        $epoch = $stale->auth_epoch;

        $lookup = Mockery::mock(LdapGroupLookup::class);
        $lookup->shouldNotReceive('groupsForEmail');
        $this->app->instance(LdapGroupLookup::class, $lookup);

        $this->artisan('staff:reconcile-roles')->assertSuccessful();

        $this->assertSame($epoch + 1, $stale->fresh()->auth_epoch);
        $this->assertSame(0, $fresh->fresh()->auth_epoch);
        $this->assertSame(Role::Staff, $stale->fresh()->role);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'staff.session_revoked',
            'subject_id' => $stale->id,
        ]);
    }

    public function test_command_revokes_stale_admin_sessions(): void
    {
        $admin = User::factory()->admin()->create([
            'directory_checked_at' => now()->subDay(),
        ]);
        $epoch = $admin->auth_epoch;

        $this->artisan('staff:reconcile-roles')->assertSuccessful();

        $this->assertSame($epoch + 1, $admin->fresh()->auth_epoch);
        $this->assertSame(Role::Admin, $admin->fresh()->role);
    }

    public function test_command_treats_a_null_directory_check_as_stale(): void
    {
        $staff = User::factory()->staff()->create([
            'directory_checked_at' => null,
        ]);
        $epoch = $staff->auth_epoch;

        $this->artisan('staff:reconcile-roles')->assertSuccessful();

        $this->assertSame($epoch + 1, $staff->fresh()->auth_epoch);
    }

    public function test_command_does_not_touch_public_users(): void
    {
        $member = User::factory()->create([
            'directory_checked_at' => null,
            'auth_epoch' => 0,
        ]);

        $this->artisan('staff:reconcile-roles')->assertSuccessful();

        $this->assertSame(0, $member->fresh()->auth_epoch);
        $this->assertSame(Role::Public, $member->fresh()->role);
    }
}
