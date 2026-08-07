<?php

namespace Tests\Feature\Web;

use App\Http\Middleware\CheckModuleEnabled;
use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\User;
use App\Support\Members\MemberIdCardAccess;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * GET /dashboard/id-card/{side}  (side ∈ front|back) — the member-scoped stream of
 * ONE face of the signed-in member's own rendered ID card.
 *
 * ── THE IDOR PROPERTY THIS FILE EXISTS TO PROVE ──────────────────────────────
 * There is NO identifier in the URL. Member A and member B request the
 * BYTE-IDENTICAL string `/dashboard/id-card/front` and each receive only their
 * OWN bytes, because the issue is resolved purely from
 * `auth('web')->user()->member`. There is nothing to tamper with — no issue id,
 * no member id, no file id, not even in a query string.
 *
 * This repo has a documented IDOR bug class (`file_id` resolvers that checked
 * scope/collection but never the requesting user — no `files.user_id` column
 * existed to check). The design here removes the parameter entirely rather than
 * validating it, and the controller STILL re-asserts ownership
 * (recipient_type/recipient_id/visible_to_member) as defence in depth.
 *
 * Every miss is a 404 — never a 403 (which confirms a resource exists) and never
 * a 500. A card-less member gets a 404, not somebody else's card.
 */
class MemberIdCardImageRouteTest extends TestCase
{
    use RefreshDatabase;

    private const ALICE_FRONT = 'ALICE-FRONT-BYTES';

    private const ALICE_BACK = 'ALICE-BACK-BYTES';

    private const BOB_FRONT = 'BOB-FRONT-BYTES';

