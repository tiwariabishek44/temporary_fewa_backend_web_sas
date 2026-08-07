<?php

namespace Tests\Feature\Livewire\User\IdCard;

use App\Livewire\User\IdCard\Show;
use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use App\Support\Members\MemberIdCardAccess;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The member-facing digital ID card screen (/dashboard/id-card).
 *
 * WHAT THIS PAGE MUST DO. It renders the REAL, admin-issued card — the rendered
 * front/back PNGs hanging off the member's current IdCardIssue — not a lookalike
 * built from the profile. Before this change the component hand-built its own
 * card and never once read IdCardIssue, so a member was shown a convincing FAKE
 * while their official card sat unreachable on the private disk.
 *
 * THE BRANCHES (mutually exclusive — the labelled preview must NEVER appear
 * beside a real card):
 *   ready       → the issued PNGs + a Download for each face.
 *   preparing   → pending/rendering, with wire:poll so it self-heals.
 *   unavailable → failed, OR ready-but-the-bytes-are-gone. NEUTRAL copy only:
 *                 failure_reason/render_error carry ImagickException text and
 *                 absolute font paths and must never reach a member.
 *   preview     → verified member, no issue yet: the old hand-built card, badged.
 *   none        → not verified, no card: the pre-existing friendly state.
 *
 * THE GATE IS "HAS A CARD", NOT "IS VERIFIED". MembershipDeprovisioningService
 * clears users.is_member AND members.is_active when a term lapses, so a member
 * holding a valid card would otherwise lose it. An UNVERIFIED member who HOLDS a
 * card still sees that card here.
 *
 * NO IDOR: the member is ALWAYS derived from auth. There is no member/issue id in
 * the request, route, or query — not even on the image route this page links to
 * (see tests/Feature/Web/MemberIdCardImageRouteTest.php).
 */
class ShowTest extends TestCase
{
    use RefreshDatabase;

    /** 1×1 PNG — real magic bytes, so a streamed face is a genuine image. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkAAIAAAoAAv/lxKUAAAAASUVORK5CYII=';

    /** Monotonic so each created membership type gets a unique numeric code. */
    private int $typeCodeSeq = 10;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');

