<?php

namespace Tests\Feature\Professionals;

use App\Models\ProfessionalFieldDefinition;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ProfessionalFieldDefinitionCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
    }

    public function test_allowed_calendars_is_stored_and_cast_as_array(): void
    {
        $field = ProfessionalFieldDefinition::factory()->create([
            'type' => 'date',
            'allowed_calendars' => ['ad', 'bs'],
        ]);

        $reloaded = ProfessionalFieldDefinition::find($field->id);

        $this->assertSame(['ad', 'bs'], $reloaded->allowed_calendars);
    }

    public function test_allowed_calendars_defaults_to_null(): void
    {
        $field = ProfessionalFieldDefinition::factory()->create([
            'type' => 'date',
        ]);

        $reloaded = ProfessionalFieldDefinition::find($field->id);

        $this->assertNull($reloaded->allowed_calendars);
    }
}
