<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

class DeployPreflightCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_preflight_reports_an_up_to_date_database_when_no_migrations_are_pending(): void
    {
        $command = Artisan::all()['deploy:preflight'];

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate:status', ['--pending' => true])
            ->andReturn(0);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn("\n   INFO  No pending migrations.  \n");

        $tester = new CommandTester($command);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('up to date', $tester->getDisplay());
        $this->assertStringContainsString('GD supports JPEG and WebP', $tester->getDisplay());
    }

    public function test_preflight_reports_when_migrations_are_pending(): void
    {
        $command = Artisan::all()['deploy:preflight'];

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate:status', ['--pending' => true])
            ->andReturn(0);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn("\n  2026_08_09_000000_create_example_table  Pending  \n");

        $tester = new CommandTester($command);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString(
            'pending migrations exist - deploy will run them',
            $tester->getDisplay()
        );
    }

    public function test_preflight_fails_when_oidc_discovery_lacks_groups_scope(): void
    {
        config([
            'services.cloudron_oidc.discovery_url' => 'https://my.cloudron.test/.well-known/openid-configuration',
        ]);
        Http::fake([
            'my.cloudron.test/*' => Http::response([
                'issuer' => 'https://my.cloudron.test',
                'scopes_supported' => ['openid', 'email', 'profile'],
            ]),
        ]);

        $command = Artisan::all()['deploy:preflight'];

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate:status', ['--pending' => true])
            ->andReturn(0);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn("\n   INFO  No pending migrations.  \n");

        $tester = new CommandTester($command);

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('oidc.groups_scope', $tester->getDisplay());
        $this->assertStringContainsString('does not include groups', $tester->getDisplay());
    }

    public function test_preflight_passes_when_oidc_discovery_includes_groups_scope(): void
    {
        config([
            'services.cloudron_oidc.discovery_url' => 'https://my.cloudron.test/.well-known/openid-configuration',
        ]);
        Http::fake([
            'my.cloudron.test/*' => Http::response([
                'issuer' => 'https://my.cloudron.test',
                'scopes_supported' => ['openid', 'email', 'profile', 'groups'],
            ]),
        ]);

        $command = Artisan::all()['deploy:preflight'];

        Artisan::shouldReceive('call')
            ->once()
            ->with('migrate:status', ['--pending' => true])
            ->andReturn(0);
        Artisan::shouldReceive('output')
            ->once()
            ->andReturn("\n   INFO  No pending migrations.  \n");

        $tester = new CommandTester($command);

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('scopes_supported includes groups', $tester->getDisplay());
    }
}
