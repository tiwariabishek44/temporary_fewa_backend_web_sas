<?php

namespace Tests\Feature\Api\V1\Announcements;

use App\Models\AnnouncementBanner;
use App\Models\AppSetting;
use App\Models\File;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AnnouncementApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The test host (localhost) is listed in tenancy.central_domains.
        // Bypass the tenancy guards so routes are accessible without a real
        // tenant domain — same pattern used by LegalApiTest, TrainingApiTest etc.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    // ── Module-gating ─────────────────────────────────────────────────

    public function test_returns_403_when_module_disabled(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.announcement_banner'],
            ['value_bool' => false]
        );
        Settings::flushCache();

        $this->getJson('/api/v1/announcements')
            ->assertStatus(403);
    }

    private function enableModule(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.announcement_banner'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    // ── Happy-path ────────────────────────────────────────────────────

    public function test_returns_live_announcements_ordered_by_display_order(): void
    {
        Storage::fake('public');
        $this->enableModule();

        $imageFile = $this->makePublicFile('announcements/banner.jpg', 'image/jpeg');
        $pdfFile = $this->makePublicFile('announcements/doc.pdf', 'application/pdf');

        // Banner with order 2 (should be second)
        $second = AnnouncementBanner::factory()->create([
            'is_active' => true,
            'display_order' => 2,
            'starts_at' => null,
            'ends_at' => null,
            'image_file_id' => $imageFile->id,
            'link_url' => 'https://example.com',
        ]);

        // Banner with order 1 (should be first)
        $first = AnnouncementBanner::factory()->create([
            'is_active' => true,
            'display_order' => 1,
            'starts_at' => null,
            'ends_at' => null,
            'pdf_file_id' => $pdfFile->id,
        ]);

        $response = $this->getJson('/api/v1/announcements');

        $response->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $first->id)
            ->assertJsonPath('data.items.1.id', $second->id)
            ->assertJsonPath('data.items.0.pdf_url', Storage::disk('public')->url($pdfFile->path))
            ->assertJsonPath('data.items.0.image_url', null)
            ->assertJsonPath('data.items.1.image_url', Storage::disk('public')->url($imageFile->path))
            ->assertJsonPath('data.items.1.link_url', 'https://example.com')
            ->assertJsonStructure([
                'data' => [
                    'items' => [
                        '*' => ['id', 'title', 'image_url', 'pdf_url', 'link_url', 'display_order'],
                    ],
                ],
                'meta' => ['count'],
            ]);
    }

    public function test_excludes_inactive_banners(): void
    {
        $this->enableModule();

        AnnouncementBanner::factory()->create(['is_active' => false]);
        AnnouncementBanner::factory()->create(['is_active' => true]);

        $this->getJson('/api/v1/announcements')
            ->assertOk()
            ->assertJsonCount(1, 'data.items');
    }

    public function test_excludes_expired_banners(): void
    {
        $this->enableModule();

        AnnouncementBanner::factory()->create([
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => now()->subHour(),
        ]);

        $this->getJson('/api/v1/announcements')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_excludes_not_yet_started_banners(): void
    {
        $this->enableModule();

        AnnouncementBanner::factory()->create([
            'is_active' => true,
            'starts_at' => now()->addHour(),
            'ends_at' => null,
        ]);

        $this->getJson('/api/v1/announcements')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }

    public function test_returns_empty_items_when_no_live_banners(): void
    {
        $this->enableModule();

        $this->getJson('/api/v1/announcements')
            ->assertOk()
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('meta.count', 0);
    }

    // ── Helpers ───────────────────────────────────────────────────────

    private function makePublicFile(string $path, string $mime): File
    {
        Storage::disk('public')->put($path, 'fake-content');

        return File::query()->create([
            'disk' => 'public',
            'path' => $path,
            'original_name' => basename($path),
            'mime_type' => $mime,
            'size' => 12,
            'scope' => 'public',
            'collection' => 'announcements',
        ]);
    }
}
