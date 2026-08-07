<?php

namespace Tests\Unit\Models;

use App\Models\IdCardTemplate;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Defense-in-depth regression: saving a template with an out-of-config
 * layout_key must be coerced to the default at the model layer, so bad
 * data cannot re-enter the table via any path (admin form, seeder,
 * tinker, third-party import, legacy migration).
 */
class IdCardTemplateCoercesInvalidLayoutKeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_layout_key_is_coerced_to_horizontal_photo_left_on_create(): void
    {
        $template = IdCardTemplate::factory()->create([
            'layout_key' => 'corporate-blue',
        ]);

        $this->assertSame('horizontal-photo-left', $template->layout_key);
    }

    public function test_invalid_layout_key_is_coerced_on_update(): void
    {
        $template = IdCardTemplate::factory()->create([
            'layout_key' => 'horizontal-photo-left',
        ]);

        $template->layout_key = 'something-bogus';
        $template->save();

        $this->assertSame('horizontal-photo-left', $template->fresh()->layout_key);
    }

    public function test_valid_layout_key_is_left_alone(): void
    {
        $template = IdCardTemplate::factory()->create([
            'layout_key' => 'modern-dark',
        ]);

        $this->assertSame('modern-dark', $template->layout_key);
    }

    public function test_null_layout_key_is_left_alone(): void
    {
        $template = IdCardTemplate::factory()->create([
            'layout_key' => null,
        ]);

        $this->assertNull($template->layout_key);
    }
}