        // The access SSOT memoises the current-issue lookup in the container, and
        // the container is NOT rebuilt between requests inside one test. Start
        // every test from a clean memo.
        MemberIdCardAccess::flush();
    }

    private function makeType(string $en = 'Lifetime', string $ne = 'आजीवन'): MembershipType
    {
        return MembershipType::factory()->create([
            'code_numeric' => (string) (++$this->typeCodeSeq),
            'name_en' => $en,
            'name_ne' => $ne,
            'is_active' => true,
        ]);
    }

    /**
     * @return array{0: User, 1: Member, 2: MembershipType}
     */
    private function verifiedMember(array $userAttrs = [], array $memberAttrs = []): array
    {
        $user = User::factory()->create(array_merge([
            'name' => 'Sita Sharma',
            'is_member' => true,
        ], $userAttrs));

        $type = $this->makeType();

        $member = Member::factory()->create(array_merge([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'member_code' => 'LAK000042',
            'is_active' => true,
        ], $memberAttrs));

        return [$user, $member, $type];
    }

    /** A File row whose bytes really are on the faked private disk. */
    private function storedFile(string $name): File
    {
        $path = "id-cards/issues/{$name}.png";
        Storage::disk('private')->put($path, base64_decode(self::PNG));

        return File::factory()->create([
            'disk' => 'private',
            'path' => $path,
            'mime_type' => 'image/png',
            'scope' => 'private',
            'collection' => 'id_card_issue_front',
        ]);
    }

    /** A File row that points at a path with NO bytes behind it. */
    private function danglingFile(string $name = 'missing'): File
    {
        return File::factory()->create([
            'disk' => 'private',
            'path' => "id-cards/issues/gone/{$name}.png",
            'mime_type' => 'image/png',
            'scope' => 'private',
            'collection' => 'id_card_issue_front',
        ]);
    }

    private function issueFor(Member $member, array $attrs = []): IdCardIssue
    {
        $template = IdCardTemplate::factory()->create();

        return IdCardIssue::factory()->for($template, 'template')->create(array_merge([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'visible_to_member' => true,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'issued_at' => now(),
            'valid_until' => now()->addYear()->toDateString(),
        ], $attrs));
    }

    // ────────────────────────────────────────────────────────────────────────
    // The REAL card
    // ────────────────────────────────────────────────────────────────────────

    public function test_ready_card_renders_the_real_front_and_back_images_with_downloads(): void
    {
        [$user, $member] = $this->verifiedMember();

        $this->issueFor($member, [
            'file_id' => $this->storedFile('front-ready')->id,
            'back_file_id' => $this->storedFile('back-ready')->id,
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'ready')
            // Both faces stream from the member-scoped, id-less image route.
            ->assertSeeHtml('/dashboard/id-card/front?v=')
            ->assertSeeHtml('/dashboard/id-card/back?v=')
            // Each face carries a Download affordance (native attachment).
            ->assertSeeHtml('download=1')
            ->assertSee(__('id_card.card.download_front'))
            ->assertSee(__('id_card.card.download_back'))
            // The real card owns the page: the preview must NOT sit next to it.
            ->assertDontSee(__('id_card.preview.badge'))
            ->assertDontSee(__('id_card.preview.title'))
            ->assertDontSee(__('id_card.not_verified.title'));
    }

    public function test_front_only_card_renders_the_front_and_omits_the_back(): void
    {
        [$user, $member] = $this->verifiedMember();

        $this->issueFor($member, [
            'file_id' => $this->storedFile('front-only')->id,
            'back_file_id' => null,
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'ready')
            ->assertSeeHtml('/dashboard/id-card/front?v=')
            // No back face → no back <img> and no back Download.
            ->assertDontSeeHtml('/dashboard/id-card/back?v=')
            ->assertDontSee(__('id_card.card.download_back'));
    }

    /**
     * THE REGRESSION THIS WHOLE CHANGE EXISTS FOR.
     *
     * MembershipDeprovisioningService sets users.is_member = false AND
     * members.is_active = false when a term lapses. Under the old verified-only
     * gate this member — holding a perfectly valid, un-revoked, issued card — was
     * shown the "not verified yet" state instead of their card.
     */
    public function test_unverified_member_who_holds_a_card_still_sees_that_card(): void
    {
        [$user, $member] = $this->verifiedMember(
            userAttrs: ['is_member' => false],
            memberAttrs: ['is_active' => false],
        );

        $this->issueFor($member, [
            'file_id' => $this->storedFile('front-lapsed')->id,
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            // The membership predicate is genuinely false …
            ->assertSet('isVerified', false)
            // … and the card is shown anyway, because the gate is "has a card".
            ->assertSet('state', 'ready')
            ->assertSeeHtml('/dashboard/id-card/front?v=')
            ->assertDontSee(__('id_card.not_verified.title'));
    }

    public function test_ne_locale_renders_the_real_card_chrome_in_nepali(): void
    {
        app()->setLocale('ne');

        [$user, $member] = $this->verifiedMember();

        $this->issueFor($member, [
            'file_id' => $this->storedFile('front-ne')->id,
            'back_file_id' => $this->storedFile('back-ne')->id,
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'ready')
            ->assertSee(__('id_card.card.title'))          // तपाईंको आधिकारिक परिचयपत्र
            ->assertSee(__('id_card.card.download_front')) // अगाडिको भाग डाउनलोड
            ->assertSee(__('id_card.card.back'));
    }

    // ────────────────────────────────────────────────────────────────────────
    // Safe states — no 500, no leak, no broken <img>
    // ────────────────────────────────────────────────────────────────────────

    public function test_pending_render_shows_the_preparing_state_and_polls(): void
    {
        [$user, $member] = $this->verifiedMember();

        $this->issueFor($member, [
            'status' => IdCardIssue::STATUS_DRAFT,
            'render_status' => 'pending',
            'issued_at' => null,
            'file_id' => null,
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'preparing')
            ->assertSee(__('id_card.preparing.title'))
            // Polls, so the finished card replaces this block on its own.
            ->assertSeeHtml('wire:poll')
            // No image is emitted while the render is still running.
            ->assertDontSeeHtml('/dashboard/id-card/front?v=')
            // The preview must not sneak in beside a real (in-flight) card.
            ->assertDontSee(__('id_card.preview.badge'));
    }

    public function test_rendering_status_also_shows_the_preparing_state(): void
    {
        [$user, $member] = $this->verifiedMember();

        $this->issueFor($member, [
            'status' => IdCardIssue::STATUS_DRAFT,
            'render_status' => 'rendering',
            'issued_at' => null,
            'file_id' => null,
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'preparing')
            ->assertSee(__('id_card.preparing.title'));
    }

    /**
     * A failed render must degrade to NEUTRAL copy. failure_reason/render_error
     * carry raw ImagickException text and absolute font paths — rendering them to
     * a member is an information leak, not a helpful error message.
     */
    public function test_failed_render_shows_neutral_copy_and_never_leaks_the_failure_reason(): void
    {
        [$user, $member] = $this->verifiedMember();

        $reason = 'ImagickException: unable to read font `/usr/share/fonts/truetype/noto/NotoSansDevanagari.ttf`';

        $this->issueFor($member, [
            'status' => IdCardIssue::STATUS_DRAFT,
            'render_status' => 'failed',
            'render_error' => $reason,
            'failure_reason' => $reason,
            'issued_at' => null,
            'file_id' => null,
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()                                   // never a 500
            ->assertSet('state', 'unavailable')
            ->assertSee(__('id_card.unavailable.title'))
            ->assertSee(__('id_card.unavailable.body'))
            // The reason, and every fragment of it, stays server-side.
            ->assertDontSee($reason)
            ->assertDontSee('ImagickException')
            ->assertDontSee('/usr/share/fonts')
            ->assertDontSee('NotoSansDevanagari');
    }

    /**
     * Pipeline says ready; the blob is gone (manual cleanup, a restore that missed
     * storage/, a half-finished import). Degrade to the neutral state — NEVER an
     * <img> pointed at nothing, which renders as a broken-image glyph.
     */
    public function test_ready_card_with_missing_bytes_degrades_to_the_neutral_state(): void
    {
        [$user, $member] = $this->verifiedMember();

        $this->issueFor($member, [
            'file_id' => $this->danglingFile('front-gone')->id,
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'unavailable')
            ->assertSee(__('id_card.unavailable.title'))
            ->assertDontSeeHtml('/dashboard/id-card/front?v=');
    }

    /**
     * A ready card whose BACK bytes are missing is not a failure: front-only
     * templates are normal. The front renders; the back is simply omitted.
     */
    public function test_missing_back_bytes_do_not_break_a_ready_card(): void
    {
        [$user, $member] = $this->verifiedMember();

        $this->issueFor($member, [
            'file_id' => $this->storedFile('front-halfgone')->id,
            'back_file_id' => $this->danglingFile('back-gone')->id,
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'ready')
            ->assertSeeHtml('/dashboard/id-card/front?v=')
            ->assertDontSeeHtml('/dashboard/id-card/back?v=');
    }

    // ────────────────────────────────────────────────────────────────────────
    // Cards that must NOT be shown
    // ────────────────────────────────────────────────────────────────────────

    public function test_revoked_card_is_not_shown(): void
    {
        [$user, $member] = $this->verifiedMember();

        $this->issueFor($member, [
            'file_id' => $this->storedFile('front-revoked')->id,
            'revoked_at' => now(),
        ]);

        $this->actingAs($user);

        // Not "current" → not a card. The verified member falls back to the
        // labelled preview, never to the revoked card's image.
        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'preview')
            ->assertDontSeeHtml('/dashboard/id-card/front?v=');
    }

    public function test_superseded_card_is_not_shown(): void
    {
        [$user, $member] = $this->verifiedMember();

        $this->issueFor($member, [
            'file_id' => $this->storedFile('front-superseded')->id,
            'superseded_at' => now(),
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'preview')
            ->assertDontSeeHtml('/dashboard/id-card/front?v=');
    }

    public function test_card_hidden_from_member_is_not_shown(): void
    {
        [$user, $member] = $this->verifiedMember();

        $this->issueFor($member, [
            'file_id' => $this->storedFile('front-hidden')->id,
            'visible_to_member' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'preview')
            ->assertDontSeeHtml('/dashboard/id-card/front?v=');
    }

    /**
     * A member with only a hidden card and NO verification gets nothing at all —
     * not the card, not a preview.
     */
    public function test_unverified_member_with_only_a_hidden_card_gets_the_friendly_state(): void
    {
        [$user, $member] = $this->verifiedMember(
            userAttrs: ['is_member' => false],
            memberAttrs: ['member_code' => 'LAK000777', 'is_active' => false],
        );

        $this->issueFor($member, [
            'file_id' => $this->storedFile('front-hidden-unverified')->id,
            'visible_to_member' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'none')
            ->assertSee(__('id_card.not_verified.title'))
            ->assertDontSee('LAK000777')
            ->assertDontSeeHtml('/dashboard/id-card/front?v=');
    }

    // ────────────────────────────────────────────────────────────────────────
    // Preview / friendly fallbacks (pre-existing behaviour, now explicitly badged)
    // ────────────────────────────────────────────────────────────────────────

    public function test_verified_member_without_a_card_sees_a_clearly_labelled_preview(): void
    {
        [$user] = $this->verifiedMember();

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('isVerified', true)
            ->assertSet('state', 'preview')
            // The page is never empty: the profile-built card still renders …
            ->assertSee('Sita Sharma')
            ->assertSee('LAK000042')
            ->assertSee('Lifetime')
            // … but it is unmistakably badged as NOT the official card.
            ->assertSee(__('id_card.preview.badge'))
            ->assertSee(__('id_card.preview.title'))
            ->assertDontSee(__('id_card.not_verified.title'));
    }

    public function test_preview_carries_the_verification_link_and_qr(): void
    {
        [$user] = $this->verifiedMember();

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'preview')
            // Verify URL is derived from the member's own code.
            ->assertSee('/verify/member/LAK000042')
            // A QR data URI is rendered.
            ->assertSeeHtml('data:image/');
    }

    public function test_non_member_user_gets_friendly_not_verified_state_not_the_card(): void
    {
        $user = User::factory()->create([
            'name' => 'Ram Bahadur',
            'is_member' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()                                  // never a 403/500
            ->assertSet('isVerified', false)
            ->assertSet('state', 'none')
            ->assertSee(__('id_card.not_verified.title'))
            ->assertDontSee('LAK');                        // no member card / code
    }

    public function test_inactive_member_without_a_card_sees_the_friendly_state(): void
    {
        [$user] = $this->verifiedMember(
            memberAttrs: ['member_code' => 'LAK000099', 'is_active' => false],
        );

        $this->actingAs($user);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('isVerified', false)
            ->assertSet('state', 'none')
            ->assertSee(__('id_card.not_verified.title'))
            ->assertDontSee('LAK000099');
    }

    public function test_member_cannot_see_another_members_card_member_is_auth_scoped(): void
    {
        // Two distinct verified members, each holding their OWN issued card.
        [$alice, $aliceMember] = $this->verifiedMember(
            userAttrs: ['name' => 'Alice Verified'],
            memberAttrs: ['member_code' => 'LAK000111'],
        );
        [, $bobMember] = $this->verifiedMember(
            userAttrs: ['name' => 'Bob Verified'],
            memberAttrs: ['member_code' => 'LAK000222'],
        );

        $aliceIssue = $this->issueFor($aliceMember, [
            'file_id' => $this->storedFile('front-alice')->id,
        ]);
        $bobIssue = $this->issueFor($bobMember, [
            'file_id' => $this->storedFile('front-bob')->id,
        ]);

        // Acting as Alice — the component derives the member from auth only, so
        // Bob's serial can never surface, and there is no request param that could
        // be tampered with to reach Bob's card. The image URL itself is
        // byte-identical for both members: see MemberIdCardImageRouteTest.
        $this->actingAs($alice);

        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('state', 'ready')
            ->assertSee($aliceIssue->serial)
            ->assertDontSee($bobIssue->serial)
            ->assertDontSee('Bob Verified')
            ->assertDontSee('LAK000222');
    }

    public function test_guest_with_no_auth_user_never_renders_a_card(): void
    {
        // The route is auth:web gated in tenant-web.php (proven by route
        // registration). At the component level, with NO authenticated user, the
        // backstop must hold: never verified, never a card — only the friendly
        // state. (Tenant-web HTTP routes 404 without tenant context in tests, so
        // the gate is asserted at the component layer here.)
        Livewire::test(Show::class)
            ->assertOk()
            ->assertSet('isVerified', false)
            ->assertSet('state', 'none')
            ->assertSee(__('id_card.not_verified.title'))
            ->assertDontSee('LAK');
    }

    // ────────────────────────────────────────────────────────────────────────
    // Routing
    // ────────────────────────────────────────────────────────────────────────

    public function test_route_is_registered_and_auth_gated(): void
    {
        // The dashboard.id-card route must resolve to THIS component and sit
        // behind the auth:web middleware (the server-side backstop for guests).
        $route = app('router')->getRoutes()->getByName('dashboard.id-card');

        $this->assertNotNull($route, 'dashboard.id-card route is not registered');
        $this->assertStringContainsString(Show::class, (string) $route->getActionName());
        $this->assertContains('auth:web', $route->gatherMiddleware());
    }

    public function test_image_route_is_registered_auth_gated_and_carries_no_identifier(): void
    {
        $route = app('router')->getRoutes()->getByName('dashboard.id-card.image');

        $this->assertNotNull($route, 'dashboard.id-card.image route is not registered');
        $this->assertContains('auth:web', $route->gatherMiddleware());

        // The ONLY URL parameter is {side}, whitelisted to front|back. No issue id,
        // no member id — there is nothing to tamper with.
        $this->assertSame(['side'], $route->parameterNames());
        $this->assertSame('front|back', $route->wheres['side'] ?? null);
    }
}
