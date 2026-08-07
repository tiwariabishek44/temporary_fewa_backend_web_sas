<?php

namespace Tests\Feature\Remittance;

use App\Models\RemittanceFieldDefinition;
use App\Models\RemittancePage;
use App\Services\Remittance\RemittanceService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemittanceServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_entry_persists_known_drops_unknown_and_coerces_types(): void
    {
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'required' => true, 'is_default' => true, 'sort_order' => 10]);
        RemittanceFieldDefinition::create(['key' => 'badge_color', 'scope' => 'entry', 'label_en' => 'Colour', 'type' => 'color', 'is_default' => true, 'sort_order' => 20]);
        RemittanceFieldDefinition::create(['key' => 'website', 'scope' => 'entry', 'label_en' => 'Website', 'type' => 'url', 'is_default' => false, 'sort_order' => 30]);
        RemittanceFieldDefinition::create(['key' => 'sort_value', 'scope' => 'entry', 'label_en' => 'Sort', 'type' => 'number', 'is_default' => false, 'sort_order' => 40]);
        RemittanceFieldDefinition::create(['key' => 'featured', 'scope' => 'entry', 'label_en' => 'Featured?', 'type' => 'boolean', 'is_default' => false, 'sort_order' => 50]);

        $entry = (new RemittanceService)->saveEntry([
            'custom_fields' => [
                'name_en' => '  IME Remit  ',
                'badge_color' => '#D32F2F',
                'website' => '  https://imeremit.com  ',
                'sort_value' => '10',
                'featured' => '1',
                'evil' => 'x',
            ],
        ]);

        $cf = $entry->fresh()->custom_fields;
        $this->assertSame('IME Remit', $cf['name_en']);          // trimmed
        $this->assertSame('#D32F2F', $cf['badge_color']);        // color preserved
        $this->assertSame('https://imeremit.com', $cf['website']); // url trimmed
        $this->assertSame(10.0, $cf['sort_value']);              // numeric coerced
        $this->assertTrue($cf['featured']);                       // boolean coerced
        $this->assertArrayNotHasKey('evil', $cf);                 // unknown key dropped
    }

    public function test_entry_save_ignores_page_scope_definitions(): void
    {
        // A page-scope field with the same key must NOT leak into an entry save.
        RemittanceFieldDefinition::create(['key' => 'intro_title_en', 'scope' => 'page', 'label_en' => 'Intro', 'type' => 'text', 'sort_order' => 10]);
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'sort_order' => 10]);

        $entry = (new RemittanceService)->saveEntry([
            'custom_fields' => ['name_en' => 'IME', 'intro_title_en' => 'should be dropped'],
        ]);

        $cf = $entry->fresh()->custom_fields;
        $this->assertSame('IME', $cf['name_en']);
        $this->assertArrayNotHasKey('intro_title_en', $cf);
    }

    public function test_save_page_persists_page_fields_into_singleton(): void
    {
        RemittanceFieldDefinition::create(['key' => 'intro_title_en', 'scope' => 'page', 'label_en' => 'Intro EN', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        RemittanceFieldDefinition::create(['key' => 'address_ne', 'scope' => 'page', 'label_en' => 'Address NE', 'type' => 'text', 'sort_order' => 20]);

        $page = (new RemittanceService)->savePage([
            'custom_fields' => ['intro_title_en' => '  Remittance Services  ', 'address_ne' => 'मायादेवी ६', 'evil' => 'x'],
        ]);

        $this->assertSame(1, $page->id);
        $this->assertSame(1, RemittancePage::count());
        $cf = $page->fresh()->custom_fields;
        $this->assertSame('Remittance Services', $cf['intro_title_en']);
        $this->assertSame('मायादेवी ६', $cf['address_ne']);
        $this->assertArrayNotHasKey('evil', $cf);
    }

    public function test_rules_are_scoped(): void
    {
        RemittanceFieldDefinition::create(['key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'required' => true, 'sort_order' => 10]);
        RemittanceFieldDefinition::create(['key' => 'intro_title_en', 'scope' => 'page', 'label_en' => 'Intro', 'type' => 'text', 'sort_order' => 10]);

        $entryRules = (new RemittanceService)->entryRules();
        $pageRules = (new RemittanceService)->pageRules();

        $this->assertArrayHasKey('custom_fields.name_en', $entryRules);
        $this->assertArrayNotHasKey('custom_fields.intro_title_en', $entryRules);
        $this->assertArrayHasKey('custom_fields.intro_title_en', $pageRules);
        $this->assertArrayNotHasKey('custom_fields.name_en', $pageRules);
    }
}
