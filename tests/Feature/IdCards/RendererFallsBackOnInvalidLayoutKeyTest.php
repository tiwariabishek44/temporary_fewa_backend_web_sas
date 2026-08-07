<?php

namespace Tests\Feature\IdCards;

use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Services\IdCards\Renderer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Defense-in-depth regression: even if an orphaned layout_key sneaks into
 * the table (direct DB write, legacy seeder, future config rename), the
 * Renderer must NOT 500 — it falls back to the configured default and
 * logs the drift.
 *
 * The original incident was NCDA's tenant carrying layout_key='' /
 * preset_key='corporate-blue' after the preset list changed. Without this
 * fallback the renderer threw RuntimeException and every ID card render
 * failed.
 */
class RendererFallsBackOnInvalidLayoutKeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_renderer_falls_back_when_layout_key_is_not_in_config(): void
    {
        $template = IdCardTemplate::factory()->create();

        // Bypass the model saving-hook to inject the bad value (simulates
        // DB drift / legacy data that pre-dates the coercion guard).
        DB::table('id_card_templates')->where('id', $template->id)->update([
            'layout_key' => 'corporate-blue',
            'preset_key' => 'corporate-blue',
        ]);
        $template->refresh();

        $member = Member::factory()->create();
        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'render_status' => 'pending',
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'payload_json' => ['name' => 'Alice', 'member_code' => 'M-001'],
        ]);

        Log::spy();

        $output = app(Renderer::class)->render($template, $issue, $issue->payload_json);

        $this->assertArrayHasKey('front', $output);
        $this->assertNotEmpty($output['front']);

        Log::shouldHaveReceived('warning')
            ->with('idcards.layout_key.invalid_falling_back', \Mockery::on(fn ($ctx) => ($ctx['requested'] ?? null) === 'corporate-blue'
                && ($ctx['fallback'] ?? null) === 'horizontal-photo-left'));
    }
}
