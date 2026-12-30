<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ContactPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_page_renders_with_server_meta(): void
    {
        $this->withoutVite();

        $this->get('/contact')
            ->assertOk()
            ->assertSee('Contact us', false)
            ->assertSee(url('/contact'), false)
            ->assertInertia(fn (Assert $page) => $page->component('Contact/Show'));
    }
}
