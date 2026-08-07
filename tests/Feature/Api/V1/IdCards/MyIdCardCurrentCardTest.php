<?php

namespace Tests\Feature\Api\V1\IdCards;

use App\Http\Middleware\CheckModuleEnabled;
use App\Http\Middleware\EnsureMember;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

/**
 * me/id-card must serve only the member's CURRENT card (scopeCurrent):
 * superseded (replaced by a regenerate) and revoked cards are excluded, and the
 * envelope shape stays byte-identical (mobile forks parse the existing keys).
 */
class MyIdCardCurrentCardTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            EnsureMember::class,
            CheckModuleEnabled::class,
        ]);

        Storage::fake('private');
    }

    private function actingMember(): Member
    {
        $user = User::factory()->create();
        $member = Member::factory()->create(['user_id' => $user->id]);
        Sanctum::actingAs($user);

        return $member;
    }

    private function issueFor(Member $member, array $attrs = []): IdCardIssue
    {
        return IdCardIssue::factory()->create(array_merge([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'visible_to_member' => true,
        ], $attrs));
    }

    public function test_superseded_card_is_not_served_and_current_wins(): void
    {
        $member = $this->actingMember();

        $old = $this->issueFor($member, ['superseded_at' => now()]);
        $new = $this->issueFor($member);

        $card = $this->getJson('/api/v1/me/id-card')->assertOk()->json('data.id_card');

        $this->assertSame('ready', $card['status']);
        $this->assertSame($new->serial, $card['serial']);
        $this->assertNotSame($old->serial, $card['serial']);
    }

    public function test_revoked_card_is_not_served(): void
    {
        $member = $this->actingMember();
        $this->issueFor($member, ['revoked_at' => now()]);

        $card = $this->getJson('/api/v1/me/id-card')->assertOk()->json('data.id_card');

        // Only card is revoked → the member has no current card.
        $this->assertSame('none', $card['status']);
        $this->assertNull($card['serial']);
    }

    public function test_revoked_newest_falls_back_to_prior_current_card(): void
    {
        $member = $this->actingMember();

        $keep = $this->issueFor($member);
        $this->issueFor($member, ['revoked_at' => now()]);

        $card = $this->getJson('/api/v1/me/id-card')->assertOk()->json('data.id_card');

        $this->assertSame($keep->serial, $card['serial']);
    }

    public function test_envelope_keys_are_unchanged(): void
    {
        $member = $this->actingMember();
        $this->issueFor($member);

        $card = $this->getJson('/api/v1/me/id-card')->assertOk()->json('data.id_card');

        $this->assertSame([
            'status', 'serial', 'issued_at', 'valid_from', 'valid_until',
            'is_lifetime', 'has_back', 'front_url', 'back_url', 'verification_url',
        ], array_keys($card));
    }
}
