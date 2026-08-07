<?php

namespace Tests\Feature\Services;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ServiceModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_belongs_to_category_and_casts_custom_fields(): void
    {
        $cat = ServiceCategory::create(['name_en' => 'General', 'sort_order' => 10, 'is_active' => true]);
        $svc = Service::create([
            'service_category_id' => $cat->id,
            'custom_fields' => ['title_en' => 'Passport Help', 'fees' => 500],
            'is_example' => false,
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $this->assertSame($cat->id, $svc->category->id);
        $this->assertIsArray($svc->fresh()->custom_fields);
        $this->assertSame('Passport Help', $svc->fresh()->custom_fields['title_en']);
        $this->assertSame('Passport Help', $svc->displayTitle());
    }

    public function test_display_title_falls_back_to_service_id_when_custom_fields_absent(): void
    {
        $svc = Service::create([
            'service_category_id' => null,
            'custom_fields' => null,
            'is_example' => false,
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $this->assertStringStartsWith('Service #', $svc->displayTitle());

        // Also verify empty array produces the same fallback.
        $svc->custom_fields = [];
        $svc->save();
        $this->assertStringStartsWith('Service #', $svc->fresh()->displayTitle());
    }

    public function test_field_definition_casts_options_and_flags(): void
    {
        $def = ServiceFieldDefinition::create([
            'key' => 'priority', 'label_en' => 'Priority', 'type' => 'select',
            'options' => [['value' => 'high', 'label_en' => 'High'], ['value' => 'low', 'label_en' => 'Low']],
            'required' => true, 'is_default' => false, 'sort_order' => 100,
        ]);
        $this->assertIsArray($def->fresh()->options);
        $this->assertTrue($def->fresh()->required);
        $this->assertContains('select', ServiceFieldDefinition::TYPES);
    }
}
