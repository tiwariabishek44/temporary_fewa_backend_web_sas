<?php

namespace Tests\Feature\Api\V1;

use Database\Seeders\StaticPagesSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SitePagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StaticPagesSeeder::class);
    }

    public function test_about_endpoint_returns_content(): void
    {
        $response = $this->getJson('/api/v1/site/about');

        $response->assertOk()
            ->assertJsonPath('meta.page', 'about')
            ->assertJsonPath('data.banner.title', 'About Us')
            ->assertJsonStructure([
                'data' => [
                    'banner' => ['title', 'subtitle', 'image_url'],
                    'story' => ['title', 'body', 'image_url'],
                    'mottos',
                    'values',
                    'faqs',
                ],
                'meta' => ['page'],
                'error',
            ]);
    }

    public function test_privacy_endpoint_returns_sections(): void
    {
        $response = $this->getJson('/api/v1/site/privacy');

        $response->assertOk()
            ->assertJsonPath('meta.page', 'privacy')
            ->assertJsonCount(3, 'data.sections');
    }

    public function test_terms_endpoint_returns_sections(): void
    {
        $response = $this->getJson('/api/v1/site/terms');

        $response->assertOk()
            ->assertJsonPath('meta.page', 'terms')
            ->assertJsonStructure([
                'data' => [
                    'banner' => ['title', 'subtitle', 'image_url'],
                    'sections',
                ],
                'meta' => ['page'],
                'error',
            ]);
    }

    public function test_contact_endpoint_returns_form_and_map(): void
    {
        $response = $this->getJson('/api/v1/site/contact');

        $response->assertOk()
            ->assertJsonPath('meta.page', 'contact')
            ->assertJsonStructure([
                'data' => [
                    'banner' => ['title', 'subtitle', 'image_url'],
                    'intro' => ['title', 'body'],
                    'details',
                    'form' => ['heading', 'description', 'success_message', 'fields', 'endpoint'],
                    'map' => ['latitude', 'longitude', 'zoom', 'embed_url', 'is_enabled'],
                ],
            ]);

        $response->assertJsonPath('data.map.is_enabled', true);

        $embedUrl = $response->json('data.map.embed_url');
        self::assertNotNull($embedUrl);
        self::assertStringContainsString('&z=', $embedUrl);
    }

    public function test_contact_message_endpoint_stores_submission(): void
    {
        $payload = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'message' => 'Looking forward to joining the association.',
        ];

        $response = $this->postJson('/api/v1/site/contact/messages', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.message', trans('cms.contact.api_thank_you'));

        $this->assertDatabaseHas('contact_messages', [
            'email' => 'test@example.com',
            'message' => 'Looking forward to joining the association.',
        ]);
    }
}
