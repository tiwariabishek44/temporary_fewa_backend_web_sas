<?php

namespace Tests\Feature\Medicines;

use App\Http\Controllers\Api\V1\Medicines\MedicineController;
use App\Http\Controllers\Frontend\MedicinesPageController;
use App\Models\Medicine;
use App\Services\Medicines\MedicineSearchService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Drafts (is_active=false / incomplete) must never leak to the mobile API or
 * the public website. Tenant-API HTTP routes 404 locally (no tenant context),
 * so we exercise the controller actions / search service directly.
 */
class DraftExclusionTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_index_excludes_drafts(): void
    {
        Medicine::factory()->create(['name' => 'Active Med', 'is_active' => true]);
        Medicine::factory()->create(['name' => 'Draft Med', 'is_active' => false]);

        $response = app(MedicineController::class)->index(Request::create('/api/v1/medicines', 'GET'));
        $payload = $response->getData(true);
        $names = array_column($payload['data']['items'], 'name');

        $this->assertContains('Active Med', $names);
        $this->assertNotContains('Draft Med', $names);
    }

    public function test_api_search_excludes_drafts(): void
    {
        Medicine::factory()->create(['name' => 'Zinacef Active', 'is_active' => true]);
        Medicine::factory()->create(['name' => 'Zinacef Draft', 'is_active' => false]);

        $items = app(MedicineSearchService::class)->search('Zinacef');
        $names = $items->pluck('name')->all();

        $this->assertContains('Zinacef Active', $names);
        $this->assertNotContains('Zinacef Draft', $names);
    }

    public function test_api_show_404s_for_a_draft(): void
    {
        $draft = Medicine::factory()->create(['is_active' => false, 'slug' => 'secret-draft']);

        $this->expectException(ModelNotFoundException::class);

        app(MedicineController::class)->show($draft->slug);
    }

    public function test_public_frontend_index_excludes_drafts(): void
    {
        Medicine::factory()->create(['name' => 'Public Active', 'is_active' => true]);
        Medicine::factory()->create(['name' => 'Public Draft', 'is_active' => false]);

        $view = app(MedicinesPageController::class)->index(Request::create('/medicines', 'GET'));
        $names = $view->getData()['medicines']->pluck('name')->all();

        $this->assertContains('Public Active', $names);
        $this->assertNotContains('Public Draft', $names);
    }

    public function test_public_frontend_show_404s_for_a_draft(): void
    {
        $draft = Medicine::factory()->create(['is_active' => false, 'slug' => 'public-secret-draft']);

        $this->expectException(ModelNotFoundException::class);

        app(MedicinesPageController::class)->show($draft->slug);
    }

    // ---------------------------------------------------------------------
    // 2026-07-14: `is_active` alone is no longer the visibility gate. Brands
    // are moderated (draft/pending/published/rejected), and a member's PENDING
    // submission is is_active=true — so a read path that still filtered on
    // is_active only would publish unmoderated content the moment Track D's
    // submission flow lands. scopePublished() checks BOTH.
    // ---------------------------------------------------------------------

    public function test_api_index_excludes_pending_and_rejected_brands_even_when_active(): void
    {
        Medicine::factory()->create(['name' => 'Published Brand']);
        Medicine::factory()->pending()->create(['name' => 'Pending Brand', 'is_active' => true]);
        Medicine::factory()->rejected()->create(['name' => 'Rejected Brand', 'is_active' => true]);

        $response = app(MedicineController::class)->index(Request::create('/api/v1/medicines', 'GET'));
        $names = array_column($response->getData(true)['data']['items'], 'name');

        $this->assertContains('Published Brand', $names);
        $this->assertNotContains('Pending Brand', $names);
        $this->assertNotContains('Rejected Brand', $names);
    }

    public function test_search_excludes_a_pending_brand_even_when_active(): void
    {
        Medicine::factory()->create(['name' => 'Ceftum Published']);
        Medicine::factory()->pending()->create(['name' => 'Ceftum Pending', 'is_active' => true]);

        $names = app(MedicineSearchService::class)->search('Ceftum')->pluck('name')->all();

        $this->assertContains('Ceftum Published', $names);
        $this->assertNotContains('Ceftum Pending', $names);
    }

    public function test_public_frontend_show_404s_for_a_pending_brand(): void
    {
        $pending = Medicine::factory()->pending()->create([
            'is_active' => true,
            'slug' => 'awaiting-moderation',
        ]);

        $this->expectException(ModelNotFoundException::class);

        app(MedicinesPageController::class)->show($pending->slug);
    }

    /**
     * The migration's backfill: every medicine that already existed must come
     * out the other side as published/admin, or the whole catalog would vanish
     * from the public site the moment scopePublished() landed.
     *
     * MedicineFactory's default encodes the same guarantee, which is what keeps
     * every pre-v2 test in this suite meaning what it used to mean.
     */
    public function test_an_existing_medicine_defaults_to_published_admin(): void
    {
        $medicine = Medicine::factory()->create(['name' => 'Legacy Brand']);

        $this->assertSame(Medicine::STATUS_PUBLISHED, $medicine->status);
        $this->assertSame(Medicine::SOURCE_ADMIN, $medicine->source);
        $this->assertTrue($medicine->isPublished());

        $view = app(MedicinesPageController::class)->index(Request::create('/medicines', 'GET'));
        $names = $view->getData()['medicines']->pluck('name')->all();

        $this->assertContains('Legacy Brand', $names);
    }
}
