<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnsureCanonicalHostTest extends TestCase
{
    use RefreshDatabase;

    public function test_apex_host_permanently_redirects_to_the_app_url_host(): void
    {
        config(['app.url' => 'https://www.apesnews.org.uk']);

        $response = $this->get('https://apesnews.org.uk/some/path?x=1');

        $response->assertRedirect('https://www.apesnews.org.uk/some/path?x=1');
        $this->assertSame(301, $response->status());
    }

    public function test_health_on_the_apex_is_not_redirected(): void
    {
        config(['app.url' => 'https://www.apesnews.org.uk']);

        $this->get('https://apesnews.org.uk/health')->assertOk();
    }

    public function test_local_herd_hosts_are_not_redirected(): void
    {
        config(['app.url' => 'https://www.apesnews.org.uk']);

        // *.test hosts are never redirected, even when APP_URL is production.
        $this->get('http://apes-newsroom.test/')->assertOk();
    }

    public function test_localhost_is_not_redirected_when_app_url_is_production(): void
    {
        config(['app.url' => 'https://www.apesnews.org.uk']);

        $this->get('http://localhost/')->assertOk();
    }
}
