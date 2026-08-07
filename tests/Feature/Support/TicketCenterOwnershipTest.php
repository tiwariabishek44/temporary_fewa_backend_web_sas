<?php

namespace Tests\Feature\Support;

use App\Livewire\User\Support\TicketCenter;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Support\SupportTicketService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Cross-user ticket-reply IDOR guard for the member Support ticket center.
 *
 * $selectedTicketId is #[Locked] AND every action re-resolves the ticket through
 * an owner-scoped query, so a member can neither SELECT nor REPLY-to another
 * user's ticket. Before the fix, selectTicket() adopted any id and sendReply()
 * did an unscoped SupportTicket::findOrFail(), letting a member post onto a
 * stranger's ticket.
 *
 * DB-dependent (tenant) — runs at the merge gate against a MySQL 8 test DB; the
 * tenant migration wave does not run on local MariaDB (see web/CLAUDE.md).
 */
class TicketCenterOwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function makeTicket(User $user, string $subject): SupportTicket
    {
        return app(SupportTicketService::class)->createTicket($user, [
            'subject' => $subject,
            'message' => 'Initial message',
            'category' => 'general',
        ]);
    }

    public function test_select_ticket_refuses_a_foreign_ticket(): void
    {
        $attacker = User::factory()->create();
        $victim = User::factory()->create();

        $attackerTicket = $this->makeTicket($attacker, 'Attacker own ticket');
        $victimTicket = $this->makeTicket($victim, 'Victim private ticket');

        $this->actingAs($attacker, 'web');

        Livewire::test(TicketCenter::class)
            // mount() already selected the attacker's own (only) ticket.
            ->assertSet('selectedTicketId', $attackerTicket->id)
            // Selecting the victim's ticket must be refused …
            ->call('selectTicket', $victimTicket->id)
            // … so selection stays on the attacker's own ticket, never the victim's.
            ->assertSet('selectedTicketId', $attackerTicket->id);
    }

    public function test_send_reply_cannot_post_to_a_foreign_ticket(): void
    {
        $attacker = User::factory()->create();
        $victim = User::factory()->create();

        $this->makeTicket($attacker, 'Attacker own ticket');
        $victimTicket = $this->makeTicket($victim, 'Victim private ticket');

        $this->actingAs($attacker, 'web');

        /** @var TicketCenter $component */
        $component = Livewire::test(TicketCenter::class)->instance();

        // Simulate a #[Locked]-bypass: force the victim's id onto the property.
        // The browser cannot do this (the prop is Locked), but this proves the
        // OWNER-SCOPED query inside sendReply() is the real guard, not the lock.
        $component->selectedTicketId = $victimTicket->id;
        $component->replyMessage = 'malicious reply';

        $victimMessagesBefore = $victimTicket->messages()->count();

        try {
            $component->sendReply();
            $this->fail('sendReply() resolved a foreign ticket instead of scoping to the owner.');
        } catch (ModelNotFoundException) {
            // Expected — the owner-scoped findOrFail found nothing for the attacker.
        }

        $this->assertSame(
            $victimMessagesBefore,
            $victimTicket->messages()->count(),
            'A reply leaked onto another user\'s ticket.'
        );
    }

    public function test_owner_can_reply_to_their_own_ticket(): void
    {
        $owner = User::factory()->create();
        $ticket = $this->makeTicket($owner, 'Owner ticket');

        $this->actingAs($owner, 'web');

        Livewire::test(TicketCenter::class)
            ->assertSet('selectedTicketId', $ticket->id)
            ->set('replyMessage', 'A genuine reply')
            ->call('sendReply')
            ->assertHasNoErrors();

        // Initial createTicket message + the reply.
        $this->assertSame(2, $ticket->messages()->count());
    }
}
