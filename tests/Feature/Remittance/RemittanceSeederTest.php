<?php

namespace Tests\Feature\Remittance;

use App\Models\RemittanceEntry;
use App\Models\RemittanceFieldDefinition;
use App\Models\RemittancePage;
use App\Services\Remittance\RemittanceSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemittanceSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_creates_page_defs_entry_defs_singleton_and_examples(): void
    {
        (new RemittanceSeeder)->seed();

        // 10 page-scope + 8 entry-scope definitions.
        $this->assertSame(10, RemittanceFieldDefinition::where('scope', 'page')->count());
        $this->assertSame(8, RemittanceFieldDefinition::where('scope', 'entry')->count());

        // Page singleton exists, id=1, with seeded content.
        $this->assertSame(1, RemittancePage::count());
        $page = RemittancePage::singleton();
        $this->assertSame(1, $page->id);
        $this->assertSame('Remittance Services', $page->custom_fields['intro_title_en']);
        $this->assertSame('रेमिट्यान्स सेवाहरू', $page->custom_fields['intro_title_ne']);
        $this->assertSame('मायादेवी ६, शिवपुर, रुपन्देही', $page->custom_fields['address_ne']);
        $this->assertArrayHasKey('note_ne', $page->custom_fields);

        // 8 demo provider entries, all marked is_example.
        $this->assertSame(8, RemittanceEntry::where('is_example', true)->count());
        $this->assertSame(8, RemittanceEntry::count());

        // Spot-check a provider's seeded content.
        $ime = RemittanceEntry::all()->first(fn ($e) => ($e->custom_fields['name_en'] ?? null) === 'IME Remit');
        $this->assertNotNull($ime);
        $this->assertSame('#D32F2F', $ime->custom_fields['badge_color']);
        $this->assertSame('IME REMIT', $ime->custom_fields['badge_short_name']);

        // The image-typed `logo` default field exists but is not populated in seed.
        $this->assertDatabaseHas('remittance_field_definitions', ['key' => 'logo', 'scope' => 'entry', 'type' => 'image']);
        $this->assertArrayNotHasKey('logo', $ime->custom_fields);
    }

    public function test_seed_is_first_install_guarded(): void
    {
        (new RemittanceSeeder)->seed();
        RemittanceFieldDefinition::where('key', 'logo')->where('scope', 'entry')->delete(); // tenant deletes a default
        RemittanceEntry::where('is_example', true)->delete();                                // tenant deletes examples

        (new RemittanceSeeder)->seed(); // re-run (module re-toggled)

        $this->assertSame(17, RemittanceFieldDefinition::count());          // NOT resurrected (18 - 1)
        $this->assertSame(0, RemittanceEntry::where('is_example', true)->count()); // NOT re-created
    }
}
