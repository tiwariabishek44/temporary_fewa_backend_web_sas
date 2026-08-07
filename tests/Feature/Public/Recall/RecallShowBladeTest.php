<?php

namespace Tests\Feature\Public\Recall;

use App\Http\Middleware\CheckModuleEnabled;
use App\Models\AppSetting;
use App\Models\RecallItem;
use App\Models\RecallNotice;
use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Auth\Middleware\Authenticate;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class RecallShowBladeTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        // The public recall routes are (currently) nested inside the auth:admin
        // route group. Bypass all tenancy + module + auth guards for these
        // blade-rendering tests, matching the pattern used across other
        // Livewire page tests (e.g. Admin\Recall\IndexPageTest).
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            CheckModuleEnabled::class,
            Authenticate::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.recall_reporting'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        AppSetting::query()->updateOrCreate(
            ['key' => 'recall.audience_scope'],
            ['value_string' => 'registered', 'value_int' => null, 'value_bool' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_recall_show_renders_manufacturer_name(): void
    {
        $this->actingAs(User::factory()->create(), 'web');

        $notice = RecallNotice::factory()->published()->create([
            'title_en' => 'Test Recall Notice',
        ]);

        RecallItem::factory()->create([
            'recall_notice_id' => $notice->id,
            'manufacturer_name' => 'Acme Pharma Ltd',
            'exp_date' => '2026-12-31',
        ]);

        $response = $this->get(route('public.recalls.show', $notice));

        $response->assertOk();
        $response->assertSee('Acme Pharma Ltd', false);
    }

    public function test_recall_show_renders_expiry_date(): void
    {
        $this->actingAs(User::factory()->create(), 'web');

        $notice = RecallNotice::factory()->published()->create([
            'title_en' => 'Expiry Recall Notice',
        ]);

        RecallItem::factory()->create([
            'recall_notice_id' => $notice->id,
            'exp_date' => '2026-06-15',
            'manufacturer_name' => 'Test Manufacturer',
        ]);

        $response = $this->get(route('public.recalls.show', $notice));

        $response->assertOk();
        $response->assertSee('15 Jun 2026', false);
    }

    public function test_recall_show_does_not_render_stale_column_names(): void
    {
        $this->actingAs(User::factory()->create(), 'web');

        $notice = RecallNotice::factory()->published()->create();
        RecallItem::factory()->create([
            'recall_notice_id' => $notice->id,
            'manufacturer_name' => 'Reliable Pharma',
        ]);

        $response = $this->get(route('public.recalls.show', $notice));

        $response->assertOk();
        // The old wrong property accesses would render empty or throw; ensure
        // neither a PHP error occurs nor an empty dash in place of manufacturer.
        $response->assertSee('Reliable Pharma', false);
        $response->assertDontSee('$item->manufacturer', false);
        $response->assertDontSee('$item->expiry_date', false);
    }
}
