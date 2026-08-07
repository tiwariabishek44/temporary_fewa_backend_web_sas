<?php

namespace Tests\Unit\Models;

use App\Models\AnnouncementBanner;
use Carbon\Carbon;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for AnnouncementBanner model — especially the scopeLive() logic.
 */
class AnnouncementBannerTest extends TestCase
{
    use RefreshDatabase;

    // ── scopeLive ─────────────────────────────────────────────────────────

    public function test_scope_live_excludes_inactive(): void
    {
        AnnouncementBanner::factory()->create(['is_active' => false]);

        $this->assertCount(0, AnnouncementBanner::live()->get());
    }

    public function test_scope_live_includes_active_with_no_window(): void
    {
        AnnouncementBanner::factory()->create([
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => null,
        ]);

        $this->assertCount(1, AnnouncementBanner::live()->get());
    }

    public function test_scope_live_excludes_not_yet_started(): void
    {
        AnnouncementBanner::factory()->create([
            'is_active' => true,
            'starts_at' => now()->addHour(),
            'ends_at' => null,
        ]);

        $this->assertCount(0, AnnouncementBanner::live()->get());
    }

    public function test_scope_live_excludes_already_ended(): void
    {
        AnnouncementBanner::factory()->create([
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => now()->subHour(),
        ]);

        $this->assertCount(0, AnnouncementBanner::live()->get());
    }

    public function test_scope_live_includes_within_window(): void
    {
        AnnouncementBanner::factory()->create([
            'is_active' => true,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
        ]);

        $this->assertCount(1, AnnouncementBanner::live()->get());
    }

    public function test_scope_live_respects_custom_when(): void
    {
        $future = Carbon::parse('2030-01-01');
        AnnouncementBanner::factory()->create([
            'is_active' => true,
            'starts_at' => Carbon::parse('2029-12-01'),
            'ends_at' => Carbon::parse('2030-02-01'),
        ]);

        // At $future: inside window → live
        $this->assertCount(1, AnnouncementBanner::live($future)->get());

        // After window: not live
        $after = Carbon::parse('2030-03-01');
        $this->assertCount(0, AnnouncementBanner::live($after)->get());
    }

    public function test_scope_live_open_start_bound(): void
    {
        // starts_at = null means "from the beginning of time"
        AnnouncementBanner::factory()->create([
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => now()->addDay(),
        ]);

        $this->assertCount(1, AnnouncementBanner::live()->get());
    }

    public function test_scope_live_open_end_bound(): void
    {
        // ends_at = null means "forever"
        AnnouncementBanner::factory()->create([
            'is_active' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => null,
        ]);

        $this->assertCount(1, AnnouncementBanner::live()->get());
    }
}
