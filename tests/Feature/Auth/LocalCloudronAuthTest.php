<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class LocalCloudronAuthTest extends TestCase
{
    use RefreshDatabase;

    private function asLocal(): void
    {
        $this->app['env'] = 'local';
        config(['services.cloudron_oidc.discovery_url' => 'https://cloudron.example/.well-known/openid-configuration']);
    }

    public function test_cloudron_routes_return_404_when_app_env_is_local(): void
    {
        $this->asLocal();

        $this->get('/auth/cloudron/redirect')->assertNotFound();
        $this->get('/auth/cloudron/callback')->assertNotFound();

        $staff = User::factory()->staff()->create();
        $this->actingAs($staff)->get('/account/confirm-identity/sso')->assertNotFound();
    }

    public function test_login_page_hides_cloudron_button_locally_even_when_oidc_is_configured(): void
    {
        $this->asLocal();

        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Auth/Login')
                ->where('staffLoginUrl', null)
            );
    }

    public function test_cloudron_routes_work_outside_local_when_oidc_is_configured(): void
    {
        config([
            'services.cloudron_oidc.discovery_url' => 'https://sso.test/.well-known/openid-configuration',
            'services.cloudron_oidc.issuer' => 'https://sso.test',
            'services.cloudron_oidc.client_id' => 'newsroom-client',
            'services.cloudron_oidc.client_secret' => 'client-secret',
        ]);

        Http::fake([
            'https://sso.test/.well-known/openid-configuration' => Http::response([
                'issuer' => 'https://sso.test',
                'authorization_endpoint' => 'https://sso.test/auth',
                'token_endpoint' => 'https://sso.test/token',
                'userinfo_endpoint' => 'https://sso.test/me',
                'jwks_uri' => 'https://sso.test/jwks',
            ]),
        ]);

        $this->get('/auth/cloudron/redirect')->assertRedirect();
    }
}
