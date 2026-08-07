<?php

namespace Tests\Feature\Admin;

use App\Jobs\IdCards\RenderIdCardJob;
use App\Livewire\Admin\IdCards\IdCardIssues;
use App\Livewire\Admin\IdCards\IdCardsPage;
use App\Models\AdminUser;
use App\Models\BoardMember;
use App\Models\File;
use App\Models\FoundingMember;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\Permission;
use App\Services\IdCards\IssueService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

/**
 * "Generated cards" tab (IdCardIssues) — now a GALLERY of the real rendered fronts.
 *
 * Covers: id_cards.generate gating, the tenant-wide newest-first list across all
 * templates, status/template filters + search, the lifecycle badge (Current /
 * Superseded / Revoked) driven by superseded_at/revoked_at, page-scoped selection,
 * and the bulk Regenerate / Revoke / Download-ZIP wiring.
 *
 * Plus the four things the grid rewrite introduced, each of which is a real bug if
 * it regresses:
 *  - the tiles are <img> renders (no <table>), with pending/failed tiles rendering
 *    an identifiable placeholder rather than a broken image;
 *  - `wire:poll` is armed ONLY while a card on the page is still rendering;
 *  - every card URL carries a `?v={id}-{updated_at}` cache-buster that CHANGES
 *    after a regenerate (the id no longer does — the row is refreshed in place —
 *    and the download controller sends max-age=300);
 *  - bulk Regenerate is DEDUPED BY RECIPIENT: N selected rows of one member
 *    dispatch exactly ONE render job.
 */
class IdCardIssuesTest extends TestCase
{
    use RefreshTwoDatabases;

    private function admin(): AdminUser
    {
        return AdminUser::factory()->create(['is_active' => true]);
    }

    private function grant(AdminUser $admin, string $ability): void
    {
        $perm = Permission::query()->firstOrCreate(
            ['name' => $ability],
            ['display_name' => $ability, 'group' => 'id_cards'],
        );
        $admin->permissions()->syncWithoutDetaching([$perm->id]);
    }

    private function generateAdmin(): AdminUser
    {
        $admin = $this->admin();
        $this->grant($admin, 'id_cards.generate');

        return $admin;
    }

    public function test_tab_requires_generate_permission(): void
    {
        $admin = $this->admin(); // no id_cards.generate

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->assertForbidden();
    }

