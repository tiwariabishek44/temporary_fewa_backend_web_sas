<?php

namespace Tests\Feature\Services;

use App\Models\ServiceFieldDefinition;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ServiceFieldDefinitionCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_allowed_calendars_casts_to_array_and_persists(): void
    {
        $def = ServiceFieldDefinition::create([
            'key' => 'appointment_date',
            'label_en' => 'Appointment Date',
            'type' => 'date',
            'options' => null,
            'required' => false,
            'is_default' => false,
            'sort_order' => 0,
            'allowed_calendars' => ['ad', 'bs'],
        ]);

        $fresh = $def->fresh();

        $this->assertIsArray($fresh->allowed_calendars);
        $this->assertSame(['ad', 'bs'], $fresh->allowed_calendars);
    }

    public function test_allowed_calendars_defaults_to_null_when_omitted(): void
    {
        $def = ServiceFieldDefinition::create([
            'key' => 'dob',
            'label_en' => 'Date of Birth',
            'type' => 'date',
            'required' => false,
            'is_default' => false,
            'sort_order' => 0,
        ]);

        $this->assertNull($def->fresh()->allowed_calendars);
    }
}
