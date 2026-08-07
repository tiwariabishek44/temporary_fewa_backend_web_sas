<?php

namespace Tests\Feature\Admin;

use App\Models\File;
use App\Models\IdCardTemplate;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

/**
 * ID-card template signature columns / relationships.
 *
 * NOTE: the tenant designer is now READ-ONLY (design is assigned by the
 * platform superadmin), so the former signature-UPLOAD flow through
 * IdCardDesigner no longer exists and its Livewire tests were removed. The
 * schema columns and Eloquent relationships remain — already-issued cards and
 * the renderer still read them — and are covered here.
 */
class IdCardTemplateSignatureTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_id_card_template_has_signature_file_id_columns(): void
    {
        $template = IdCardTemplate::factory()->create();

        // fresh() fetches all columns from DB, including nullable ones with null values
        $fresh = $template->fresh();
        $this->assertArrayHasKey('president_signature_file_id', $fresh->getAttributes());
        $this->assertArrayHasKey('secretary_signature_file_id', $fresh->getAttributes());
        $this->assertNull($fresh->president_signature_file_id);
        $this->assertNull($fresh->secretary_signature_file_id);
    }

    public function test_id_card_template_belongs_to_signature_files(): void
    {
        $presFile = File::factory()->create(['collection' => 'id_card_template_signature']);
        $secFile = File::factory()->create(['collection' => 'id_card_template_signature']);

        $template = IdCardTemplate::factory()->create([
            'president_signature_file_id' => $presFile->id,
            'secretary_signature_file_id' => $secFile->id,
        ]);

        $this->assertInstanceOf(File::class, $template->presidentSignatureFile);
        $this->assertInstanceOf(File::class, $template->secretarySignatureFile);
        $this->assertSame($presFile->id, $template->presidentSignatureFile->id);
        $this->assertSame($secFile->id, $template->secretarySignatureFile->id);
    }
}
