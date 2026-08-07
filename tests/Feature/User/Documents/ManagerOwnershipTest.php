<?php

namespace Tests\Feature\User\Documents;

use App\Livewire\User\Documents\Manager;
use App\Models\Member;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Cross-user document-overwrite IDOR guard for the member document manager.
 *
 * MemberDocument rows are keyed on membership_id, and $membershipId was a public
 * (client-mutable) Livewire property fed straight into updateOrCreate(). It is
 * now #[Locked] AND submitDocument() re-verifies the membership belongs to the
 * acting user before any write, so a crafted membership_id can no longer
 * overwrite another member's documents.
 *
 * The abort(403) is observed by calling submitDocument() on the live component
 * INSTANCE — abort() does not throw inside Livewire::test()'s request broker
 * (it renders the exception into a response instead).
 *
 * DB-dependent (tenant) — runs at the merge gate against a MySQL 8 test DB; the
 * tenant migration wave does not run on local MariaDB (see web/CLAUDE.md).
 */
class ManagerOwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_submit_document_aborts_403_for_another_members_membership(): void
    {
        $attacker = User::factory()->create();
        $attackerMember = Member::factory()->create(['user_id' => $attacker->id]);
        Membership::factory()->create(['member_id' => $attackerMember->id]);

        $victim = User::factory()->create();
        $victimMember = Member::factory()->create(['user_id' => $victim->id]);
        $victimMembership = Membership::factory()->create(['member_id' => $victimMember->id]);

        $this->actingAs($attacker, 'web');

        /** @var Manager $component */
        $component = Livewire::test(Manager::class)->instance();

        // Simulate a #[Locked]-bypass: point membershipId at the victim's term.
        $component->membershipId = $victimMembership->id;

        try {
            $component->submitDocument(1);
            $this->fail('submitDocument() did not abort for a foreign membership_id.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_submit_document_accepts_the_acting_members_own_membership(): void
    {
        $owner = User::factory()->create();
        $ownerMember = Member::factory()->create(['user_id' => $owner->id]);
        $ownerMembership = Membership::factory()->create(['member_id' => $ownerMember->id]);

        $this->actingAs($owner, 'web');

        /** @var Manager $component */
        $component = Livewire::test(Manager::class)->instance();

        $component->membershipId = $ownerMembership->id;

        // Own membership clears the ownership gate. With no matching requirement
        // (and no upload) submitDocument() returns early — the point is it does
        // NOT abort 403.
        $component->submitDocument(999999);

        $this->assertTrue(true, 'Own membership passed the ownership gate without a 403.');
    }
}
