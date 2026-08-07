<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Models\AdminUser;
use App\Models\DocumentType;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Notice;
use App\Models\Notification;
use App\Models\SupportTicket;
use App\Models\User;
use Database\Factories\NewsFactory;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardAggregateTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_endpoint_returns_aggregate_payload(): void
    {
        Storage::fake('private');

        $user = User::factory()->create([
            'name' => 'John Doe',
            'phone' => '9800000000',
        ]);

        $membershipType = MembershipType::factory()->create([
            'is_active' => true,
            'name_en' => 'Regular',
            'is_lifetime' => false,
            'default_renewal_charge' => 5000,
            'period_months' => 12,
        ]);

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'is_lifetime' => false,
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'active',
            'term_start' => now()->subMonths(2),
            'term_end' => now()->addMonths(10),
            'is_lifetime' => false,
        ]);

        $documentType = DocumentType::factory()->create([
            'code' => 'citizenship',
        ]);

        $membershipRequest = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'needs_more_info',
            'payment_status' => 'pending',
            'needs_more_info_reason' => 'Upload clearer documents.',
        ]);

        Invoice::query()->create([
            'membership_request_id' => $membershipRequest->id,
            'member_id' => $member->id,
            'membership_term_id' => null,
            'status' => Invoice::STATUS_ISSUED,
            'amount_npr' => 5000,
            'issued_at' => now()->subDay(),
            'invoice_type' => 'initial',
            'reference_no' => 'INV-2025-00001',
        ]);

        Notification::factory()->create([
            'user_id' => $user->id,
            'title_en' => 'Welcome',
            'sent_at' => null,
        ]);

        SupportTicket::query()->create([
            'user_id' => $user->id,
            'status' => SupportTicket::STATUS_OPEN,
            'subject' => 'Need help',
            'reference' => 'TCK-1001',
            'category' => SupportTicket::CATEGORY_GENERAL,
        ]);

        Notice::factory()->create([
            'title_en' => 'Important Notice',
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
            'channel_mask' => 3,
            'created_by' => AdminUser::factory()->create()->id,
        ]);

        NewsFactory::new()->published()->create([
            'title_en' => 'New Policy',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/dashboard');

        $response->assertOk()
            ->assertJsonPath('data.dashboard.membership.status', 'active')
            ->assertJsonPath('data.dashboard.membership.is_lifetime', false)
            ->assertJsonPath('data.dashboard.request.requires_action', true)
            ->assertJsonPath('data.dashboard.invoices.pending_count', 1)
            ->assertJsonPath('data.dashboard.notifications.unread_count', 1)
            ->assertJsonPath('data.dashboard.support.open_tickets', 1)
            ->assertJsonPath('data.dashboard.content.notices.0.id', fn ($value) => ! empty($value))
            ->assertJsonPath('data.dashboard.content.news.0.id', fn ($value) => ! empty($value));
    }

    public function test_dashboard_flags_lifetime_membership(): void
    {
        $user = User::factory()->create([
            'name' => 'Lifetime Member',
            'is_member' => true,
        ]);

        $membershipType = MembershipType::factory()->create([
            'is_active' => true,
            'is_lifetime' => true,
            'name_en' => 'Lifetime',
            'period_months' => 0,
            'default_renewal_charge' => 0,
        ]);

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'is_lifetime' => true,
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'active',
            'term_start' => now()->subYears(2),
            'term_end' => null,
            'is_lifetime' => true,
            'grace_expires_at' => null,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/dashboard');

        $response->assertOk()
            ->assertJsonPath('data.dashboard.membership.is_lifetime', true)
            ->assertJsonPath('data.dashboard.membership.term_end', null);
    }
}
