<?php

namespace Tests\Feature\Forms;

use App\Http\Controllers\Web\FormLocationController;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 11 — public location-cascade JSON endpoints.
 *
 * As with PublicFormTest, live HTTP dispatch of the tenant-web public routes
 * 404s without a bound tenant domain, so routing is asserted against the route
 * collection and the controller is exercised directly. The JSON contract is
 * `{items: [{id, name}]}` with the name localized to the current locale.
 */
class FormLocationTest extends TestCase
{
    use RefreshDatabase;

    private function controller(): FormLocationController
    {
        return app(FormLocationController::class);
    }

    private function route(string $name): RoutingRoute
    {
        $route = Route::getRoutes()->getByName($name);
        $this->assertNotNull($route, "Route [{$name}] should be registered.");

        return $route;
    }

    public function test_cascade_routes_are_registered_module_gated_and_throttled(): void
    {
        foreach (['public.forms.locations.districts', 'public.forms.locations.local-levels'] as $name) {
            $mw = $this->route($name)->gatherMiddleware();
            $this->assertContains('module:form_generator', $mw);
            $this->assertContains('throttle:60,1', $mw);
        }
    }

    public function test_districts_returns_localized_items_for_a_province(): void
    {
        $province = Province::query()->create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);
        $other = Province::query()->create(['name_en' => 'Gandaki', 'name_ne' => 'गण्डकी', 'is_active' => true]);

        $d1 = District::query()->create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'name_ne' => 'काठमाडौं', 'is_active' => true]);
        District::query()->create(['province_id' => $other->id, 'name_en' => 'Kaski', 'name_ne' => 'कास्की', 'is_active' => true]);

        $request = Request::create('/forms/locations/districts', 'GET', ['province' => $province->id]);
        $response = $this->controller()->districts($request);

        $payload = $response->getData(true);
        $this->assertArrayHasKey('items', $payload);
        $this->assertCount(1, $payload['items']);
        $this->assertSame($d1->id, $payload['items'][0]['id']);
        $this->assertSame('Kathmandu', $payload['items'][0]['name']);   // default locale = en
    }

    public function test_districts_returns_empty_for_missing_province(): void
    {
        $request = Request::create('/forms/locations/districts', 'GET', []);
        $response = $this->controller()->districts($request);

        $this->assertSame(['items' => []], $response->getData(true));
    }

    public function test_local_levels_returns_items_for_a_district(): void
    {
        $province = Province::query()->create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::query()->create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'is_active' => true]);
        $ll = LocalLevel::query()->create([
            'district_id' => $district->id, 'name_en' => 'Kathmandu Metropolitan', 'name_ne' => 'काठमाडौं महानगरपालिका',
            'type' => 'metropolitan', 'is_active' => true,
        ]);

        $request = Request::create('/forms/locations/local-levels', 'GET', ['district' => $district->id]);
        $response = $this->controller()->localLevels($request);

        $payload = $response->getData(true);
        $this->assertCount(1, $payload['items']);
        $this->assertSame($ll->id, $payload['items'][0]['id']);
        $this->assertSame('Kathmandu Metropolitan', $payload['items'][0]['name']);
    }

    public function test_localized_name_falls_back_to_english_when_nepali_missing(): void
    {
        app()->setLocale('ne');

        $province = Province::query()->create(['name_en' => 'Bagmati', 'name_ne' => null, 'is_active' => true]);
        $district = District::query()->create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'name_ne' => null, 'is_active' => true]);

        $request = Request::create('/forms/locations/districts', 'GET', ['province' => $province->id]);
        $response = $this->controller()->districts($request);

        // No Nepali name → falls back to English.
        $this->assertSame('Kathmandu', $response->getData(true)['items'][0]['name']);
    }
}
