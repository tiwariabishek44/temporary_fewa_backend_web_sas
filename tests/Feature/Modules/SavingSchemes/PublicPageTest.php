<?php

namespace Tests\Feature\Modules\SavingSchemes;

use App\Http\Controllers\Web\SavingSchemesPublicController;
use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PublicPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_index_view_lists_only_published_active(): void
    {
        $cat = SavingSchemeCategory::factory()->create();
        $shown = SavingScheme::factory()->for($cat, 'category')->create(['is_published' => true, 'status' => 'active']);
        $hidden = SavingScheme::factory()->for($cat, 'category')->create(['is_published' => true, 'status' => 'draft']);

        $view = (new SavingSchemesPublicController)->index(new Request);
        $schemes = $view->getData()['schemes'];

        $this->assertTrue($schemes->contains('id', $shown->id));
        $this->assertFalse($schemes->contains('id', $hidden->id));
    }

    public function test_show_view_renders_published_scheme(): void
    {
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory(), 'category')->create(['is_published' => true, 'status' => 'active']);

        $view = (new SavingSchemesPublicController)->show($scheme->id);

        $this->assertSame($scheme->id, $view->getData()['scheme']->id);
    }

    public function test_show_404_for_draft(): void
    {
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory(), 'category')->create(['is_published' => false]);

        $this->expectException(NotFoundHttpException::class);
        (new SavingSchemesPublicController)->show($scheme->id);
    }

    public function test_index_passes_active_categories(): void
    {
        SavingSchemeCategory::factory()->create(['is_active' => true]);
        SavingSchemeCategory::factory()->create(['is_active' => false]);

        $view = (new SavingSchemesPublicController)->index(new Request);

        $this->assertCount(1, $view->getData()['categories']);
    }
}
