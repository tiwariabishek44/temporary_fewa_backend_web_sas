<?php

namespace Tests\Feature\Api\V1\PressReleases;

use App\Models\PressRelease;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PressReleaseShowApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_returns_detail_with_contact_and_source(): void
    {
        $pr = PressRelease::factory()->published()->create([
            'source_organization_en' => 'ACME Corp',
            'source_organization_ne' => 'एसीएमई कर्प',
            'contact_name' => 'John Doe',
            'contact_email' => 'john@acme.test',
            'contact_phone' => '+977-1234567',
        ]);

        $response = $this->getJson('/api/v1/press-releases/'.$pr->slug);

        $response->assertOk()
            ->assertJsonPath('data.slug', $pr->slug)
            ->assertJsonPath('data.source_organization', 'ACME Corp')
            ->assertJsonPath('data.contact.name', 'John Doe')
            ->assertJsonPath('data.contact.email', 'john@acme.test')
            ->assertJsonPath('data.contact.phone', '+977-1234567');
    }

    public function test_show_returns_404_for_unpublished(): void
    {
        $pr = PressRelease::factory()->create([
            'publish_status' => 'draft',
        ]);

        $response = $this->getJson('/api/v1/press-releases/'.$pr->slug);

        $response->assertNotFound();
    }

    public function test_show_by_id_works(): void
    {
        $pr = PressRelease::factory()->published()->create();

        $response = $this->getJson('/api/v1/press-releases/'.$pr->id);

        $response->assertOk()
            ->assertJsonPath('data.id', $pr->id);
    }

    public function test_show_includes_all_locales_when_requested(): void
    {
        $pr = PressRelease::factory()->published()->create([
            'title_ne' => 'नेपाली शीर्षक',
            'source_organization_ne' => 'नेपाली संस्था',
        ]);

        $response = $this->getJson('/api/v1/press-releases/'.$pr->slug.'?include_all_locales=1');

        $response->assertOk()
            ->assertJsonPath('data.title_all_locales.ne', 'नेपाली शीर्षक')
            ->assertJsonPath('data.source_organization_all_locales.ne', 'नेपाली संस्था');
    }
}
