<?php

namespace Tests\Feature\Admin;

use App\Jobs\IdCards\RenderIdCardJob;
use App\Livewire\Admin\IdCards\IdCardGenerator;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

/**
 * ID Cards → Generate tab: the DESTRUCTIVE-ACTION GUARDS and the one-card-per-
 * recipient invariant.
 *
 * Row-reuse changed what these buttons mean. A member's live issue row IS their
 * card: it holds the rendered PNGs they printed and the serial their card's QR
 * resolves against (/verify/id-card/{serial}). Three previously-harmless
 * housekeeping actions therefore became data-destroying:
 *
 *  - clearFailed()  — a failed RE-render leaves the member's ONLY card row in
 *                     `failed`; `where(failed)->delete()` swept it away.
 *  - deleteIssue()  — deletes the recipient's last live card.
 *  - bulkDelete()   — the WORST: its checkbox is offered only for `ready` rows,
 *                     i.e. exactly the live cards, so "select all + Delete" nuked
 *                     every real member's card.
 *
 * And the Generate buttons themselves bypassed the one-card-per-recipient core
 * (they called createDraft() directly), so Generate → Generate on one member
 * produced two live rows.
 */
class IdCardGeneratorGuardsTest extends TestCase
{
    use RefreshTwoDatabases;

    private function admin(): AdminUser
    {
        return AdminUser::factory()->create(['is_active' => true]);
    }

    private function template(): IdCardTemplate
    {
        return IdCardTemplate::factory()->create([
            'name' => 'Standard Card',
            'preset_key' => 'vertical-standard',
            'layout_key' => 'vertical-standard',
            'is_default' => true,
            'width' => 638,
            'height' => 1012,
        ]);
    }

    /**
     * NOTE: does NOT call Storage::fake() — each call mints a fresh temp dir and
     * would wipe files written before it. Callers fake the disk once per test.
     */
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

    // ========================================================================
    // clearFailed() — never sweep a row that has EVER rendered
    // ========================================================================

