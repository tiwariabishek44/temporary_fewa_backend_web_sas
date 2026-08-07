<?php

namespace Tests\Feature\Api\V1\IdCards;

use App\Http\Middleware\CheckModuleEnabled;
use App\Http\Middleware\EnsureMember;
use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class MyIdCardEndpointTest extends TestCase
{
    use RefreshTwoDatabases;

    // 1×1 PNG.
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkAAIAAAoAAv/lxKUAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        // Tenancy routing + module/member gates are not the subject of these
        // tests (they 404 without a bootstrapped tenant domain locally); the
        // `signed` gate on the image routes is exercised on purpose below.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            EnsureMember::class,
            CheckModuleEnabled::class,
        ]);

        Storage::fake('private');
    }

    private function memberUser(): User
    {
        $user = User::factory()->create();
        Member::factory()->create(['user_id' => $user->id]);

        return $user;
    }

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

    public function test_ready_card_returns_signed_urls_that_resolve(): void
    {
        $user = $this->memberUser();
        Sanctum::actingAs($user);
        $member = $user->member;

        $template = IdCardTemplate::factory()->create(['is_default' => true]);
        $front = $this->storedFile('front-a');
        $back = $this->storedFile('back-a');

        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'issued_at' => now(),
            'valid_from' => now()->toDateString(),
            'valid_until' => now()->addYear()->toDateString(),
            'file_id' => $front->id,
            'back_file_id' => $back->id,
            'visible_to_member' => true,
        ]);

        $res = $this->getJson('/api/v1/me/id-card');
        $res->assertOk();

        $card = $res->json('data.id_card');
        $this->assertSame('ready', $card['status']);
        $this->assertSame($issue->serial, $card['serial']);
        $this->assertTrue($card['has_back']);
        $this->assertFalse($card['is_lifetime']);
        $this->assertNotNull($card['front_url']);
        $this->assertNotNull($card['back_url']);
        $this->assertStringContainsString('signature=', $card['front_url']);
        $this->assertNotNull($card['verification_url']);

        // The signed front URL resolves without an auth header and streams PNG bytes.
        $img = $this->get($card['front_url']);
        $img->assertOk();
        $this->assertSame("\x89PNG", substr($img->streamedContent(), 0, 4));
    }

    public function test_pending_draft_is_generating_with_null_urls(): void
    {
        $user = $this->memberUser();
        Sanctum::actingAs($user);

        IdCardIssue::factory()->create([
            'recipient_type' => 'member',
            'recipient_id' => $user->member->id,
            'status' => IdCardIssue::STATUS_DRAFT,
            'render_status' => 'pending',
            'render_error' => null,
            'visible_to_member' => true,
        ]);

        $card = $this->getJson('/api/v1/me/id-card')->assertOk()->json('data.id_card');

        $this->assertSame('generating', $card['status']);
        $this->assertNull($card['front_url']);
        $this->assertNull($card['back_url']);
    }

    public function test_failed_draft_is_failed(): void
    {
        $user = $this->memberUser();
        Sanctum::actingAs($user);

        IdCardIssue::factory()->create([
            'recipient_type' => 'member',
            'recipient_id' => $user->member->id,
            'status' => IdCardIssue::STATUS_DRAFT,
            'render_status' => 'failed',
            'render_error' => 'boom',
            'visible_to_member' => true,
        ]);

        $card = $this->getJson('/api/v1/me/id-card')->assertOk()->json('data.id_card');

        $this->assertSame('failed', $card['status']);
        $this->assertNull($card['front_url']);
    }

    public function test_latest_issue_wins_regardless_of_status(): void
    {
        $user = $this->memberUser();
        Sanctum::actingAs($user);
        $member = $user->member;

        // Older generated card, then a newer still-generating one.
        IdCardIssue::factory()->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
        ]);
        IdCardIssue::factory()->create([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_DRAFT,
            'render_status' => 'pending',
        ]);

        $card = $this->getJson('/api/v1/me/id-card')->assertOk()->json('data.id_card');

        $this->assertSame('generating', $card['status']);
    }

    public function test_no_issue_returns_none_shape(): void
    {
        $user = $this->memberUser();
        Sanctum::actingAs($user);

        $card = $this->getJson('/api/v1/me/id-card')->assertOk()->json('data.id_card');

        $this->assertSame('none', $card['status']);
        $this->assertNull($card['serial']);
        $this->assertNull($card['front_url']);
        $this->assertNull($card['back_url']);
        $this->assertNull($card['verification_url']);
        $this->assertFalse($card['has_back']);
    }

    public function test_signed_image_route_rejects_tampered_signature(): void
    {
        // Keep the `signed` gate active for this route — it is the subject here.
        $template = IdCardTemplate::factory()->create();
        $front = $this->storedFile('front-tamper');

        $issue = IdCardIssue::factory()->for($template, 'template')->create([
            'recipient_type' => 'member',
            'status' => IdCardIssue::STATUS_GENERATED,
            'file_id' => $front->id,
            'visible_to_member' => true,
        ]);

        $url = URL::temporarySignedRoute(
            'api.v1.id-cards.image.front',
            now()->addMinutes(45),
            ['idCardIssue' => $issue->id],
        );

        // Valid signature streams bytes.
        $this->get($url)->assertOk();

        // Tampered signature is rejected.
        $this->get($url.'tampered')->assertForbidden();

        // Missing signature is rejected.
        $this->get(route('api.v1.id-cards.image.front', $issue))->assertForbidden();
    }
}
