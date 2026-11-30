<?php

namespace Tests\Feature\Auth;

use App\Exceptions\Auth\OidcValidationException;
use App\Services\Auth\CloudronOidcProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class CloudronOidcControllerTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION = [
        'cloudron_oidc_state' => 'expected-state',
        'cloudron_oidc_nonce' => 'expected-nonce',
        'cloudron_oidc_pkce' => 'expected-pkce',
    ];

    public function test_callback_is_denied_when_state_does_not_match(): void
    {
        $this->withSession(self::SESSION);

        $response = $this->get('/auth/cloudron/callback?state=wrong-state&code=abc');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_callback_is_denied_when_no_state_was_stored(): void
    {
        $response = $this->get('/auth/cloudron/callback?state=whatever&code=abc');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_callback_is_denied_when_the_nonce_or_pkce_code_is_missing_from_the_session(): void
    {
        $this->withSession(['cloudron_oidc_state' => 'expected-state']);

        $response = $this->get('/auth/cloudron/callback?state=expected-state&code=abc');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_callback_is_denied_when_no_authorization_code_is_returned(): void
    {
        $this->withSession(self::SESSION);

        $response = $this->get('/auth/cloudron/callback?state=expected-state');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_callback_is_denied_when_the_provider_returns_an_error(): void
    {
        $this->withSession(self::SESSION);

        $response = $this->get('/auth/cloudron/callback?state=expected-state&error=access_denied');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_an_identity_that_fails_validation_redirects_to_login_instead_of_erroring(): void
    {
        $provider = Mockery::mock(CloudronOidcProvider::class);
        $provider->shouldReceive('exchangeCodeForIdentity')
            ->andThrow(new OidcValidationException('ID token nonce does not match.'));
        $this->app->instance(CloudronOidcProvider::class, $provider);
        $this->withSession(self::SESSION);

        $response = $this->get('/auth/cloudron/callback?state=expected-state&code=abc');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_redirect_requests_the_groups_scope(): void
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

        $response = $this->get('/auth/cloudron/redirect');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertIsString($location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('openid email profile groups', $query['scope'] ?? null);
    }

    public function test_oidc_redirect_uri_comes_from_app_url(): void
    {
        config([
            'app.url' => 'https://www.apesnews.org.uk',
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

        $response = $this->get('https://www.apesnews.org.uk/auth/cloudron/redirect');

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertIsString($location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('https://www.apesnews.org.uk/auth/cloudron/callback', $query['redirect_uri'] ?? null);
    }
}
