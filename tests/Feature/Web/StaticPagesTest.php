<?php

namespace Tests\Feature\Web;

use Database\Seeders\StaticPagesSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class StaticPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StaticPagesSeeder::class);
    }

    public function test_about_page_renders_successfully(): void
    {
        $this->get('/about')
            ->assertOk()
            ->assertSee('Our Story');
    }

    public function test_privacy_policy_url_redirects_to_legal_surface(): void
    {
        // The legacy CMS /privacy-policy URL now 301-redirects to the
        // superadmin-authored /legal/* surface (the single source of truth).
        $this->get('/privacy-policy')
            ->assertStatus(301)
            ->assertRedirect(route('public.legal.privacy-policy'));
    }

    public function test_terms_url_redirects_to_legal_surface(): void
    {
        $this->get('/terms-and-conditions')
            ->assertStatus(301)
            ->assertRedirect(route('public.legal.terms-and-conditions'));
    }

    public function test_contact_form_submits_and_persists_message(): void
    {
        $response = $this->post('/contact', [
            'name' => 'Visitor',
            'email' => 'visitor@example.com',
            'message' => 'Hello from the web form.',
        ]);

        $response->assertRedirect(route('public.contact'));
        $response->assertSessionHas('status');

        $this->assertDatabaseHas('contact_messages', [
            'email' => 'visitor@example.com',
            'message' => 'Hello from the web form.',
        ]);
    }
}
