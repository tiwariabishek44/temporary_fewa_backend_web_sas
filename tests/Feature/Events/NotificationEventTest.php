<?php

namespace Tests\Feature\Events;

use App\Events\InvoiceIssued;
use App\Events\MembershipRequestStatusChanged;
use App\Events\NoticePublished;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\Notice;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class NotificationEventTest extends TestCase
{
    use RefreshDatabase;

    public function test_membership_status_change_event_can_be_dispatched(): void
    {
        Event::fake([MembershipRequestStatusChanged::class]);

        $request = MembershipRequest::factory()->create();

        MembershipRequestStatusChanged::dispatch($request, 'pending', 'approved');

        Event::assertDispatched(MembershipRequestStatusChanged::class);
    }

    public function test_invoice_issued_event_can_be_dispatched(): void
    {
        Event::fake([InvoiceIssued::class]);

        // Just test that the event can be dispatched with a mock invoice
        $invoice = new Invoice;
        $invoice->id = 1;

        InvoiceIssued::dispatch($invoice);

        Event::assertDispatched(InvoiceIssued::class);
    }

    public function test_notice_published_event_can_be_dispatched(): void
    {
        Event::fake([NoticePublished::class]);

        $notice = Notice::factory()->create();

        NoticePublished::dispatch($notice);

        Event::assertDispatched(NoticePublished::class);
    }
}
