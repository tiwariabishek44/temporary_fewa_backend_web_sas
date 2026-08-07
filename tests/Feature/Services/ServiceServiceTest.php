<?php
// tests/Feature/Services/ServiceServiceTest.php
namespace Tests\Feature\Services;

use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;
use App\Services\Services\ServiceService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ServiceServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_persists_known_fields_drops_unknown_and_coerces_types(): void
    {
        ServiceFieldDefinition::create(['key' => 'title_en', 'label_en' => 'Title', 'type' => 'text', 'required' => true, 'is_default' => true, 'sort_order' => 10]);
        ServiceFieldDefinition::create(['key' => 'fees', 'label_en' => 'Fees', 'type' => 'number', 'is_default' => true, 'sort_order' => 20]);
        ServiceFieldDefinition::create(['key' => 'free', 'label_en' => 'Free?', 'type' => 'boolean', 'is_default' => false, 'sort_order' => 30]);
        $cat = ServiceCategory::create(['name_en' => 'General', 'sort_order' => 0, 'is_active' => true]);

        $svc = (new ServiceService())->save([
            'service_category_id' => $cat->id,
            'custom_fields' => ['title_en' => '  Passport  ', 'fees' => '500', 'free' => '1', 'evil' => 'x'],
        ]);

        $cf = $svc->fresh()->custom_fields;
        $this->assertSame('Passport', $cf['title_en']);       // trimmed string
        $this->assertSame(500.0, $cf['fees']);                 // numeric coerced
        $this->assertTrue($cf['free']);                        // boolean coerced
        $this->assertArrayNotHasKey('evil', $cf);              // unknown key dropped
        $this->assertSame($cat->id, $svc->service_category_id);
    }

    public function test_rules_include_category_and_field_rules(): void
    {
        ServiceFieldDefinition::create(['key' => 'title_en', 'label_en' => 'Title', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        $rules = (new ServiceService())->rules();
        $this->assertArrayHasKey('service_category_id', $rules);
        $this->assertArrayHasKey('custom_fields.title_en', $rules);
    }
}