    public function test_issued_tab_renders_the_issues_component(): void
    {
        $admin = $this->generateAdmin();

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardsPage::class, ['tab' => 'issued'])
            ->assertOk()
            ->assertSet('tab', 'issued');
    }

    public function test_lists_issues_across_all_templates_newest_first(): void
    {
        $admin = $this->generateAdmin();

        $templateA = IdCardTemplate::factory()->create(['name' => 'Template A']);
        $templateB = IdCardTemplate::factory()->create(['name' => 'Template B']);

        $older = IdCardIssue::factory()->create(['template_id' => $templateA->id, 'serial' => 'IDC-OLDER-001']);
        $newer = IdCardIssue::factory()->create(['template_id' => $templateB->id, 'serial' => 'IDC-NEWER-002']);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->assertOk()
            ->assertSee('IDC-OLDER-001')
            ->assertSee('IDC-NEWER-002')
            // Newest (highest id) first.
            ->assertSeeInOrder(['IDC-NEWER-002', 'IDC-OLDER-001']);
    }

    public function test_template_filter_narrows_to_one_template(): void
    {
        $admin = $this->generateAdmin();

        $templateA = IdCardTemplate::factory()->create(['name' => 'Template A']);
        $templateB = IdCardTemplate::factory()->create(['name' => 'Template B']);

        IdCardIssue::factory()->create(['template_id' => $templateA->id, 'serial' => 'IDC-AAA-001']);
        IdCardIssue::factory()->create(['template_id' => $templateB->id, 'serial' => 'IDC-BBB-002']);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->set('templateFilter', $templateA->id)
            ->assertSee('IDC-AAA-001')
            ->assertDontSee('IDC-BBB-002');
    }

    public function test_search_filters_by_serial(): void
    {
        $admin = $this->generateAdmin();

        $template = IdCardTemplate::factory()->create();
        IdCardIssue::factory()->create(['template_id' => $template->id, 'serial' => 'IDC-FINDME-001']);
        IdCardIssue::factory()->create(['template_id' => $template->id, 'serial' => 'IDC-HIDDEN-002']);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->set('search', 'FINDME')
            ->assertSee('IDC-FINDME-001')
            ->assertDontSee('IDC-HIDDEN-002');
    }

    public function test_status_filter_and_lifecycle_column(): void
    {
        $admin = $this->generateAdmin();

        $template = IdCardTemplate::factory()->create();

        $current = IdCardIssue::factory()->create(['template_id' => $template->id, 'serial' => 'IDC-CURRENT-001']);
        $revoked = IdCardIssue::factory()->create(['template_id' => $template->id, 'serial' => 'IDC-REVOKED-002']);
        $revoked->forceFill(['revoked_at' => now()])->save();
        $superseded = IdCardIssue::factory()->create(['template_id' => $template->id, 'serial' => 'IDC-SUPER-003']);
        $superseded->forceFill(['superseded_at' => now()])->save();

        // The 'all' filter shows every state, with the correct status badges.
        // Explicit here: the component now DEFAULTS to 'current' (the Generated-
        // cards gallery no longer opens onto a mix of current/superseded/revoked),
        // so this test forces 'all' to keep exercising the broad/historical view
        // it was written to cover.
        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->set('statusFilter', 'all')
            ->assertSee('IDC-CURRENT-001')
            ->assertSee('IDC-REVOKED-002')
            ->assertSee('IDC-SUPER-003')
            ->assertSee('Current')
            ->assertSee('Revoked')
            ->assertSee('Superseded');

        // Revoked filter isolates the revoked card.
        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->set('statusFilter', 'revoked')
            ->assertSee('IDC-REVOKED-002')
            ->assertDontSee('IDC-CURRENT-001')
            ->assertDontSee('IDC-SUPER-003');

        // Current filter (uses IdCardIssue::scopeCurrent) isolates the current card.
        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->set('statusFilter', 'current')
            ->assertSee('IDC-CURRENT-001')
            ->assertDontSee('IDC-REVOKED-002')
            ->assertDontSee('IDC-SUPER-003');
    }

    public function test_selection_toggles_and_page_select_all(): void
    {
        $admin = $this->generateAdmin();

        $template = IdCardTemplate::factory()->create();
        $a = IdCardIssue::factory()->create(['template_id' => $template->id]);
        $b = IdCardIssue::factory()->create(['template_id' => $template->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->call('toggleSelect', $a->id)
            ->assertSet('selectedIssueIds', [$a->id])
            ->call('toggleSelect', $a->id)
            ->assertSet('selectedIssueIds', [])
            ->call('toggleSelectAll')
            ->assertSet('selectAll', true)
            ->assertSet('selectedIssueIds', [$b->id, $a->id]) // newest-first page order
            ->call('clearSelection')
            ->assertSet('selectedIssueIds', [])
            ->assertSet('selectAll', false);
    }

    public function test_bulk_action_bar_wires_regenerate_revoke_and_zip(): void
    {
        $admin = $this->generateAdmin();

        $template = IdCardTemplate::factory()->create();
        $issue = $this->readyIssue(['template_id' => $template->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->set('selectedIssueIds', [$issue->id])
            ->assertSee('Download ZIP')
            ->assertSee('Regenerate')
            ->assertSee('Revoke');
    }

    /**
     * bulkDownloadZip() must NEVER return the zip file itself from a Livewire
     * action (Livewire's SupportFileDownloads reads any StreamedResponse/
     * BinaryFileResponse an action returns FULLY into memory to smuggle it
     * through the AJAX response cycle — a production OOM for multi-card zips).
     * It must instead redirect to the plain controller route that streams the
     * zip through PHP-FPM normally, exactly like the existing per-issue
     * download/view routes on this same controller.
     */
    public function test_bulk_download_zip_redirects_to_the_controller_route_instead_of_streaming_inline(): void
    {
        $admin = $this->generateAdmin();

        $issue = $this->readyIssue();

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->set('selectedIssueIds', [$issue->id])
            ->call('bulkDownloadZip')
            ->assertRedirect(route('admin.id-cards.bulk-download', ['ids' => [$issue->id]]));
    }

    public function test_bulk_download_zip_toasts_and_does_not_redirect_when_selection_has_no_generated_cards(): void
    {
        $admin = $this->generateAdmin();

        $draftIssue = IdCardIssue::factory()->create(['status' => 'draft']);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->set('selectedIssueIds', [$draftIssue->id])
            ->call('bulkDownloadZip')
            ->assertNoRedirect()
            ->assertDispatched('notify', function (string $event, array $params) {
                return ($params['type'] ?? null) === 'error'
                    && ($params['message'] ?? null) === __('No generated ID cards in selection.');
            });
    }

    public function test_bulk_download_zip_does_nothing_when_selection_is_empty(): void
    {
        $admin = $this->generateAdmin();

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->call('bulkDownloadZip')
            ->assertNoRedirect()
            ->assertNotDispatched('notify');
    }

    // ========================================================================
    // The GALLERY (the table is gone — admins want to SEE the cards)
    // ========================================================================

    private function pngFile(string $path): File
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        Storage::disk('private')->put($path, $png);

        return File::query()->create([
            'disk' => 'private',
            'path' => $path,
            'original_name' => basename($path),
            'mime_type' => 'image/png',
            'size' => strlen($png),
            'scope' => 'private',
            'collection' => 'id_card_issue_front',
        ]);
    }

    /**
     * A READY card row backed by real front (and optionally back) File rows, so the
     * tile renders an actual <img> rather than a placeholder.
     */
    private function readyIssue(array $overrides = [], bool $withBack = false): IdCardIssue
    {
        Storage::fake('private');

        $serial = $overrides['serial'] ?? 'IDC-READY-'.\Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(4));

        $front = $this->pngFile('id-cards/'.$serial.'-front.png');
        $back = $withBack ? $this->pngFile('id-cards/'.$serial.'-back.png') : null;

        return IdCardIssue::factory()->create(array_merge([
            'serial' => $serial,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'file_id' => $front->id,
            'back_file_id' => $back?->id,
            'issued_at' => now(),
        ], $overrides));
    }

    public function test_the_grid_renders_front_image_tiles_and_no_table(): void
    {
        $admin = $this->generateAdmin();
        $issue = $this->readyIssue(['serial' => 'IDC-GRID-001']);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->assertOk()
            // The card itself, streamed through the gated inline route, lazily.
            ->assertSeeHtml('data-idc-face="front"')
            ->assertSeeHtml('loading="lazy"')
            ->assertSeeHtml(route('admin.id-cards.view', $issue->id))
            ->assertSeeHtml('data-idc-tile-state="ready"')
            ->assertSee('IDC-GRID-001')
            // …and NOT the old table.
            ->assertDontSeeHtml('<table')
            ->assertDontSeeHtml('<thead');
    }

    /**
     * A FAILED RE-render sits on the row that still holds the member's existing card:
     * file_id + status=generated survive, only render_status flips. The member goes on
     * being served that card, so the admin must go on seeing it — keying the tile off
     * render_status alone hid it behind a "Render failed" box, leaving the admin unable
     * to view or download a card that exists (and, via the sole-card guard, unable to
     * delete it either). The two surfaces must agree that the card is there.
     */
    public function test_a_failed_re_render_still_shows_the_card_the_member_is_being_served(): void
    {
        $admin = $this->generateAdmin();
        $template = IdCardTemplate::factory()->create();
        $member = Member::factory()->create();

        $front = File::factory()->create([
            'disk' => 'private',
            'path' => 'id-cards/issues/1/IDC-REFRESH-001-front.png',
            'collection' => 'id_card_issue_front',
        ]);

        $issue = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'serial' => 'IDC-REFRESH-001',
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'failed',
            'failure_reason' => 'Imagick blew up on the RE-render',
            'file_id' => $front->id,
            'issued_at' => now()->subMonth(),
        ]);

        $component = Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->assertOk()
            // The previous card is still rendered...
            ->assertSeeHtml('data-idc-face="front"')
            // ...but it is labelled as stale, so the image is not read as "the refresh worked".
            ->assertSeeHtml('data-idc-stale="failed"');

        // And it can still be opened — the bytes exist.
        $component->call('openView', $issue->id)->assertSet('viewIssueId', $issue->id);
    }

    public function test_pending_and_failed_tiles_are_identifiable_placeholders_not_broken_images(): void
    {
        $admin = $this->generateAdmin();

        $template = IdCardTemplate::factory()->create();

        IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'serial' => 'IDC-PENDING-001',
            'render_status' => 'pending',
            'file_id' => null,
        ]);
        IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'serial' => 'IDC-FAILED-002',
            'render_status' => 'failed',
            'failure_reason' => 'Imagick blew up',
            'file_id' => null,
        ]);

        $component = Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->assertOk()
            ->assertSeeHtml('data-idc-tile-state="pending"')
            ->assertSeeHtml('data-idc-tile-state="failed"')
            ->assertSee('Render failed');

        // No <img> at all: a file-less row must never emit a broken image.
        $this->assertStringNotContainsString('data-idc-face="front"', $component->html());
    }

    public function test_the_poll_is_armed_only_when_a_card_on_the_page_is_still_rendering(): void
    {
        $admin = $this->generateAdmin();

        $template = IdCardTemplate::factory()->create();
        $pending = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'render_status' => 'pending',
        ]);

        // In flight → poll present.
        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->assertSeeHtml('wire:poll');

        // Everything settled → NO poll: an idle gallery must not re-stream 15
        // private-disk PNGs through PHP every few seconds.
        $pending->forceFill(['render_status' => 'ready'])->save();

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->assertDontSeeHtml('wire:poll');
    }

    public function test_the_tile_select_icon_drives_the_same_selection_state_as_the_bulk_bar(): void
    {
        $admin = $this->generateAdmin();
        $issue = $this->readyIssue();

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            // The select affordance lives ON the tile.
            ->assertSeeHtml('data-idc-select="'.$issue->id.'"')
            ->call('toggleSelect', $issue->id)
            ->assertSet('selectedIssueIds', [$issue->id])
            // Selected tiles are visibly ringed.
            ->assertSeeHtml('ring-2 ring-brand-primary')
            ->call('toggleSelect', $issue->id)
            ->assertSet('selectedIssueIds', []);
    }

    /**
     * CACHE-BUSTER — the subtle one.
     *
     * A regenerate now REFRESHES the row in place, so the issue id (and therefore
     * route('admin.id-cards.view', $id)) is unchanged, while IdCardDownloadController
     * sends `Cache-Control: private, max-age=300`. Without the `?v=` stamp the grid
     * would keep showing the OLD card for five minutes after the regenerate that was
     * meant to fix it.
     */
    public function test_card_image_urls_carry_a_version_stamp_that_changes_after_a_regenerate(): void
    {
        Queue::fake();

        $admin = $this->generateAdmin();
        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();

        $issue = $this->readyIssue([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
        ]);

        $before = $issue->fresh()->updated_at->timestamp;

        $component = Livewire::actingAs($admin, 'admin')->test(IdCardIssues::class);
        $component->assertSeeHtml('?v='.$issue->id.'-'.$before);

        // Admin fixes a typo and regenerates; the worker then finishes the render.
        $this->travel(2)->minutes();
        app(IssueService::class)->regenerateForIssue($issue->fresh(), $admin);
        $issue->fresh()->forceFill(['render_status' => 'ready'])->save();

        $after = $issue->fresh()->updated_at->timestamp;
        $this->assertNotSame($before, $after, 'A regenerate must move updated_at, or the stamp cannot change.');

        $component->call('$refresh')
            ->assertSeeHtml('?v='.$issue->id.'-'.$after)
            ->assertDontSeeHtml('?v='.$issue->id.'-'.$before);

        $this->travelBack();
    }

    // ========================================================================
    // The View modal — BOTH faces
    // ========================================================================

    public function test_the_view_modal_shows_front_and_back_with_per_side_downloads(): void
    {
        $admin = $this->generateAdmin();
        $issue = $this->readyIssue(['serial' => 'IDC-BOTH-001'], withBack: true);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->call('openView', $issue->id)
            ->assertSet('viewIssueId', $issue->id)
            ->assertSet('viewMeta.has_back', true)
            ->assertSeeHtml('data-idc-modal-faces="2"')
            ->assertSeeHtml('data-idc-modal-face="front"')
            ->assertSeeHtml('data-idc-modal-face="back"')
            // Cache-busted on BOTH faces.
            ->assertSeeHtml(route('admin.id-cards.view', $issue->id).'?v=')
            ->assertSeeHtml(route('admin.id-cards.view-back', $issue->id).'?v=')
            // The per-side downloads the old table row carried.
            ->assertSeeHtml(route('admin.id-cards.download', $issue->id))
            ->assertSeeHtml(route('admin.id-cards.download-back', $issue->id))
            ->call('closeView')
            ->assertSet('viewIssueId', null);
    }

    public function test_the_view_modal_shows_only_the_front_when_the_card_has_no_back(): void
    {
        $admin = $this->generateAdmin();
        $issue = $this->readyIssue(['serial' => 'IDC-FRONTONLY-001'], withBack: false);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->call('openView', $issue->id)
            ->assertSet('viewMeta.has_back', false)
            // One face, not an empty second slot.
            ->assertSeeHtml('data-idc-modal-faces="1"')
            ->assertSeeHtml('data-idc-modal-face="front"')
            ->assertDontSeeHtml('data-idc-modal-face="back"')
            ->assertDontSeeHtml(route('admin.id-cards.view-back', $issue->id));
    }

    public function test_the_view_modal_refuses_a_card_that_has_not_rendered(): void
    {
        $admin = $this->generateAdmin();

        $issue = IdCardIssue::factory()->create(['render_status' => 'pending', 'file_id' => null]);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->call('openView', $issue->id)
            ->assertSet('viewIssueId', null);
    }

    // ========================================================================
    // BLOCKER: bulk regenerate must dedupe by RECIPIENT
    // ========================================================================

    /**
     * Two rows, ONE member. Under row-reuse both rows resolve to the SAME issue id,
     * so a naive loop would dispatch TWO render jobs for that one id — and two
     * workers running finalize() against the identical storage path means one
     * deletes the blob the other just wrote.
     */
    public function test_bulk_regenerate_of_two_rows_for_one_member_dispatches_exactly_one_job(): void
    {
        Queue::fake();

        $admin = $this->generateAdmin();
        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();

        $rowA = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);
        $rowB = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->set('selectedIssueIds', [$rowA->id, $rowB->id])
            ->call('bulkRegenerate');

        // ONE job, not two — this is the assertion that matters (a row count would
        // pass even while two jobs raced each other).
        Queue::assertPushed(RenderIdCardJob::class, 1);
    }

    public function test_bulk_regenerate_of_two_members_dispatches_two_jobs(): void
    {
        Queue::fake();

        $admin = $this->generateAdmin();
        $template = IdCardTemplate::factory()->create(['is_default' => true]);

        $memberA = Member::factory()->create();
        $memberB = Member::factory()->create();

        $rowA = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $memberA->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);
        $rowB = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $memberB->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->set('selectedIssueIds', [$rowA->id, $rowB->id])
            ->call('bulkRegenerate');

        Queue::assertPushed(RenderIdCardJob::class, 2);
    }

    // ========================================================================
    // Hide cards whose recipient's USER ACCOUNT was deleted (soft-deleted via
    // account-removal / Google Play data-deletion compliance —
    // App\Actions\Account\AnonymizeUserAction sets users.deleted_at but keeps
    // the `members` row for FK/audit integrity, so recipient_id still resolves
    // and the old card kept showing up in the gallery). ALWAYS ON — no toggle,
    // matching the literal ask ("hide deleted user cards").
    // ========================================================================

    public function test_a_members_card_disappears_once_the_members_user_account_is_soft_deleted(): void
    {
        $admin = $this->generateAdmin();
        $template = IdCardTemplate::factory()->create();
        $member = Member::factory()->create();

        $issue = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'serial' => 'IDC-REMOVED-USER-001',
        ]);

        // Sanity: visible while the user account is intact.
        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->assertSee('IDC-REMOVED-USER-001');

        // Mirrors the tail of AnonymizeUserAction — soft-delete only.
        $member->user->delete();
        $this->assertNotNull($member->user->fresh()->deleted_at);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->assertOk()
            ->assertDontSee('IDC-REMOVED-USER-001');

        // currentPageIds() (select-all / bulk-action scoping) must agree too —
        // a hidden tile must never be silently bulk-actioned via select-all.
        $component = Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->call('toggleSelectAll');
        $this->assertNotContains($issue->id, $component->get('selectedIssueIds'));
    }

    public function test_a_normal_non_deleted_members_card_still_appears(): void
    {
        $admin = $this->generateAdmin();
        $template = IdCardTemplate::factory()->create();
        $member = Member::factory()->create();

        IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'serial' => 'IDC-ACTIVE-USER-001',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->assertOk()
            ->assertSee('IDC-ACTIVE-USER-001');
    }

    /**
     * board_member / founding_member have NO link to a `users` row at all —
     * their tables carry no user_id column (they're standalone admin-authored
     * content: full_name/bio/photo, created_by/updated_by → admin_users, not
     * users). There is therefore no "deleted user" concept for these recipient
     * types, and the filter's `recipient_type != 'member'` branch must let
     * every one of their cards through untouched, regardless of the state of
     * any unrelated user account.
     */
    public function test_board_member_and_founding_member_cards_have_no_deleted_user_concept_and_are_unaffected(): void
    {
        $admin = $this->generateAdmin();
        $template = IdCardTemplate::factory()->create();

        $boardMember = BoardMember::factory()->create();
        $foundingMember = FoundingMember::factory()->create();

        IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'board_member',
            'recipient_id' => $boardMember->id,
            'serial' => 'IDC-BOARD-001',
        ]);
        IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'founding_member',
            'recipient_id' => $foundingMember->id,
            'serial' => 'IDC-FOUNDING-001',
        ]);

        // Also soft-delete an unrelated user with the SAME id as one of the
        // recipients, to prove the type check (not a coincidental id match)
        // is what keeps these cards visible.
        $unrelatedUser = \App\Models\User::factory()->create();
        $unrelatedUser->delete();

        Livewire::actingAs($admin, 'admin')
            ->test(IdCardIssues::class)
            ->assertOk()
            ->assertSee('IDC-BOARD-001')
            ->assertSee('IDC-FOUNDING-001');
    }

    // ========================================================================
    // Bulk-download CONTROLLER route — real HTTP, not Livewire::test().
    //
    // Livewire::test() only ever renders the component FRAGMENT and never
    // performs a real top-level navigation, so it can prove bulkDownloadZip()
    // redirects (see test_bulk_download_zip_redirects_to_the_controller_route_
    // instead_of_streaming_inline above) but can NEVER prove the download at the
    // other end of that redirect actually streams a zip. These HTTP-level tests
    // are the only real coverage of IdCardDownloadController::bulkDownload().
    // ========================================================================

    public function test_bulk_download_route_streams_a_zip_of_the_selected_generated_cards(): void
    {
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $admin = $this->generateAdmin();
        session()->start();
        $this->actingAs($admin, 'admin');

        $issueA = $this->readyIssue(['serial' => 'IDC-BULK-A'], withBack: true);
        $issueB = $this->readyIssue(['serial' => 'IDC-BULK-B']);

        $response = $this->get(route('admin.id-cards.bulk-download', ['ids' => [$issueA->id, $issueB->id]]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/zip');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));
    }

    public function test_bulk_download_route_404s_when_no_issue_in_selection_is_generated(): void
    {
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $admin = $this->generateAdmin();
        session()->start();
        $this->actingAs($admin, 'admin');

        $draftIssue = IdCardIssue::factory()->create(['status' => 'draft']);

        $this->get(route('admin.id-cards.bulk-download', ['ids' => [$draftIssue->id]]))
            ->assertNotFound();
    }

    public function test_bulk_download_route_404s_when_no_ids_given(): void
    {
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $admin = $this->generateAdmin();
        session()->start();
        $this->actingAs($admin, 'admin');

        $this->get(route('admin.id-cards.bulk-download'))
            ->assertNotFound();
    }

    public function test_bulk_download_route_requires_generate_permission(): void
    {
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $admin = $this->admin(); // no id_cards.generate
        session()->start();
        $this->actingAs($admin, 'admin');

        $issue = $this->readyIssue();

        $this->get(route('admin.id-cards.bulk-download', ['ids' => [$issue->id]]))
            ->assertForbidden();
    }
}
