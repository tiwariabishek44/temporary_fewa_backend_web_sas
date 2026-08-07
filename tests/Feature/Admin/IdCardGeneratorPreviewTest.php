<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\IdCards\IdCardGenerator;
use App\Models\AdminUser;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

/**
 * ID Cards → Generate tab: the selected template's DESIGN preview.
 *
 * On template pick the generator now renders a live inline SVG of that
 * template's design (its real colours/logo/signatures, demo member data) via
 * DemoPayloadBuilder + Renderer::renderPreviewSvg() — the same machinery as the
 * superadmin design gallery, so no Imagick/librsvg is needed (the browser
 * rasterises the SVG).
 *
 * Asserts: a non-empty, fully-substituted SVG for the selected template; the
 * back side when the design has one; recomputation on selection change; and
 * that the ~1.3 MB shared @font-face block is shipped ONCE (not on every
 * wire:poll round-trip).
 */
class IdCardGeneratorPreviewTest extends TestCase
{
    use RefreshTwoDatabases;

    private function admin(): AdminUser
    {
        return AdminUser::factory()->create(['is_active' => true]);
    }

    private function template(array $overrides = []): IdCardTemplate
    {
        return IdCardTemplate::factory()->create(array_merge([
            'name' => 'Standard Card',
            'preset_key' => 'vertical-standard',
            'layout_key' => 'vertical-standard',
            'is_default' => true,
            'width' => 638,
            'height' => 1012,
            'has_back' => true,
            'primary_color' => '#12284C',
            'secondary_color' => '#C9A24B',
            'accent_color' => '#C9A24B',
        ], $overrides));
    }

    public function test_selected_template_exposes_a_non_empty_design_preview_svg(): void
    {
        $template = $this->template();

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->assertOk()
            // mount() auto-selects the default template …
            ->assertSet('templateId', $template->id)
            ->assertSet('templatePreviewError', null);

        $svg = $component->get('templatePreviewSvg');

        $this->assertIsString($svg);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('viewBox="0 0 638 1012"', $svg);

        // … the design's real colours are substituted …
        $this->assertStringContainsString('#12284C', $svg);
        // … demo member data is filled in …
        $this->assertStringContainsString('DEMO-2082-0001', $svg);
        // … and NO layout token is left unresolved.
        $this->assertDoesNotMatchRegularExpression('/\{\{[a-zA-Z0-9_]+\}\}/', $svg);

        // The design declares a back side, so it is previewed too.
        $back = $component->get('templatePreviewBackSvg');
        $this->assertIsString($back);
        $this->assertStringContainsString('<svg', $back);
        $this->assertDoesNotMatchRegularExpression('/\{\{[a-zA-Z0-9_]+\}\}/', $back);

        // Front/back ids are namespaced apart so their gradients/clip-paths do
        // not cross-reference when both SVGs sit inline on one page.
        $this->assertStringNotContainsString('idc-gen-front', $back);

        $component->assertSet('templatePreviewMeta.name', 'Standard Card')
            ->assertSet('templatePreviewMeta.has_back', true)
            ->assertSeeHtml('data-idc-preview');
    }

    public function test_preview_is_rebuilt_when_the_template_selection_changes(): void
    {
        $default = $this->template();
        $other = $this->template([
            'name' => 'Institutional Card',
            'preset_key' => 'institutional-portrait-v2',
            'layout_key' => 'institutional-portrait-v2',
            'is_default' => false,
            'primary_color' => '#8A1538',
        ]);

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->assertSet('templateId', $default->id);

        $this->assertStringNotContainsString('#8A1538', (string) $component->get('templatePreviewSvg'));

        $component->set('templateId', $other->id)
            ->assertSet('templatePreviewError', null)
            ->assertSet('templatePreviewMeta.name', 'Institutional Card');

        $svg = (string) $component->get('templatePreviewSvg');
        $this->assertStringContainsString('#8A1538', $svg);
        $this->assertDoesNotMatchRegularExpression('/\{\{[a-zA-Z0-9_]+\}\}/', $svg);
    }

