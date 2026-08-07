<?php

namespace Tests\Feature\Remittance;

use App\Models\RemittanceEntry;
use App\Models\RemittanceFieldDefinition;
use App\Models\RemittancePage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemittanceModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_entry_casts_custom_fields_and_display_title(): void
    {
        $entry = RemittanceEntry::create([
            'custom_fields' => ['name_en' => 'IME Remit', 'badge_color' => '#D32F2F'],
            'is_example' => false,
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $this->assertIsArray($entry->fresh()->custom_fields);
        $this->assertSame('IME Remit', $entry->fresh()->custom_fields['name_en']);
        $this->assertSame('IME Remit', $entry->displayTitle());
    }

    public function test_display_title_falls_back_to_id_when_custom_fields_absent(): void
    {
        $entry = RemittanceEntry::create([
            'custom_fields' => null,
            'is_example' => false,
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $this->assertStringStartsWith('Provider #', $entry->displayTitle());

        // Falls back to Nepali name when only that is present.
        $entry->custom_fields = ['name_ne' => 'आई. एम. ई. रेमिट'];
        $entry->save();
        $this->assertSame('आई. एम. ई. रेमिट', $entry->fresh()->displayTitle());
    }

    public function test_page_singleton_returns_a_single_row(): void
    {
        $a = RemittancePage::singleton();
        $b = RemittancePage::singleton();

        $this->assertSame(1, $a->id);
        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, RemittancePage::count());
    }

    public function test_field_definition_casts_options_and_flags(): void
    {
        $def = RemittanceFieldDefinition::create([
            'key' => 'badge_color', 'scope' => 'entry', 'label_en' => 'Badge colour', 'type' => 'color',
            'required' => false, 'is_default' => true, 'sort_order' => 40,
        ]);

        $this->assertSame('entry', $def->fresh()->scope);
        $this->assertContains('image', RemittanceFieldDefinition::TYPES);
        $this->assertContains('url', RemittanceFieldDefinition::TYPES);
        $this->assertContains('color', RemittanceFieldDefinition::TYPES);
    }
}