    public function test_clear_failed_deletes_only_rows_that_never_rendered(): void
    {
        $template = $this->template();

        // A genuinely throwaway row: a first-ever render that failed. Safe to sweep.
        $neverRendered = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'serial' => 'IDC-NEVER-001',
            'status' => IdCardIssue::STATUS_DRAFT,
            'render_status' => 'failed',
            'file_id' => null,
            'back_file_id' => null,
            'issued_at' => null,
        ]);

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->call('clearFailed');

        $this->assertNull($neverRendered->fresh(), 'A failed row that never produced a card must still be sweepable.');
    }

    /**
     * THE BUG. A failed RE-render sits on the member's existing card row — the one
     * carrying the PNGs they already printed. Sweeping it destroys that card, and
     * the serial on its QR 404s forever.
     */
    public function test_clear_failed_cannot_delete_a_card_that_has_ever_rendered(): void
    {
        Storage::fake('private');

        $template = $this->template();
        $member = Member::factory()->create();
        $front = $this->pngFile('id-cards/IDC-PRINTED-001-front.png');

        // The member's ONE card. It rendered fine once (they hold the print-out);
        // a later re-render failed, so the row now sits in render_status=failed
        // while STILL holding the previous card's file + generated status.
        $printed = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'serial' => 'IDC-PRINTED-001',
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'failed',
            'failure_reason' => 'Imagick blew up on the RE-render',
            'file_id' => $front->id,
            'issued_at' => now(),
        ]);

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->call('clearFailed');

        $this->assertNotNull(
            $printed->fresh(),
            'A failed row that has ALREADY rendered is somebody’s printed card — Clear failed must never delete it.'
        );
        $this->assertSame($front->id, $printed->fresh()->file_id);
    }

    public function test_clear_failed_reports_how_many_were_kept(): void
    {
        Storage::fake('private');

        $template = $this->template();
        $front = $this->pngFile('id-cards/IDC-KEPT-001-front.png');

        IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'failed',
            'file_id' => $front->id,
            'issued_at' => now(),
        ]);

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->call('clearFailed');

        // Assert across ALL dispatches, not via assertDispatched()'s callback form:
        // Livewire's testDispatched() does ->first(name === $event), so with a callback
        // it only ever inspects the FIRST notify. Any toast emitted ahead of this one
        // would mask it and the assertion would fail on a component that is behaving.
        $warnings = collect($component->effects['dispatches'] ?? [])
            ->filter(fn (array $d): bool => $d['name'] === 'notify'
                && ($d['params']['type'] ?? null) === 'warning'
                && str_contains((string) ($d['params']['message'] ?? ''), 'kept'));

        $this->assertCount(
            1,
            $warnings,
            'Clearing failed renders must WARN that a card which has already rendered was kept back.'
        );
    }

    // ========================================================================
    // deleteIssue() / bulkDelete() — refuse a recipient's SOLE live card
    // ========================================================================

    public function test_delete_issue_refuses_a_recipients_only_live_card(): void
    {
        $template = $this->template();
        $member = Member::factory()->create();

        $sole = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'serial' => 'IDC-SOLE-001',
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->call('deleteIssue', $sole->id)
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'error');

        $this->assertNotNull($sole->fresh(), 'A recipient’s only live card must not be deletable — revoke it instead.');
    }

    /**
     * THE INVARIANT, stated as a test: no selection, however greedy, can walk a
     * recipient down to ZERO live cards. Selecting BOTH of a member's duplicates and
     * hitting Delete removes one and refuses the other, because the guard re-reads the
     * world under a lock before each delete rather than trusting a count taken earlier.
     */
    public function test_bulk_delete_can_never_take_a_recipient_to_zero_live_cards(): void
    {
        $template = $this->template();
        $member = Member::factory()->create();

        $dupes = collect(range(1, 2))->map(fn (int $i): IdCardIssue => IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]));

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->set('selectedIssueIds', $dupes->pluck('id')->all())
            ->call('bulkDelete');

        $survivors = IdCardIssue::query()
            ->where('recipient_type', 'member')
            ->where('recipient_id', $member->id)
            ->current()
            ->count();

        $this->assertSame(1, $survivors, 'Selecting every card a member has must still leave them holding one.');
    }

    /**
     * Prod is full of duplicate live rows from the old behaviour and they must stay
     * cleanable — deleting ONE of two is allowed, deleting the LAST one is not.
     */
    public function test_delete_issue_allows_one_of_two_duplicate_live_cards_but_not_the_last(): void
    {
        $template = $this->template();
        $member = Member::factory()->create();

        $dupeA = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);
        $dupeB = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);

        $component = Livewire::actingAs($this->admin(), 'admin')->test(IdCardGenerator::class);

        // One of the pair: allowed (the member keeps the other).
        $component->call('deleteIssue', $dupeA->id);
        $this->assertNull($dupeA->fresh());

        // The survivor is now the member's SOLE live card: refused.
        $component->call('deleteIssue', $dupeB->id);
        $this->assertNotNull($dupeB->fresh());
    }

    /**
     * The worst of the three: bulkDelete's checkbox is offered only for `ready`
     * rows — i.e. exactly the live cards — so "select all + Delete" used to destroy
     * every real member's card in one click.
     */
    public function test_bulk_delete_refuses_sole_live_cards_and_keeps_them(): void
    {
        $template = $this->template();

        $memberA = Member::factory()->create();
        $memberB = Member::factory()->create();

        $soleA = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $memberA->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);
        $soleB = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $memberB->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->set('selectedIssueIds', [$soleA->id, $soleB->id])
            ->call('bulkDelete')
            ->assertDispatched('notify', fn (string $e, array $p) => ($p['type'] ?? null) === 'error');

        $this->assertNotNull($soleA->fresh(), '"Select all + Delete" must not destroy real members’ cards.');
        $this->assertNotNull($soleB->fresh());
    }

    public function test_bulk_delete_still_removes_duplicate_live_rows(): void
    {
        $template = $this->template();
        $member = Member::factory()->create();

        $dupeA = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);
        $dupeB = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->set('selectedIssueIds', [$dupeA->id, $dupeB->id])
            ->call('bulkDelete');

        // Exactly one survives: the pair is collapsed to the invariant, never to zero.
        $remaining = IdCardIssue::query()
            ->where('recipient_type', 'member')
            ->where('recipient_id', $member->id)
            ->count();

        $this->assertSame(1, $remaining, 'A duplicate pair must collapse to ONE live card — not zero, not two.');
    }

    public function test_bulk_delete_removes_a_superseded_row(): void
    {
        $template = $this->template();
        $member = Member::factory()->create();

        $live = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);
        $superseded = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);
        $superseded->forceFill(['superseded_at' => now()])->save();

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->set('selectedIssueIds', [$superseded->id])
            ->call('bulkDelete');

        $this->assertNull($superseded->fresh(), 'A superseded row is history, not a live card — it stays deletable.');
        $this->assertNotNull($live->fresh());
    }

    // ========================================================================
    // Generate must not create duplicates
    // ========================================================================

    /**
     * The Generate tab used to call createDraft() directly, so pressing Generate
     * twice for one member minted TWO live rows (each with its own serial and its
     * own rendered files). It now routes through IssueService::issueForRecipient().
     */
    public function test_generating_twice_for_one_member_leaves_exactly_one_row(): void
    {
        Queue::fake();

        $template = $this->template();
        $member = Member::factory()->create();

        $component = Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->assertSet('templateId', $template->id)
            ->set('selectedRecipientId', $member->id);

        $component->call('generateSingle');

        $first = IdCardIssue::query()
            ->where('recipient_type', 'member')
            ->where('recipient_id', $member->id)
            ->firstOrFail();

        $component->call('generateSingle');

        $rows = IdCardIssue::query()
            ->where('recipient_type', 'member')
            ->where('recipient_id', $member->id)
            ->get();

        $this->assertCount(1, $rows, 'Generate → Generate on one member must refresh their card, not mint a second one.');
        // Same row, same serial — the printed QR keeps verifying.
        $this->assertSame($first->id, $rows->first()->id);
        $this->assertSame($first->serial, $rows->first()->serial);
        $this->assertSame('pending', $rows->first()->render_status);
    }

    public function test_generate_single_honours_the_admins_template_pick(): void
    {
        Queue::fake();

        $this->template(); // the default
        $other = IdCardTemplate::factory()->create([
            'name' => 'Institutional Card',
            'preset_key' => 'institutional-portrait-v2',
            'layout_key' => 'institutional-portrait-v2',
            'is_default' => false,
        ]);

        $member = Member::factory()->create();

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->set('templateId', $other->id)
            ->set('selectedRecipientId', $member->id)
            ->call('generateSingle');

        $issue = IdCardIssue::query()
            ->where('recipient_type', 'member')
            ->where('recipient_id', $member->id)
            ->firstOrFail();

        $this->assertSame(
            $other->id,
            $issue->template_id,
            'issueForRecipient() falls back to the tenant DEFAULT template unless the admin’s pick is passed through.'
        );
    }

    public function test_generate_single_dispatches_exactly_one_render_job(): void
    {
        Queue::fake();

        $this->template();
        $member = Member::factory()->create();

        Livewire::actingAs($this->admin(), 'admin')
            ->test(IdCardGenerator::class)
            ->set('selectedRecipientId', $member->id)
            ->call('generateSingle')
            ->assertSet('isGenerating', true);

        Queue::assertPushed(RenderIdCardJob::class, 1);
    }
}