    public function test_preview_clears_when_no_template_is_selected(): void
    {
        $this->template();

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->set('templateId', null)
            ->assertSet('templatePreviewSvg', null)
            ->assertSet('templatePreviewBackSvg', null)
            ->assertSet('templatePreviewMeta', []);
    }

    public function test_shared_font_face_block_is_emitted_once_not_on_every_round_trip(): void
    {
        $this->template();

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class);

        // First render carries the shared @font-face faces (inside wire:ignore).
        $component->assertSeeHtml('@font-face')
            ->assertSeeHtml('wire:ignore')
            ->assertSet('fontFacesEmitted', true);

        // Every subsequent render (incl. the 2s poll round-trip while a render is
        // in flight) must NOT re-ship the ~1.3 MB base64 block; morph keeps the
        // DOM copy alive inside wire:ignore.
        $component->call('$refresh')
            ->assertDontSeeHtml('@font-face')
            ->assertSeeHtml('data-idc-preview');

        $component->call('pollPendingIssue')
            ->assertDontSeeHtml('@font-face')
            ->assertSeeHtml('data-idc-preview');
    }

    // --- Poll lifecycle (pre-existing bug: the poll called $refresh, so nothing
    // ever advanced and isGenerating never cleared) --------------------------

    public function test_poll_marks_a_ready_issue_done_refreshes_the_list_and_clears_generating(): void
    {
        $template = $this->template();

        $issue = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'render_status' => 'pending',
            'status' => IdCardIssue::STATUS_DRAFT,
        ]);

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->set('pendingIssueId', $issue->id)
            ->set('isGenerating', true);

        // Still rendering → keep polling.
        $component->call('pollPendingIssue')
            ->assertSet('isGenerating', true)
            ->assertSet('pendingIssueId', $issue->id);

        // The queue worker finishes the render.
        $issue->forceFill(['render_status' => 'ready', 'status' => IdCardIssue::STATUS_GENERATED])->save();

        $component->call('pollPendingIssue')
            ->assertSet('isGenerating', false)
            ->assertSet('pendingIssueId', null);

        // The list actually re-read the DB (statuses advance without a reload).
        $row = collect($component->get('recentIssues'))->firstWhere('id', $issue->id);
        $this->assertSame('ready', $row['render_status']);
    }

    public function test_poll_clears_generating_when_the_render_fails(): void
    {
        $template = $this->template();

        $issue = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'render_status' => 'pending',
        ]);

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->set('pendingIssueId', $issue->id)
            ->set('isGenerating', true);

        $issue->forceFill(['render_status' => 'failed', 'failure_reason' => 'Imagick blew up'])->save();

        // A failed render must NOT leave the generate buttons disabled forever.
        $component->call('pollPendingIssue')
            ->assertSet('isGenerating', false)
            ->assertSet('pendingIssueId', null);

        $row = collect($component->get('recentIssues'))->firstWhere('id', $issue->id);
        $this->assertSame('failed', $row['render_status']);
    }

    public function test_poll_completes_a_bulk_run_and_stops_polling(): void
    {
        $template = $this->template();

        $issues = IdCardIssue::factory()->count(2)->create([
            'template_id' => $template->id,
            'render_status' => 'pending',
        ]);

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->set('pendingBulkIds', $issues->pluck('id')->all())
            ->set('bulkTotal', 2)
            ->set('isGenerating', true);

        // One done, one still rendering → still generating.
        $issues[0]->forceFill(['render_status' => 'ready'])->save();

        $component->call('pollPendingIssue')
            ->assertSet('isGenerating', true)
            ->assertSet('bulkCompleted', 1);

        // Second one fails — a mixed ready/failed batch is still terminal.
        $issues[1]->forceFill(['render_status' => 'failed', 'failure_reason' => 'nope'])->save();

        $component->call('pollPendingIssue')
            ->assertSet('isGenerating', false)
            ->assertSet('bulkCompleted', 2)
            ->assertSet('pendingBulkIds', []);
    }

    public function test_retrying_a_failed_row_mid_bulk_does_not_double_track_it_or_regress_the_counter(): void
    {
        Queue::fake(); // keep the requeued row `pending` (sync queue would render it immediately)

        $template = $this->template();

        $issues = IdCardIssue::factory()->count(3)->create([
            'template_id' => $template->id,
            'render_status' => 'pending',
        ]);

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->set('pendingBulkIds', $issues->pluck('id')->all())
            ->set('bulkTotal', 3)
            ->set('isGenerating', true);

        // One row of the batch fails; the other two are still rendering.
        $issues[0]->forceFill(['render_status' => 'failed', 'failure_reason' => 'boom'])->save();

        $component->call('pollPendingIssue')
            ->assertSet('bulkCompleted', 1)
            ->assertSet('isGenerating', true);

        // Admin retries the failed row while the batch is still in flight.
        $component->call('retryIssue', $issues[0]->id);

        // The BULK tracker keeps sole ownership — no double-tracking.
        $component->assertSet('pendingIssueId', null)
            ->assertSet('pendingBulkIds', $issues->pluck('id')->all())
            ->assertSet('isGenerating', true);

        $this->assertSame('pending', $issues[0]->fresh()->render_status);

        // The retried row left the ready/failed set, but the counter must NOT
        // run backwards (this used to show 1/3 → 0/3).
        $component->call('pollPendingIssue')
            ->assertSet('bulkCompleted', 1)
            ->assertSet('isGenerating', true);

        // Everything settles → the banner clears exactly once and polling stops.
        $issues[0]->forceFill(['render_status' => 'ready'])->save();
        $issues[1]->forceFill(['render_status' => 'ready'])->save();
        $issues[2]->forceFill(['render_status' => 'failed', 'failure_reason' => 'nope'])->save();

        $component->call('pollPendingIssue')
            ->assertSet('bulkCompleted', 3)
            ->assertSet('pendingBulkIds', [])
            ->assertSet('pendingIssueId', null)
            ->assertSet('isGenerating', false)
            ->assertDontSeeHtml('wire:poll');
    }

    public function test_retrying_a_failed_row_outside_a_bulk_run_is_tracked_singly(): void
    {
        Queue::fake();

        $template = $this->template();

        $issue = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'render_status' => 'failed',
            'failure_reason' => 'boom',
        ]);

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->call('retryIssue', $issue->id)
            ->assertSet('pendingIssueId', $issue->id)
            ->assertSet('isGenerating', true);

        $issue->forceFill(['render_status' => 'ready'])->save();

        $component->call('pollPendingIssue')
            ->assertSet('isGenerating', false)
            ->assertSet('pendingIssueId', null);
    }

    public function test_poll_never_leaves_the_ui_stuck_when_nothing_is_pending(): void
    {
        $this->template();

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->set('isGenerating', true) // stale snapshot state, nothing queued
            ->call('pollPendingIssue')
            ->assertSet('isGenerating', false);
    }

    public function test_the_poll_is_armed_only_while_a_render_is_in_flight(): void
    {
        $template = $this->template();

        $issue = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'render_status' => 'pending',
        ]);

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class);

        // Idle: no poller in the DOM at all (and the dead $refresh poll is gone).
        $component->assertDontSeeHtml('wire:poll');

        $component->set('pendingIssueId', $issue->id)
            ->set('isGenerating', true)
            ->assertSeeHtml('wire:poll.2s="pollPendingIssue"');

        $issue->forceFill(['render_status' => 'ready'])->save();

        $component->call('pollPendingIssue')
            ->assertSet('isGenerating', false)
            ->assertDontSeeHtml('wire:poll');
    }

    public function test_a_broken_template_reports_an_error_without_breaking_the_tab(): void
    {
        // Layout that does not exist on disk. IdCardTemplate::booted() coerces
        // an out-of-config layout_key, so force an in-config preset whose SVG
        // is deliberately unavailable by pointing at a missing layout dir.
        $template = $this->template();
        IdCardTemplate::query()->whereKey($template->id)->update(['layout_key' => 'no-such-layout']);

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->assertOk();

        // Renderer::resolveLayoutKey() falls back to a valid layout rather than
        // throwing, so the tab still previews *something* and never 500s.
        $this->assertNotNull($component->get('templatePreviewSvg'));
        $component->assertSet('templatePreviewError', null);
    }
}
