<?php

namespace Tests\Feature\Remittance;

use App\Models\RemittanceFieldDefinition;
use Illuminate\Database\QueryException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The (key, scope) composite unique constraint lets the SAME key live once for
 * the page scope and once for the entry scope, while still forbidding a
 * duplicate within a single scope.
 */
class RemittanceFieldDefinitionScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_key_can_coexist_across_page_and_entry_scopes(): void
    {
        $page = RemittanceFieldDefinition::create([
            'key' => 'note_ne', 'scope' => 'page', 'label_en' => 'Note (Nepali)', 'type' => 'textarea', 'sort_order' => 100,
        ]);
        $entry = RemittanceFieldDefinition::create([
            'key' => 'note_ne', 'scope' => 'entry', 'label_en' => 'Note (Nepali)', 'type' => 'textarea', 'sort_order' => 90,
        ]);

        $this->assertSame('page', $page->scope);
        $this->assertSame('entry', $entry->scope);
        $this->assertSame(2, RemittanceFieldDefinition::where('key', 'note_ne')->count());
    }

    public function test_duplicate_key_within_a_scope_is_rejected(): void
    {
        RemittanceFieldDefinition::create([
            'key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name', 'type' => 'text', 'sort_order' => 10,
        ]);

        $this->expectException(QueryException::class);

        RemittanceFieldDefinition::create([
            'key' => 'name_en', 'scope' => 'entry', 'label_en' => 'Name dup', 'type' => 'text', 'sort_order' => 20,
        ]);
    }
}
