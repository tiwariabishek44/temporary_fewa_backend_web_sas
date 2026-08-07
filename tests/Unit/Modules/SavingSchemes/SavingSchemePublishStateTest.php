<?php

namespace Tests\Unit\Modules\SavingSchemes;

use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SavingSchemePublishStateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_publishing_sets_published_at(): void
    {
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory(), 'category')->create([
            'is_published' => false,
            'published_at' => null,
        ]);

        $scheme->is_published = true;
        $scheme->syncPublishState();

        $this->assertNotNull($scheme->published_at);
    }

    public function test_unpublishing_clears_published_at(): void
    {
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory(), 'category')->create([
            'is_published' => true,
            'published_at' => now(),
        ]);

        $scheme->is_published = false;
        $scheme->syncPublishState();

        $this->assertNull($scheme->published_at);
    }
}