    protected function setUp(): void
    {
        parent::setUp();

        // Same harness as tests/Feature/Livewire/User/Invoices/MemberInvoicesRouteTest:
        // these routes sit in the `module:cms_pages` + `auth:web` group in
        // routes/tenant-web.php, only reachable through domain-based tenancy
        // identification, which does not resolve in the test harness. The auth:web
        // gate — the one under test — stays ON.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            CheckModuleEnabled::class,
        ]);

        Storage::fake('private');

        // The current-issue lookup is memoised in the container, which is NOT
        // rebuilt between requests inside one test (unlike PHP-FPM). Clear it so a
        // mid-test revoke/mutation is actually observed.
        MemberIdCardAccess::flush();
    }

    /** The URL every member hits — deliberately identical for everyone. */
    private function url(string $side, bool $download = false): string
    {
        return route('dashboard.id-card.image', ['side' => $side])
            .($download ? '?download=1' : '');
    }

    private function memberUser(array $userAttrs = [], array $memberAttrs = []): array
    {
        $user = User::factory()->create(array_merge(['is_member' => true], $userAttrs));

        $member = Member::factory()->create(array_merge([
            'user_id' => $user->id,
            'is_active' => true,
        ], $memberAttrs));

        return [$user, $member];
    }

    private function storedFile(string $name, string $bytes): File
    {
        $path = "id-cards/issues/{$name}.png";
        Storage::disk('private')->put($path, $bytes);

        return File::factory()->create([
            'disk' => 'private',
            'path' => $path,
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
        ], $attrs));
    }

    // ────────────────────────────────────────────────────────────────────────
    // IDOR (mandatory)
    // ────────────────────────────────────────────────────────────────────────

    public function test_two_members_hit_the_identical_url_and_each_get_only_their_own_bytes(): void
    {
        [$alice, $aliceMember] = $this->memberUser();
        [$bob, $bobMember] = $this->memberUser();

        $this->issueFor($aliceMember, [
            'file_id' => $this->storedFile('alice-front', self::ALICE_FRONT)->id,
            'back_file_id' => $this->storedFile('alice-back', self::ALICE_BACK)->id,
        ]);
        $this->issueFor($bobMember, [
            'file_id' => $this->storedFile('bob-front', self::BOB_FRONT)->id,
        ]);

        // The URL carries NOTHING that identifies a member or an issue.
        $url = $this->url('front');
        $this->assertStringEndsWith('/dashboard/id-card/front', $url);
        $this->assertStringNotContainsString((string) $aliceMember->id, parse_url($url, PHP_URL_PATH));

        $aliceResponse = $this->actingAs($alice)->get($url);
        $aliceResponse->assertOk();
        $this->assertSame(self::ALICE_FRONT, $aliceResponse->streamedContent());

        MemberIdCardAccess::flush();

        $bobResponse = $this->actingAs($bob)->get($url);
        $bobResponse->assertOk();
        $this->assertSame(self::BOB_FRONT, $bobResponse->streamedContent());

        // The whole point: same URL, different bytes, no leakage either way.
        $this->assertNotSame($aliceResponse->streamedContent(), $bobResponse->streamedContent());
        $this->assertStringNotContainsString('BOB', $aliceResponse->streamedContent());
        $this->assertStringNotContainsString('ALICE', $bobResponse->streamedContent());
    }

    public function test_a_member_without_a_card_gets_404_not_someone_elses_bytes(): void
    {
        [, $aliceMember] = $this->memberUser();
        [$cardless] = $this->memberUser();

        $this->issueFor($aliceMember, [
            'file_id' => $this->storedFile('alice-front-solo', self::ALICE_FRONT)->id,
        ]);

        $response = $this->actingAs($cardless)->get($this->url('front'));

        // 404, not 403 (which would confirm a card exists) and emphatically not
        // Alice's PNG.
        $response->assertNotFound();
        $this->assertStringNotContainsString('ALICE', $response->getContent() ?: '');
    }

    public function test_a_user_with_no_member_row_at_all_gets_404(): void
    {
        $user = User::factory()->create(['is_member' => false]);

        $this->actingAs($user)->get($this->url('front'))->assertNotFound();
    }

    public function test_back_face_is_member_scoped_too(): void
    {
        [$alice, $aliceMember] = $this->memberUser();
        [$bob, $bobMember] = $this->memberUser();

        $this->issueFor($aliceMember, [
            'file_id' => $this->storedFile('a-front', self::ALICE_FRONT)->id,
            'back_file_id' => $this->storedFile('a-back', self::ALICE_BACK)->id,
        ]);
        // Bob's card is front-only: his back request must 404, not fall through to
        // Alice's back face.
        $this->issueFor($bobMember, [
            'file_id' => $this->storedFile('b-front', self::BOB_FRONT)->id,
            'back_file_id' => null,
        ]);

        $aliceBack = $this->actingAs($alice)->get($this->url('back'));
        $aliceBack->assertOk();
        $this->assertSame(self::ALICE_BACK, $aliceBack->streamedContent());

        MemberIdCardAccess::flush();

        $this->actingAs($bob)->get($this->url('back'))->assertNotFound();
    }

    // ────────────────────────────────────────────────────────────────────────
    // Response shape
    // ────────────────────────────────────────────────────────────────────────

    public function test_inline_response_is_cacheable_privately_and_not_an_attachment(): void
    {
        [$alice, $aliceMember] = $this->memberUser();
        $this->issueFor($aliceMember, [
            'file_id' => $this->storedFile('inline-front', self::ALICE_FRONT)->id,
        ]);

        $response = $this->actingAs($alice)->get($this->url('front'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');

        // `private`: a shared/CDN cache must never hold one member's card.
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringNotContainsString('public', $cacheControl);

        // The <img> path: inline, not a download prompt.
        $this->assertStringContainsString(
            'inline',
            (string) $response->headers->get('Content-Disposition'),
        );
    }

    public function test_download_flag_returns_a_named_attachment(): void
    {
        [$alice, $aliceMember] = $this->memberUser();
        $issue = $this->issueFor($aliceMember, [
            'file_id' => $this->storedFile('dl-front', self::ALICE_FRONT)->id,
        ]);

        $response = $this->actingAs($alice)->get($this->url('front', download: true));

        $response->assertOk();
        $this->assertSame(self::ALICE_FRONT, $response->streamedContent());

        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString($issue->serial.'-front.png', $disposition);

        $this->assertStringContainsString(
            'private',
            (string) $response->headers->get('Cache-Control'),
        );
    }

    // ────────────────────────────────────────────────────────────────────────
    // Every miss is a 404
    // ────────────────────────────────────────────────────────────────────────

    public function test_unknown_side_is_404(): void
    {
        [$alice, $aliceMember] = $this->memberUser();
        $this->issueFor($aliceMember, [
            'file_id' => $this->storedFile('side-front', self::ALICE_FRONT)->id,
        ]);

        // {side} is whitelisted to front|back at the route level, so anything else
        // never even reaches the controller.
        $this->actingAs($alice)->get('/dashboard/id-card/sideways')->assertNotFound();
        $this->actingAs($alice)->get('/dashboard/id-card/FRONT')->assertNotFound();
    }

    public function test_revoked_card_is_404(): void
    {
        [$alice, $aliceMember] = $this->memberUser();
        $this->issueFor($aliceMember, [
            'file_id' => $this->storedFile('revoked-front', self::ALICE_FRONT)->id,
            'revoked_at' => now(),
        ]);

        $this->actingAs($alice)->get($this->url('front'))->assertNotFound();
    }

    public function test_superseded_card_is_404(): void
    {
        [$alice, $aliceMember] = $this->memberUser();
        $this->issueFor($aliceMember, [
            'file_id' => $this->storedFile('superseded-front', self::ALICE_FRONT)->id,
            'superseded_at' => now(),
        ]);

        $this->actingAs($alice)->get($this->url('front'))->assertNotFound();
    }

    public function test_card_hidden_from_the_member_is_404(): void
    {
        [$alice, $aliceMember] = $this->memberUser();
        $this->issueFor($aliceMember, [
            'file_id' => $this->storedFile('hidden-front', self::ALICE_FRONT)->id,
            'visible_to_member' => false,
        ]);

        $this->actingAs($alice)->get($this->url('front'))->assertNotFound();
    }

    public function test_still_rendering_card_is_404(): void
    {
        [$alice, $aliceMember] = $this->memberUser();
        $this->issueFor($aliceMember, [
            'status' => IdCardIssue::STATUS_DRAFT,
            'render_status' => 'pending',
            'issued_at' => null,
            'file_id' => null,
        ]);

        $this->actingAs($alice)->get($this->url('front'))->assertNotFound();
    }

    public function test_ready_card_whose_bytes_are_missing_is_404_not_500(): void
    {
        [$alice, $aliceMember] = $this->memberUser();

        // File row exists; the blob behind it does not.
        $dangling = File::factory()->create([
            'disk' => 'private',
            'path' => 'id-cards/issues/gone/front.png',
            'mime_type' => 'image/png',
            'scope' => 'private',
            'collection' => 'id_card_issue_front',
        ]);

        $this->issueFor($aliceMember, ['file_id' => $dangling->id]);

        $this->actingAs($alice)->get($this->url('front'))->assertNotFound();
    }

    public function test_a_card_for_a_non_member_recipient_is_never_served_to_a_member(): void
    {
        [$alice, $aliceMember] = $this->memberUser();

        // A board-member card that happens to share the member's row id. The
        // recipient_type guard (not just recipient_id) is what stops this.
        $this->issueFor($aliceMember, [
            'recipient_type' => 'board_member',
            'file_id' => $this->storedFile('board-front', self::ALICE_FRONT)->id,
        ]);

        $this->actingAs($alice)->get($this->url('front'))->assertNotFound();
    }

    public function test_guest_is_not_served_any_bytes(): void
    {
        [, $aliceMember] = $this->memberUser();
        $this->issueFor($aliceMember, [
            'file_id' => $this->storedFile('guest-front', self::ALICE_FRONT)->id,
        ]);

        $response = $this->get($this->url('front'));

        // auth:web bounces the guest to login — never a 200, never any bytes.
        $this->assertContains($response->getStatusCode(), [302, 401, 404]);
        $this->assertStringNotContainsString('ALICE', $response->getContent() ?: '');
    }
}
