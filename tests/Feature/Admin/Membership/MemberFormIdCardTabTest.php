<?php

namespace Tests\Feature\Admin\Membership;

use App\Jobs\IdCards\RenderIdCardJob;
use App\Livewire\Admin\Membership\MemberForm;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\Permission;
use App\Services\IdCards\IssueService;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Track D — member-details "Regenerate ID Card" action + live sync of the
 * generated card into the id-card tab.
 *
 * The regenerate + sync paths consume Track B's IssueService::regenerateForMember
 * and IdCardIssue::scopeCurrent() (plus its supersede/revoke schema). In an
 * isolated worktree where Track B has not yet been integrated those symbols are
 * absent, so the Track-B-dependent cases skip cleanly instead of erroring; they
 * execute in full once the manager integrates all tracks.
 */
class MemberFormIdCardTabTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Settings::flushCache();

        parent::tearDown();
    }

    private function actingAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => 'membership.members.manage'],
            ['display_name' => 'Manage members', 'group' => 'membership'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    private function skipUnlessTrackBIntegrated(): void
    {
        if (! method_exists(IssueService::class, 'regenerateForMember')
            || ! method_exists(IdCardIssue::class, 'scopeCurrent')
            || ! Schema::hasColumn('id_card_issues', 'superseded_at')) {
            $this->markTestSkipped('Track B (regenerateForMember + scopeCurrent + supersede schema) not yet integrated.');
        }
    }

    /**
     * Regression guard that runs WITHOUT Track B: the render() additions are
     * inert on the default tab, so the member page still renders normally.
     */
    public function test_default_overview_tab_renders_without_touching_id_card_pipeline(): void
    {
        $this->actingAdmin();
        $member = Member::factory()->create();

        Livewire::test(MemberForm::class, ['member' => $member])
            ->assertOk()
            ->assertSet('activeTab', 'overview');
    }

    public function test_id_card_tab_shows_regenerate_action(): void
    {
        $this->skipUnlessTrackBIntegrated();
        $this->actingAdmin();
        $member = Member::factory()->create();

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'id-card')
            ->assertSet('activeTab', 'id-card')
            ->assertSee('Regenerate ID Card')
            // Legacy actions remain available.
            ->assertSee('Download Card (PNG)')
            ->assertSee('Download QR (PNG)');
    }

    /**
     * ONE LIVE CARD PER MEMBER: regenerate refreshes the member's existing card in
     * place (same row, same serial) and queues a re-render. It used to supersede the
     * old row and INSERT a second one, which is how /admin/id-cards?tab=issued filled
     * up with duplicates per member.
     */
    public function test_regenerate_action_refreshes_the_live_card_in_place_and_queues_render(): void
    {
        $this->skipUnlessTrackBIntegrated();
        Queue::fake();
        $this->actingAdmin();

        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $member = Member::factory()->create();

        $old = IdCardIssue::factory()->create([
            'template_id' => $template->id,
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('regenerateIdCard')
            ->assertHasNoErrors();

        // No second row: the SAME card is queued for a re-render.
        $this->assertSame(1, IdCardIssue::query()->where('recipient_id', $member->id)->count());

        $refreshed = $old->fresh();
        $this->assertNull($refreshed->superseded_at);
        $this->assertSame($old->serial, $refreshed->serial);
        $this->assertSame('pending', $refreshed->render_status);

        Queue::assertPushed(RenderIdCardJob::class);
    }

    public function test_id_card_tab_shows_generating_state_for_pending_issue(): void
    {
        $this->skipUnlessTrackBIntegrated();
        $this->actingAdmin();

        $member = Member::factory()->create();
        IdCardIssue::factory()->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_DRAFT,
            'render_status' => 'pending',
        ]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'id-card')
            ->assertSee('Generating ID card');
    }

    public function test_id_card_tab_renders_generated_image_when_ready(): void
    {
        $this->skipUnlessTrackBIntegrated();
        $this->actingAdmin();

        Storage::fake('private');
        $file = $this->idCardPngFile('id-cards/issues/front.png');

        $member = Member::factory()->create();
        IdCardIssue::factory()->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'file_id' => $file->id,
        ]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'id-card')
            ->assertSee('Actual card generated by the templated pipeline')
            ->assertSee('data:image/png;base64,', false)
            ->assertDontSee('Generating ID card');
    }

    /**
     * Store a 1×1 PNG on the private disk and return its File row.
     *
     * Deliberately does NOT call Storage::fake() — each Storage::fake('private')
     * mints a FRESH temp dir, so calling it per file would wipe the one written
     * before it (front vanishes when back is written). Callers fake the disk once.
     */
    private function idCardPngFile(string $path): File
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
     * FRONT AND BACK SIDE BY SIDE — the faces used to stack as two bordered boxes in
     * separate rows, which read as two unrelated cards.
     *
     * The marker is `data-id-card-faces` on purpose: asserting on Tailwind classes
     * would false-positive, because `sm:grid-cols-2` also appears in the ID-card
     * ACTIONS panel further down the same tab.
     */
    public function test_id_card_tab_renders_front_and_back_in_one_row(): void
    {
        $this->skipUnlessTrackBIntegrated();
        $this->actingAdmin();

        Storage::fake('private');
        $front = $this->idCardPngFile('id-cards/issues/front.png');
        $back = $this->idCardPngFile('id-cards/issues/back.png');

        $member = Member::factory()->create();
        IdCardIssue::factory()->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'file_id' => $front->id,
            'back_file_id' => $back->id,
        ]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'id-card')
            ->assertSeeHtml('data-id-card-faces="2"')
            ->assertSeeHtml('data-id-card-face="front"')
            ->assertSeeHtml('data-id-card-face="back"');
    }

    /**
     * With no back the front must NOT sit at half width next to an empty slot — the
     * faces grid degrades to a single centred column.
     */
    public function test_id_card_tab_renders_a_single_centred_face_when_there_is_no_back(): void
    {
        $this->skipUnlessTrackBIntegrated();
        $this->actingAdmin();

        Storage::fake('private');
        $front = $this->idCardPngFile('id-cards/issues/front.png');

        $member = Member::factory()->create();
        IdCardIssue::factory()->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'file_id' => $front->id,
            'back_file_id' => null,
        ]);

        Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'id-card')
            ->assertSeeHtml('data-id-card-faces="1"')
            ->assertSeeHtml('data-id-card-face="front"')
            ->assertDontSeeHtml('data-id-card-face="back"');
    }

    /**
     * The faces are inlined as base64 data-URIs (the private disk has no public URL),
     * NOT streamed through admin.id-cards.view — so this panel needs no `?v=`
     * cache-buster. Locking that in: if someone swaps the data-URIs for route URLs,
     * this fails and they must add the cache-buster the grid/modal carry.
     */
    public function test_id_card_tab_inlines_the_faces_as_data_uris_so_no_cache_buster_is_needed(): void
    {
        $this->skipUnlessTrackBIntegrated();
        $this->actingAdmin();

        Storage::fake('private');
        $front = $this->idCardPngFile('id-cards/issues/front.png');
        $back = $this->idCardPngFile('id-cards/issues/back.png');

        $member = Member::factory()->create();
        $issue = IdCardIssue::factory()->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'file_id' => $front->id,
            'back_file_id' => $back->id,
        ]);

        $html = Livewire::test(MemberForm::class, ['member' => $member])
            ->call('setTab', 'id-card')
            ->html();

        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringNotContainsString(
            route('admin.id-cards.view', $issue->id),
            $html,
            'The member ID-card tab inlines the faces; if it ever streams them it MUST add the ?v= cache-buster.'
        );
    }
}
