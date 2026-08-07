<?php

namespace Tests\Feature\Admin\Availability;

use App\Livewire\Admin\Availability\AvailabilitySubmissionsPage;
use App\Models\AdminUser;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilitySubmission;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilitySubmissionsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_mount_requires_moderate_permission(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $network = AvailabilityNetwork::factory()->create(['status' => 'published']);

        Livewire::test(AvailabilitySubmissionsPage::class, ['network' => $network])
            ->assertStatus(403);
    }

    public function test_approve_promotes_the_pending_submission(): void
    {
        $network = $this->networkAsModerator();
        $submission = $this->pendingSubmission($network, [
            'is_available' => true,
            'custom_fields' => ['stock_note_en' => 'Two vials'],
        ]);

        Livewire::test(AvailabilitySubmissionsPage::class, ['network' => $network])
            ->call('approve', $submission->id)
            ->assertHasNoErrors();

        $submission->refresh();
        $this->assertSame('approved', $submission->status);
        $this->assertTrue($submission->is_published);
        $this->assertTrue($submission->is_available);
        $this->assertSame(['stock_note_en' => 'Two vials'], $submission->custom_fields);
        $this->assertNull($submission->pending);
    }

    public function test_reject_with_reason_sets_status_and_reason(): void
    {
        $network = $this->networkAsModerator();
        $submission = $this->pendingSubmission($network);

        Livewire::test(AvailabilitySubmissionsPage::class, ['network' => $network])
            ->set('rejectReason', 'Photo missing')
            ->call('reject', $submission->id)
            ->assertHasNoErrors();

        $submission->refresh();
        $this->assertSame('rejected', $submission->status);
        $this->assertSame('Photo missing', $submission->reject_reason);
        $this->assertNotNull($submission->rejected_at);
    }

    public function test_reject_without_reason_fails_validation(): void
    {
        $network = $this->networkAsModerator();
        $submission = $this->pendingSubmission($network);

        Livewire::test(AvailabilitySubmissionsPage::class, ['network' => $network])
            ->call('reject', $submission->id)
            ->assertHasErrors('rejectReason');

        $submission->refresh();
        $this->assertSame('pending', $submission->status);
    }

    public function test_cannot_approve_a_submission_belonging_to_another_network(): void
    {
        $network = $this->networkAsModerator();
        $other = AvailabilityNetwork::factory()->create(['status' => 'published']);
        $foreignSubmission = $this->pendingSubmission($other);

        // approve()/reject() scope their lookup with
        // where('network_id', $this->networkId)->findOrFail($id), so a
        // foreign-network id raises ModelNotFoundException. As documented in
        // AvailabilityFieldsPageTest, Livewire::test() rethrows this raw
        // rather than converting it to a 404 response, so expectException()
        // is the idiom used to assert it here.
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        try {
            Livewire::test(AvailabilitySubmissionsPage::class, ['network' => $network])
                ->call('approve', $foreignSubmission->id);
        } finally {
            $foreignSubmission->refresh();
            $this->assertSame('pending', $foreignSubmission->status);
        }
    }

    private function networkAsModerator(): AvailabilityNetwork
    {
        $admin = AdminUser::factory()->create();
        $p = Permission::query()->firstOrCreate(
            ['name' => 'availability.moderate'],
            ['display_name' => 'Moderate', 'group' => 'availability']
        );
        $admin->permissions()->syncWithoutDetaching([$p->id]);
        session()->start();
        $this->actingAs($admin, 'admin');

        return AvailabilityNetwork::factory()->create(['status' => 'published']);
    }

    /**
     * Build a pending submission directly (status=pending + pending json +
     * business snapshot), bypassing the owner-facing submitForOwner flow
     * since these tests only exercise the moderation actions.
     */
    private function pendingSubmission(AvailabilityNetwork $network, array $pending = ['is_available' => true, 'custom_fields' => []]): AvailabilitySubmission
    {
        return AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'status' => 'pending',
            'pending' => $pending,
            'submitted_at' => now(),
        ]);
    }
}
