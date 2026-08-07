<?php

namespace Tests\Feature\Livewire;

use App\Events\NewsPublished;
use App\Events\NoticePublished;
use App\Events\PressReleasePublished;
use App\Livewire\Admin\Cms\NewsCategoryForm;
use App\Livewire\Admin\Cms\NewsCategoryTable;
use App\Livewire\Admin\Cms\NewsForm;
use App\Livewire\Admin\Cms\NewsTable;
use App\Livewire\Admin\Cms\NoticeDeliveryReport;
use App\Livewire\Admin\Cms\NoticeForm;
use App\Livewire\Admin\Cms\NoticeTable;
use App\Livewire\Admin\Cms\PressReleaseForm;
use App\Livewire\Admin\Cms\PressReleaseTable;
use App\Models\AdminUser;
use App\Models\MembershipType;
use App\Models\News;
use App\Models\NewsCategory;
use App\Models\Notice;
use App\Models\Permission;
use App\Models\PressRelease;
use App\Models\Role;
use App\Support\Time\KathmanduDateTime;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminNewsAndNoticesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_news_routes_require_permission(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.cms.news.index'))
            ->assertForbidden();
    }

    public function test_news_category_routes_require_permission(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.cms.news.categories.index'))
            ->assertForbidden();
    }

    public function test_notice_routes_require_permission(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.cms.notices.index'))
            ->assertForbidden();
    }

    public function test_superadmin_can_view_news_index(): void
    {
        $superadmin = $this->makeSuperAdmin();

        $this->actingAs($superadmin, 'admin')
            ->get(route('admin.cms.news.index'))
            ->assertOk();
    }

    public function test_superadmin_can_view_news_edit_page(): void
    {
        $superadmin = $this->makeSuperAdmin();
        $news = News::factory()->create([
            'title_en' => 'Existing Story',
            'publish_status' => 'draft',
        ]);

        $this->actingAs($superadmin, 'admin')
            ->get(route('admin.cms.news.edit', $news))
            ->assertOk();
    }

    public function test_superadmin_can_create_news_draft(): void
    {
        $superadmin = $this->makeSuperAdmin();

        Livewire::actingAs($superadmin, 'admin')
            ->test(NewsForm::class)
            ->set('titleEn', 'Bilingual Launch')
            ->set('summaryEn', 'Summary text')
            ->set('bodyEn', '<p>Body</p>')
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.cms.news.index'));

        $this->assertDatabaseHas('news', [
            'title_en' => 'Bilingual Launch',
            'publish_status' => 'draft',
        ]);
    }

    public function test_superadmin_can_publish_news_article(): void
    {
        $superadmin = $this->makeSuperAdmin();

        Livewire::actingAs($superadmin, 'admin')
            ->test(NewsForm::class)
            ->set('titleEn', 'Policy Update')
            ->set('summaryEn', 'Policy summary')
            ->set('bodyEn', '<p>Policy body</p>')
            ->call('savePublished')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.cms.news.index'));

        $this->assertDatabaseHas('news', [
            'title_en' => 'Policy Update',
            'publish_status' => 'published',
        ]);
    }

    public function test_publishing_news_via_form_dispatches_event(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([NewsPublished::class]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NewsForm::class)
            ->set('titleEn', 'Fresh Headline')
            ->set('summaryEn', 'Summary')
            ->set('bodyEn', '<p>Body</p>')
            ->call('savePublished')
            ->assertHasNoErrors();

        Event::assertDispatched(NewsPublished::class);
    }

    public function test_publishing_news_via_table_dispatches_event(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([NewsPublished::class]);

        $news = News::factory()->create(['publish_status' => 'draft']);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NewsTable::class)
            ->call('publish', $news->id);

        Event::assertDispatched(NewsPublished::class);
    }

    public function test_republishing_already_published_news_does_not_redispatch(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([NewsPublished::class]);

        // Already published — calling publish again must not re-notify.
        $news = News::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NewsTable::class)
            ->call('publish', $news->id);

        Event::assertNotDispatched(NewsPublished::class);
    }

    public function test_publishing_press_release_via_form_dispatches_event(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([PressReleasePublished::class]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(PressReleaseForm::class)
            ->set('titleEn', 'Official Statement')
            ->set('summaryEn', 'Summary')
            ->set('bodyEn', '<p>Body</p>')
            ->call('savePublished')
            ->assertHasNoErrors();

        Event::assertDispatched(PressReleasePublished::class);
    }

    public function test_republishing_already_published_press_release_does_not_redispatch(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([PressReleasePublished::class]);

        $pressRelease = PressRelease::factory()->create([
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(PressReleaseTable::class)
            ->call('publish', $pressRelease->id);

        Event::assertNotDispatched(PressReleasePublished::class);
    }

    public function test_superadmin_can_view_notice_edit_page(): void
    {
        $superadmin = $this->makeSuperAdmin();
        $notice = Notice::factory()->create([
            'title_en' => 'Existing Notice',
            'publish_status' => 'draft',
        ]);

        $this->actingAs($superadmin, 'admin')
            ->get(route('admin.cms.notices.edit', $notice))
            ->assertOk();
    }

    public function test_notice_edit_mount_handles_null_validity_window(): void
    {
        // Regression: optional($x)?->copy()->setTimezone() threw a fatal Error
        // when valid_from/valid_to were null, 500ing the edit screen. The
        // null-safe chain must short-circuit to null instead.
        $superadmin = $this->makeSuperAdmin();
        $notice = Notice::factory()->create([
            'title_en' => 'No Validity Window',
            'publish_status' => 'draft',
            'valid_from' => null,
            'valid_to' => null,
        ]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NoticeForm::class, ['notice' => $notice])
            ->assertSet('validFrom', null)
            ->assertSet('validTo', null);
    }

    public function test_notice_edit_mount_formats_validity_window_as_kathmandu_wall_time(): void
    {
        $superadmin = $this->makeSuperAdmin();

        // Stored UTC instants; expect them rendered back as Kathmandu wall time
        // (UTC + 5h45m) in the datetime-local format the inputs use.
        $validFromUtc = Carbon::parse('2026-06-14 06:15:00', 'UTC');
        $validToUtc = Carbon::parse('2026-06-20 12:00:00', 'UTC');

        $notice = Notice::factory()->create([
            'title_en' => 'Bounded Validity Window',
            'publish_status' => 'draft',
            'valid_from' => $validFromUtc,
            'valid_to' => $validToUtc,
        ]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NoticeForm::class, ['notice' => $notice])
            ->assertSet('validFrom', $validFromUtc->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i'))
            ->assertSet('validTo', $validToUtc->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i'));
    }

    public function test_superadmin_can_publish_notice(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([NoticePublished::class]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NoticeForm::class)
            ->set('titleEn', 'Urgent Maintenance')
            ->set('bodyEn', '<p>Maintenance window</p>')
            ->call('savePublished')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.cms.notices.index'));

        $this->assertDatabaseHas('notices', [
            'title_en' => 'Urgent Maintenance',
            'publish_status' => 'published',
        ]);

        Event::assertDispatched(NoticePublished::class);
    }

    public function test_news_table_can_toggle_featured(): void
    {
        $superadmin = $this->makeSuperAdmin();
        $news = News::factory()->create([
            'title_en' => 'Feature Story',
            'publish_status' => 'draft',
            'is_featured' => false,
        ]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NewsTable::class)
            ->call('toggleFeatured', $news->id)
            ->assertDispatched('notify');

        $this->assertTrue($news->fresh()->is_featured);
    }

    public function test_notice_table_publish_action_requires_publish_permission(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->create([
            'name' => 'notice_editor',
            'display_name' => 'Notice Editor',
        ]);
        $managePermission = Permission::query()->where('name', 'cms.notices.manage')->firstOrFail();
        $role->permissions()->attach($managePermission->id);
        $admin->roles()->attach($role);

        $notice = Notice::factory()->create(['publish_status' => 'draft']);

        Livewire::actingAs($admin, 'admin')
            ->test(NoticeTable::class)
            ->call('publish', $notice->id)
            ->assertHasErrors(['status']);
    }

    public function test_superadmin_can_manage_news_categories(): void
    {
        $superadmin = $this->makeSuperAdmin();

        Livewire::actingAs($superadmin, 'admin')
            ->test(NewsCategoryForm::class)
            ->set('form.name_en', 'Announcements')
            ->set('form.order_index', 150)
            ->set('form.is_active', false)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.cms.news.categories.index'));

        $category = NewsCategory::query()->where('slug', 'announcements')->first();
        $this->assertNotNull($category);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NewsCategoryTable::class)
            ->call('toggleActive', $category->id)
            ->assertDispatched('notify');

        $this->assertDatabaseHas('news_categories', [
            'id' => $category->id,
            'is_active' => 1,
        ]);
    }

    public function test_superadmin_can_schedule_notice_for_future_delivery(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([NoticePublished::class]);

        $scheduledAt = Carbon::now()->addHour()->format('Y-m-d\TH:i');

        Livewire::actingAs($superadmin, 'admin')
            ->test(NoticeForm::class)
            ->set('titleEn', 'Scheduled Alert')
            ->set('bodyEn', '<p>Scheduled body</p>')
            ->set('deliveryTiming', 'schedule')
            ->set('scheduledFor', $scheduledAt)
            ->call('savePublished')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.cms.notices.index'));

        Event::assertNotDispatched(NoticePublished::class);

        $notice = Notice::query()->where('title_en', 'Scheduled Alert')->first();
        $this->assertNotNull($notice);
        $this->assertSame('published', $notice->publish_status);
        $this->assertNotNull($notice->scheduled_for);
        $this->assertTrue($notice->scheduled_for->greaterThan(Carbon::now()));
    }

    public function test_notice_form_persists_extended_audience_filters(): void
    {
        $superadmin = $this->makeSuperAdmin();
        $membershipType = MembershipType::factory()->create([
            'default_renewal_charge' => 5000,
            'period_months' => 12,
        ]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NoticeForm::class)
            ->set('titleEn', 'Segmented Cohort Notice')
            ->set('bodyEn', '<p>Segmented content</p>')
            ->set('broadcastAll', false)
            ->set('audienceMembershipTypeIds', [$membershipType->id])
            ->set('audienceAccountSources', ['admin_manual'])
            ->set('audienceActiveState', 'active')
            ->set('audienceLifetime', 'lifetime')
            ->set('audienceLocales', ['en'])
            ->set('audienceExpiringWindow', '14')
            ->set('audienceMissingDocuments', true)
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.cms.notices.index'));

        $notice = Notice::query()->where('title_en', 'Segmented Cohort Notice')->firstOrFail();
        $this->assertSame('draft', $notice->publish_status);

        $snapshot = $notice->audience_snapshot;
        $this->assertFalse($snapshot['broadcast']);
        $this->assertEquals(['admin_manual'], $snapshot['account_source'] ?? []);
        $this->assertEquals(['en'], $snapshot['preferred_locales'] ?? []);
        $this->assertTrue($snapshot['member_is_active']);
        $this->assertTrue($snapshot['member_is_lifetime']);
        $this->assertEquals(14, $snapshot['expiring_within_days']);
        $this->assertTrue($snapshot['missing_documents']);
    }

    public function test_notice_table_filters_by_membership_status(): void
    {
        $superadmin = $this->makeSuperAdmin();

        Notice::factory()->create([
            'title_en' => 'Broadcast Notice',
            'publish_status' => 'published',
            'published_at' => Carbon::now(),
            'audience_snapshot' => ['broadcast' => true],
        ]);

        $targeted = Notice::factory()->create([
            'title_en' => 'Targeted Notice',
            'publish_status' => 'published',
            'published_at' => Carbon::now(),
            'audience_snapshot' => [
                'broadcast' => false,
                'membership_status' => ['active'],
            ],
        ]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NoticeTable::class)
            ->set('audience', 'targeted')
            ->set('membershipStatus', 'active')
            ->assertSee($targeted->title_en)
            ->assertDontSee('Broadcast Notice');
    }

    public function test_notice_table_filters_by_account_source_and_locale(): void
    {
        $superadmin = $this->makeSuperAdmin();

        $manualNotice = Notice::factory()->create([
            'title_en' => 'Manual Cohort',
            'publish_status' => 'published',
            'published_at' => Carbon::now(),
            'audience_snapshot' => [
                'broadcast' => false,
                'account_source' => ['admin_manual'],
                'preferred_locales' => ['en'],
            ],
        ]);

        Notice::factory()->create([
            'title_en' => 'Import Cohort',
            'publish_status' => 'published',
            'published_at' => Carbon::now(),
            'audience_snapshot' => [
                'broadcast' => false,
                'account_source' => ['admin_import'],
                'preferred_locales' => ['ne'],
            ],
        ]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NoticeTable::class)
            ->set('audience', 'targeted')
            ->set('accountSource', 'admin_manual')
            ->set('locale', 'en')
            ->assertSee($manualNotice->title_en)
            ->assertDontSee('Import Cohort');
    }

    public function test_notice_delivery_report_retry_dispatch_triggers_event(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([NoticePublished::class]);

        $notice = Notice::factory()->create([
            'title_en' => 'Retry Notice',
            'publish_status' => 'published',
            'published_at' => Carbon::now()->subMinute(),
            'channel_mask' => 3,
        ]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NoticeDeliveryReport::class)
            ->call('retryDispatch', $notice->id)
            ->assertDispatched('notify');

        Event::assertDispatched(NoticePublished::class);
    }

    private function makeSuperAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        return $admin;
    }
}
