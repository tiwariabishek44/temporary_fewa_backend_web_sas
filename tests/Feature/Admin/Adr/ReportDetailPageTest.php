<?php

namespace Tests\Feature\Admin\Adr;

use App\Livewire\Admin\Adr\ReportDetailPage;
use App\Models\AdminUser;
use App\Models\AdrReport;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\User;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ReportDetailPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_with_view_permission_sees_report(): void
    {
        $report = AdrReport::factory()->create(['drug_name' => 'Amoxicillin']);

        $this->actingAsAdminWithPermissions(['adr.reports.view']);

        Livewire::test(ReportDetailPage::class, ['trackingId' => $report->tracking_id])
            ->assertSeeText('Amoxicillin')
            ->assertSeeText($report->tracking_id);
    }

    public function test_send_feedback_transitions_submitted_to_under_review(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->create([
            'status' => 'submitted',
            'member_id' => $member->id,
        ]);

        $this->actingAsAdminWithPermissions(['adr.reports.view', 'adr.reports.feedback']);

        Livewire::test(ReportDetailPage::class, ['trackingId' => $report->tracking_id])
            ->set('newFeedback', 'Please confirm the dose.')
            ->call('sendFeedback')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.adr.reports.index'));

        $this->assertSame('under_review', $report->fresh()->status);
        $this->assertSame(1, Notification::query()
            ->where('user_id', $user->id)
            ->where('type', 'adr.feedback')
            ->count());
    }

    public function test_send_feedback_on_already_under_review_report_does_not_regress_status(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->underReview()->create(['member_id' => $member->id]);

        $this->actingAsAdminWithPermissions(['adr.reports.view', 'adr.reports.feedback']);

        Livewire::test(ReportDetailPage::class, ['trackingId' => $report->tracking_id])
            ->set('newFeedback', 'Additional notes.')
            ->call('sendFeedback')
            ->assertHasNoErrors();

        $this->assertSame('under_review', $report->fresh()->status);
    }

    public function test_send_feedback_validates_empty_message(): void
    {
        $report = AdrReport::factory()->create(['status' => 'submitted']);

        $this->actingAsAdminWithPermissions(['adr.reports.view', 'adr.reports.feedback']);

        Livewire::test(ReportDetailPage::class, ['trackingId' => $report->tracking_id])
            ->set('newFeedback', '')
            ->call('sendFeedback')
            ->assertHasErrors(['newFeedback' => 'required']);
    }

    public function test_mark_reviewed_transitions_under_review_to_reviewed(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $report = AdrReport::factory()->underReview()->create(['member_id' => $member->id]);

        $this->actingAsAdminWithPermissions(['adr.reports.view', 'adr.reports.transition']);

        Livewire::test(ReportDetailPage::class, ['trackingId' => $report->tracking_id])
            ->call('markReviewed')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.adr.reports.index'));

        $this->assertSame('reviewed', $report->fresh()->status);
        $this->assertNotNull($report->fresh()->reviewed_at);
        $this->assertSame(1, Notification::query()
            ->where('user_id', $user->id)
            ->where('type', 'adr.report_closed')
            ->count());
    }

    public function test_mark_reviewed_on_submitted_report_adds_validation_error(): void
    {
        $report = AdrReport::factory()->create(['status' => 'submitted']);

        $this->actingAsAdminWithPermissions(['adr.reports.view', 'adr.reports.transition']);

        Livewire::test(ReportDetailPage::class, ['trackingId' => $report->tracking_id])
            ->call('markReviewed')
            ->assertHasErrors(['status']);

        // Status must not have changed.
        $this->assertSame('submitted', $report->fresh()->status);
    }

    public function test_admin_without_view_permission_is_forbidden(): void
    {
        $report = AdrReport::factory()->create();
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $thrown = null;
        try {
            Livewire::withoutLazyLoading()->test(ReportDetailPage::class, ['trackingId' => $report->tracking_id]);
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        if ($thrown === null) {
            $component = new ReportDetailPage;
            try {
                $component->mount($report->tracking_id);
                $this->fail('Expected mount() to abort with 403.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());

                return;
            }
        }

        $this->assertTrue(
            $thrown instanceof HttpException && $thrown->getStatusCode() === 403,
            'Expected 403 HttpException, got '.get_class($thrown).': '.$thrown->getMessage()
        );
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => 'adr',
                ],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
