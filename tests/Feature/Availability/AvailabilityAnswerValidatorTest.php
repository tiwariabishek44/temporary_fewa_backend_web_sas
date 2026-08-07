<?php

namespace Tests\Feature\Availability;

use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Support\Availability\AvailabilityAnswerValidator;
use Illuminate\Support\Facades\Validator;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityAnswerValidatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_required_text_field_yields_required_string_rules(): void
    {
        $network = AvailabilityNetwork::factory()->create();
        AvailabilityNetworkField::factory()->create([
            'network_id' => $network->id,
            'key' => 'batch_no',
            'type' => 'text',
            'is_required' => true,
            'sort_order' => 10,
        ]);

        $rules = (new AvailabilityAnswerValidator)->rules($network->fresh());

        $this->assertArrayHasKey('custom_fields.batch_no', $rules);
        $this->assertContains('required', $rules['custom_fields.batch_no']);
        $this->assertContains('string', $rules['custom_fields.batch_no']);
    }

    public function test_optional_select_field_yields_nullable_and_in_rule(): void
    {
        $network = AvailabilityNetwork::factory()->create();
        AvailabilityNetworkField::factory()->create([
            'network_id' => $network->id,
            'key' => 'pack',
            'type' => 'select',
            'is_required' => false,
            'sort_order' => 20,
            'options_json' => [
                ['value' => 'a', 'label_en' => 'A'],
                ['value' => 'b', 'label_en' => 'B'],
            ],
        ]);

        $rules = (new AvailabilityAnswerValidator)->rules($network->fresh());

        $this->assertArrayHasKey('custom_fields.pack', $rules);
        $this->assertContains('nullable', $rules['custom_fields.pack']);

        // Assert the In rule actually accepts 'a'/'b' and rejects an unknown value,
        // rather than asserting on the rule object's internal shape.
        $passing = Validator::make(['custom_fields' => ['pack' => 'a']], $rules);
        $this->assertFalse($passing->fails());

        $failing = Validator::make(['custom_fields' => ['pack' => 'z']], $rules);
        $this->assertTrue($failing->fails());
    }
}
