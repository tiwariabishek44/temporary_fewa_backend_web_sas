<?php

namespace Tests\Feature\SubOrgs;

use App\Livewire\Admin\Activities\ActivityForm;
use App\Livewire\Admin\AdBanner\AdBannerManagerPage;
use App\Livewire\Admin\Announcements\AnnouncementBannerManager;
use App\Livewire\Admin\Cms\AppSliderForm;
use App\Livewire\Admin\Cms\EventForm;
use App\Livewire\Admin\Cms\NewsForm;
use App\Livewire\Admin\Cms\NoticeForm;
use App\Livewire\Admin\Cms\PressReleaseForm;
use App\Livewire\Admin\Downloads\DownloadForm;
use App\Livewire\Admin\Media\AlbumForm;
use App\Models\Activity;
use App\Models\AdBanner;
use App\Models\AdminUser;
use App\Models\AnnouncementBanner;
use App\Models\AppSetting;
use App\Models\Banner;
use App\Models\Download;
use App\Models\Event;
use App\Models\MediaAlbum;
use App\Models\News;
use App\Models\Notice;
use App\Models\Permission;
use App\Models\PressRelease;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Livewire;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 11 (Sub-Orgs SP1 Phase A): per-item share-scope control on the
 * News/Notice admin forms. Covers the brief's three cases:
 *
 *  (a) a master admin can set `master_selected` + `share_targets` and have
 *      them persisted;
 *  (b) a suborg-scoped admin cannot reach master-only scopes -- proven both
 *      via the Phase A master-gate on the form itself (fix wave, see below)
 *      and, independently, via the option/validation logic those gates would
 *      otherwise stand in front of;
 *  (c) with the suborgs module OFF, the control is entirely absent and the
 *      form saves byte-identical to pre-Task-11 behaviour (no share_scope /
 *      share_targets write from THIS task's code -- SharesContent's own
 *      Task 5 `creating` default still applies underneath, unrelated).
 *
 * FIX WAVE (pre-merge security review) changed two things this file must
 * account for:
 *
 *  1. NewsForm/NoticeForm::mount() (+ persist()) now master-gate the whole
 *     form, mirroring NewsTable/NoticeTable's guardMasterOnly() -- there are
 *     no suborg-scoped content admins in Phase A (that's SP2), so a
 *     suborg-scoped admin can no longer even mount these forms. That makes
 *     `Livewire::test(NewsForm::class)` unusable for a suborg-scoped admin
 *     (mount() aborts with a 403 HttpException before the component ever
 *     renders). Those cases now use direct component instantiation +
 *     HttpException-catch, mirroring AdminContentScopingTest's/
 *     SharingPolicyPageTest's `test_suborg_scoped_admin_cannot_mount_*`
 *     idiom.
 *  2. The suborg-author share-scope OPTION logic (shareScopeOptions()/
 *     defaultShareScope(), policy-gated by SubOrgSharingPolicy) is built
 *     ahead for SP2, when suborg-scoped admins WILL get content
 *     permissions and the master-gate above will presumably be lifted or
 *     narrowed. That logic must stay covered even though it's currently
 *     unreachable through the gated form -- these cases now instantiate the
 *     component directly (skipping mount()'s gate entirely, since we're
 *     testing the option-building methods in isolation, not the routed
 *     form) and invoke shareScopeOptions()/defaultShareScope() via
 *     reflection (mirrors DocsTabSchemaTreeTest's
 *     `ReflectionMethod(...)->invoke()` idiom for protected component
 *     methods).
 *  3. The share-scope validation itself no longer trusts the tamperable
 *     public $isMasterAdmin property -- shareScopeOptions()/
 *     defaultShareScope() now call currentAdminIsMaster(), which re-derives
 *     master status from auth('admin')->user() on every call, so even a
 *     forged Livewire "syncInput" update setting isMasterAdmin=true can't
 *     smuggle the master-only options past Rule::in(). See
 *     test_tampered_is_master_admin_property_* below for the direct
 *     regression proof (component-level, since the master-gate above would
 *     otherwise mask the escalation by blocking the suborg admin from
 *     reaching the form at all).
 *
 * Mirrors AdminNewsAndNoticesTest's plain RefreshTwoDatabases idiom (no
 * CreatesTenant/tenant->run -- News/Notice/AdminUser/SubOrg all live on the
 * same default 'mysql' connection RefreshTwoDatabases already migrates as
 * the tenant DB, and Settings::isModuleEnabled() reads the fast
 * `app_settings.modules.*` mirror directly, no tenant() context required).
 * SubOrg rows are created via SubOrg::withoutEvents() to sidestep
 * SubOrgObserver's `tenant()->max_suborgs` cap check when no central Tenant
 * is booted -- same trick SharingPolicyPageTest/ContentApprovalQueueTest use
 * for their non-tenant-wrapped HTTP-smoke cases.
 */
class ContentShareScopeFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        Settings::flushCache();
        parent::tearDown();
    }

    // -----------------------------------------------------------------
    // (a) Master admin: master_selected + share_targets persists
    // -----------------------------------------------------------------

    public function test_master_admin_saving_news_with_master_selected_and_targets_persists_them(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $sibling = $this->makeSubOrg('sibling', 'Sibling');

        $admin = $this->adminWith(['cms.news.manage', 'cms.news.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(NewsForm::class)
            ->assertSet('isMasterAdmin', true)
            ->assertSet('shareScope', News::SHARE_SCOPE_MASTER_ALL)
            ->set('titleEn', 'Shared Announcement')
            ->set('summaryEn', 'Summary')
            ->set('bodyEn', '<p>Body</p>')
            ->set('shareScope', News::SHARE_SCOPE_MASTER_SELECTED)
            ->set('shareTargets', [$branch->id, $sibling->id])
            ->call('saveDraft')
            ->assertHasNoErrors();

        $news = News::query()->where('title_en', 'Shared Announcement')->firstOrFail();
        $this->assertSame(News::SHARE_SCOPE_MASTER_SELECTED, $news->share_scope);
        $this->assertEqualsCanonicalizing([$branch->id, $sibling->id], $news->share_targets);
    }

    public function test_master_admin_saving_notice_with_master_selected_and_targets_persists_them(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');

        $admin = $this->adminWith(['cms.notices.manage', 'cms.notices.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(NoticeForm::class)
            ->assertSet('shareScope', Notice::SHARE_SCOPE_MASTER_ALL)
            ->set('titleEn', 'Branch Notice')
            ->set('bodyEn', '<p>Body</p>')
            ->set('shareScope', Notice::SHARE_SCOPE_MASTER_SELECTED)
            ->set('shareTargets', [$branch->id])
            ->call('saveDraft')
            ->assertHasNoErrors();

        $notice = Notice::query()->where('title_en', 'Branch Notice')->firstOrFail();
        $this->assertSame(Notice::SHARE_SCOPE_MASTER_SELECTED, $notice->share_scope);
        $this->assertSame([$branch->id], $notice->share_targets);
    }

    /**
     * Task 14 (Sub-Orgs SP1 Phase B): EventForm mirrors NewsForm/NoticeForm's
     * Task 11 wiring exactly, applied to the first Phase B content model.
     */
    public function test_master_admin_saving_event_with_master_selected_and_targets_persists_them(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $sibling = $this->makeSubOrg('sibling', 'Sibling');

        $admin = $this->adminWith(['cms.events.manage', 'cms.events.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(EventForm::class)
            ->assertSet('isMasterAdmin', true)
            ->assertSet('shareScope', Event::SHARE_SCOPE_MASTER_ALL)
            ->set('titleEn', 'Shared Gathering')
            ->set('summaryEn', 'Summary')
            ->set('bodyEn', '<p>Body</p>')
            ->set('startsAt', now()->addDays(10)->format('Y-m-d\TH:i'))
            ->set('shareScope', Event::SHARE_SCOPE_MASTER_SELECTED)
            ->set('shareTargets', [$branch->id, $sibling->id])
            ->call('saveDraft')
            ->assertHasNoErrors();

        $event = Event::query()->where('title_en', 'Shared Gathering')->firstOrFail();
        $this->assertSame(Event::SHARE_SCOPE_MASTER_SELECTED, $event->share_scope);
        $this->assertEqualsCanonicalizing([$branch->id, $sibling->id], $event->share_targets);
    }

    /**
     * Task 15 (Sub-Orgs SP1 Phase B): PressReleaseForm mirrors EventForm's
     * Task 14 wiring exactly, applied to the second Phase B content model.
     */
    public function test_master_admin_saving_press_release_with_master_selected_and_targets_persists_them(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $sibling = $this->makeSubOrg('sibling', 'Sibling');

        $admin = $this->adminWith(['cms.press_releases.manage', 'cms.press_releases.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(PressReleaseForm::class)
            ->assertSet('isMasterAdmin', true)
            ->assertSet('shareScope', PressRelease::SHARE_SCOPE_MASTER_ALL)
            ->set('titleEn', 'Shared Press Release')
            ->set('summaryEn', 'Summary')
            ->set('bodyEn', '<p>Body</p>')
            ->set('shareScope', PressRelease::SHARE_SCOPE_MASTER_SELECTED)
            ->set('shareTargets', [$branch->id, $sibling->id])
            ->call('saveDraft')
            ->assertHasNoErrors();

        $pressRelease = PressRelease::query()->where('title_en', 'Shared Press Release')->firstOrFail();
        $this->assertSame(PressRelease::SHARE_SCOPE_MASTER_SELECTED, $pressRelease->share_scope);
        $this->assertEqualsCanonicalizing([$branch->id, $sibling->id], $pressRelease->share_targets);
    }

    /**
     * Task 16 (Sub-Orgs SP1 Phase B): ActivityForm mirrors EventForm/
     * PressReleaseForm's wiring, applied to the third Phase B content
     * model -- with the one structural difference that ActivityForm
     * delegates persistence to ActivityService::save() rather than calling
     * $model->fill()->save() inline, and has a single save() action (no
     * draft/published workflow like News/Event/PressRelease).
     */
    public function test_master_admin_saving_activity_with_master_selected_and_targets_persists_them(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $sibling = $this->makeSubOrg('sibling', 'Sibling');

        $admin = $this->adminWith(['activities.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(ActivityForm::class)
            ->assertSet('isMasterAdmin', true)
            ->assertSet('shareScope', Activity::SHARE_SCOPE_MASTER_ALL)
            ->set('title_en', 'Shared Community Drive')
            ->set('shareScope', Activity::SHARE_SCOPE_MASTER_SELECTED)
            ->set('shareTargets', [$branch->id, $sibling->id])
            ->call('save')
            ->assertHasNoErrors();

        $activity = Activity::query()->where('title_en', 'Shared Community Drive')->firstOrFail();
        $this->assertSame(Activity::SHARE_SCOPE_MASTER_SELECTED, $activity->share_scope);
        $this->assertEqualsCanonicalizing([$branch->id, $sibling->id], $activity->share_targets);
    }

    /**
     * Task 17 (Sub-Orgs SP1 Phase B): AlbumForm mirrors EventForm's Task 14
     * wiring, applied to the fourth Phase B content model -- with the one
     * structural difference that AlbumForm has a single save() action (no
     * draft/published/archived split like News/Event/PressRelease) and its
     * validation rules live in a no-argument albumRules() method rather
     * than rules($status).
     */
    public function test_master_admin_saving_media_album_with_master_selected_and_targets_persists_them(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $sibling = $this->makeSubOrg('sibling', 'Sibling');

        $admin = $this->adminWith(['media.manage', 'media.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(AlbumForm::class)
            ->assertSet('isMasterAdmin', true)
            ->assertSet('shareScope', MediaAlbum::SHARE_SCOPE_MASTER_ALL)
            ->set('titleEn', 'Shared Gallery')
            ->set('shareScope', MediaAlbum::SHARE_SCOPE_MASTER_SELECTED)
            ->set('shareTargets', [$branch->id, $sibling->id])
            ->call('save')
            ->assertHasNoErrors();

        $album = MediaAlbum::query()->where('title_en', 'Shared Gallery')->firstOrFail();
        $this->assertSame(MediaAlbum::SHARE_SCOPE_MASTER_SELECTED, $album->share_scope);
        $this->assertEqualsCanonicalizing([$branch->id, $sibling->id], $album->share_targets);
    }

    /**
     * Task 18 (Sub-Orgs SP1 Phase B): DownloadForm mirrors EventForm's Task
     * 14 wiring, applied to the fifth Phase B content model -- with the one
     * structural difference that DownloadForm requires a `fileUpload` on
     * create (no existing file yet), hence the Storage::fake()/UploadedFile
     * setup below.
     */
    public function test_master_admin_saving_download_with_master_selected_and_targets_persists_them(): void
    {
        Storage::fake('public');
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $sibling = $this->makeSubOrg('sibling', 'Sibling');

        $admin = $this->adminWith(['downloads.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(DownloadForm::class)
            ->assertSet('isMasterAdmin', true)
            ->assertSet('shareScope', Download::SHARE_SCOPE_MASTER_ALL)
            ->set('titleEn', 'Shared Handbook')
            ->set('fileUpload', UploadedFile::fake()->create('handbook.pdf', 100, 'application/pdf'))
            ->set('shareScope', Download::SHARE_SCOPE_MASTER_SELECTED)
            ->set('shareTargets', [$branch->id, $sibling->id])
            ->call('saveDraft')
            ->assertHasNoErrors();

        $download = Download::query()->where('title_en', 'Shared Handbook')->firstOrFail();
        $this->assertSame(Download::SHARE_SCOPE_MASTER_SELECTED, $download->share_scope);
        $this->assertEqualsCanonicalizing([$branch->id, $sibling->id], $download->share_targets);
    }

    /**
     * Task 19a (Sub-Orgs SP1 Phase B): AppSliderForm (the `Banner` model,
     * admin screen "App Slider") mirrors EventForm's Task 14 wiring,
     * applied to the first of the three Phase B banner models.
     */
    public function test_master_admin_saving_banner_with_master_selected_and_targets_persists_them(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $sibling = $this->makeSubOrg('sibling', 'Sibling');

        $admin = $this->adminWith(['cms.app-slider.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(AppSliderForm::class)
            ->assertSet('isMasterAdmin', true)
            ->assertSet('shareScope', Banner::SHARE_SCOPE_MASTER_ALL)
            ->set('form.title_en', 'Shared Slide')
            ->set('imageUpload', UploadedFile::fake()->image('slide.jpg', 1600, 900))
            ->set('shareScope', Banner::SHARE_SCOPE_MASTER_SELECTED)
            ->set('shareTargets', [$branch->id, $sibling->id])
            ->call('saveDraft')
            ->assertHasNoErrors();

        $banner = Banner::query()->where('title_en', 'Shared Slide')->firstOrFail();
        $this->assertSame(Banner::SHARE_SCOPE_MASTER_SELECTED, $banner->share_scope);
        $this->assertEqualsCanonicalizing([$branch->id, $sibling->id], $banner->share_targets);
    }

    /**
     * Task 19b (Sub-Orgs SP1 Phase B): AnnouncementBannerManager mirrors
     * EventForm's Task 14 wiring, applied to the second of the three Phase
     * B banner models. Unlike the standalone Event/Download forms, this is
     * a combined table+form Livewire component -- openCreate() (not
     * mount()) is what resets/populates the share-scope defaults for a new
     * item.
     */
    public function test_master_admin_saving_announcement_banner_with_master_selected_and_targets_persists_them(): void
    {
        Storage::fake('public');
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $sibling = $this->makeSubOrg('sibling', 'Sibling');

        $admin = $this->adminWith(['announcement_banner.view', 'announcement_banner.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(AnnouncementBannerManager::class)
            ->call('openCreate')
            ->assertSet('isMasterAdmin', true)
            ->assertSet('shareScope', AnnouncementBanner::SHARE_SCOPE_MASTER_ALL)
            ->set('title', 'Shared Announcement')
            ->set('imageUpload', UploadedFile::fake()->image('banner.jpg', 800, 600))
            ->set('shareScope', AnnouncementBanner::SHARE_SCOPE_MASTER_SELECTED)
            ->set('shareTargets', [$branch->id, $sibling->id])
            ->call('save')
            ->assertHasNoErrors();

        $banner = AnnouncementBanner::query()->where('title', 'Shared Announcement')->firstOrFail();
        $this->assertSame(AnnouncementBanner::SHARE_SCOPE_MASTER_SELECTED, $banner->share_scope);
        $this->assertEqualsCanonicalizing([$branch->id, $sibling->id], $banner->share_targets);
    }

    /**
     * Task 19c (Sub-Orgs SP1 Phase B): AdBannerManagerPage mirrors
     * EventForm's Task 14 wiring, applied to the third of the three Phase B
     * banner models -- another combined table+form component like
     * AnnouncementBannerManager.
     */
    public function test_master_admin_saving_ad_banner_with_master_selected_and_targets_persists_them(): void
    {
        Storage::fake('public');
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $sibling = $this->makeSubOrg('sibling', 'Sibling');

        $admin = $this->adminWith(['ad_banner.view', 'ad_banner.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(AdBannerManagerPage::class)
            ->call('openCreate')
            ->assertSet('isMasterAdmin', true)
            ->assertSet('shareScope', AdBanner::SHARE_SCOPE_MASTER_ALL)
            ->set('title', 'Shared Ad Banner')
            ->set('redirectUrl', 'https://example.com')
            ->set('targetPages', [AdBanner::PAGE_HOME])
            ->set('imageUpload', UploadedFile::fake()->image('ad.jpg', 900, 600))
            ->set('shareScope', AdBanner::SHARE_SCOPE_MASTER_SELECTED)
            ->set('shareTargets', [$branch->id, $sibling->id])
            ->call('save')
            ->assertHasNoErrors();

        $banner = AdBanner::query()->where('title', 'Shared Ad Banner')->firstOrFail();
        $this->assertSame(AdBanner::SHARE_SCOPE_MASTER_SELECTED, $banner->share_scope);
        $this->assertEqualsCanonicalizing([$branch->id, $sibling->id], $banner->share_targets);
    }

    // -----------------------------------------------------------------
    // (b1) Fix wave FIX 2: Phase A master-gate on the form itself
    // -----------------------------------------------------------------

    public function test_suborg_scoped_admin_cannot_mount_news_form(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.news.manage', 'cms.news.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new NewsForm;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_suborg_scoped_admin_cannot_mount_notice_form(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.notices.manage', 'cms.notices.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new NoticeForm;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_suborg_scoped_admin_cannot_mount_event_form(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.events.manage', 'cms.events.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new EventForm;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_suborg_scoped_admin_cannot_mount_press_release_form(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.press_releases.manage', 'cms.press_releases.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new PressReleaseForm;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_suborg_scoped_admin_cannot_mount_activity_form(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['activities.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new ActivityForm;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_suborg_scoped_admin_cannot_mount_media_album_form(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['media.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AlbumForm;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    /**
     * persist() (shared by saveDraft/savePublished/saveArchived) re-checks
     * the master gate independently of mount() -- saveDraft() etc. are
     * separate Livewire action requests that don't re-run mount(), so a
     * suborg-scoped admin calling the action directly (skipping mount()
     * entirely, e.g. via a forged Livewire request) must still be blocked.
     */
    public function test_suborg_scoped_admin_cannot_save_news_draft_without_mounting(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.news.manage', 'cms.news.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new NewsForm;
        $component->titleEn = 'Bypassed Save Attempt';
        $component->summaryEn = 'Summary';
        $component->bodyEn = '<p>Body</p>';

        try {
            $component->saveDraft();
            $this->fail('Expected saveDraft() to abort with 403 for a suborg-scoped admin, even without mount().');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('news', ['title_en' => 'Bypassed Save Attempt']);
    }

    public function test_suborg_scoped_admin_cannot_save_notice_draft_without_mounting(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.notices.manage', 'cms.notices.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new NoticeForm;
        $component->titleEn = 'Bypassed Notice Save Attempt';
        $component->bodyEn = '<p>Body</p>';

        try {
            $component->saveDraft();
            $this->fail('Expected saveDraft() to abort with 403 for a suborg-scoped admin, even without mount().');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('notices', ['title_en' => 'Bypassed Notice Save Attempt']);
    }

    public function test_suborg_scoped_admin_cannot_save_event_draft_without_mounting(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.events.manage', 'cms.events.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new EventForm;
        $component->titleEn = 'Bypassed Event Save Attempt';
        $component->summaryEn = 'Summary';
        $component->bodyEn = '<p>Body</p>';
        $component->startsAt = now()->addDays(10)->format('Y-m-d\TH:i');

        try {
            $component->saveDraft();
            $this->fail('Expected saveDraft() to abort with 403 for a suborg-scoped admin, even without mount().');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('events', ['title_en' => 'Bypassed Event Save Attempt']);
    }

    public function test_suborg_scoped_admin_cannot_save_press_release_draft_without_mounting(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.press_releases.manage', 'cms.press_releases.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new PressReleaseForm;
        $component->titleEn = 'Bypassed Press Release Save Attempt';
        $component->summaryEn = 'Summary';
        $component->bodyEn = '<p>Body</p>';

        try {
            $component->saveDraft();
            $this->fail('Expected saveDraft() to abort with 403 for a suborg-scoped admin, even without mount().');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('press_releases', ['title_en' => 'Bypassed Press Release Save Attempt']);
    }

    /**
     * ActivityForm has no separate persist()/saveDraft() split -- save() is
     * the only action and does the master-gate re-check itself (see
     * ActivityForm::save()). Same regression intent as the other three
     * models: a suborg-scoped admin calling save() directly (skipping
     * mount() entirely) must still be blocked.
     */
    public function test_suborg_scoped_admin_cannot_save_activity_without_mounting(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['activities.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new ActivityForm;
        $component->title_en = 'Bypassed Activity Save Attempt';

        try {
            $component->save();
            $this->fail('Expected save() to abort with 403 for a suborg-scoped admin, even without mount().');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('activities', ['title_en' => 'Bypassed Activity Save Attempt']);
    }

    /**
     * AlbumForm has no separate persist()/saveDraft() split -- save() is
     * the only action and calls persistAlbum(), which does the master-gate
     * re-check itself (see AlbumForm::persistAlbum()). Same regression
     * intent as the other models: a suborg-scoped admin calling save()
     * directly (skipping mount() entirely) must still be blocked.
     */
    public function test_suborg_scoped_admin_cannot_save_media_album_without_mounting(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['media.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AlbumForm;
        $component->titleEn = 'Bypassed Album Save Attempt';

        try {
            $component->save();
            $this->fail('Expected save() to abort with 403 for a suborg-scoped admin, even without mount().');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('media_albums', ['title_en' => 'Bypassed Album Save Attempt']);
    }

    public function test_suborg_scoped_admin_cannot_mount_download_form(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['downloads.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new DownloadForm;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_suborg_scoped_admin_cannot_save_download_draft_without_mounting(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['downloads.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new DownloadForm;
        $component->titleEn = 'Bypassed Download Save Attempt';

        try {
            $component->saveDraft();
            $this->fail('Expected saveDraft() to abort with 403 for a suborg-scoped admin, even without mount().');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('downloads', ['title_en' => 'Bypassed Download Save Attempt']);
    }

    public function test_suborg_scoped_admin_cannot_mount_app_slider_form(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.app-slider.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AppSliderForm;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_suborg_scoped_admin_cannot_save_banner_draft_without_mounting(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.app-slider.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AppSliderForm;
        $component->form['title_en'] = 'Bypassed Banner Save Attempt';

        try {
            $component->saveDraft();
            $this->fail('Expected saveDraft() to abort with 403 for a suborg-scoped admin, even without mount().');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('banners', ['title_en' => 'Bypassed Banner Save Attempt']);
    }

    public function test_suborg_scoped_admin_cannot_mount_announcement_banner_manager(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['announcement_banner.view', 'announcement_banner.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AnnouncementBannerManager;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_suborg_scoped_admin_cannot_save_announcement_banner_without_mounting(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['announcement_banner.view', 'announcement_banner.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AnnouncementBannerManager;
        $component->title = 'Bypassed Announcement Save Attempt';

        try {
            $component->save();
            $this->fail('Expected save() to abort with 403 for a suborg-scoped admin, even without mount().');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('announcement_banners', ['title' => 'Bypassed Announcement Save Attempt']);
    }

    public function test_suborg_scoped_admin_cannot_mount_ad_banner_manager_page(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['ad_banner.view', 'ad_banner.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AdBannerManagerPage;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403 for a suborg-scoped admin.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_suborg_scoped_admin_cannot_save_ad_banner_without_mounting(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['ad_banner.view', 'ad_banner.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AdBannerManagerPage;
        $component->title = 'Bypassed Ad Banner Save Attempt';

        try {
            $component->save();
            $this->fail('Expected save() to abort with 403 for a suborg-scoped admin, even without mount().');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertDatabaseMissing('ad_banners', ['title' => 'Bypassed Ad Banner Save Attempt']);
    }

    // -----------------------------------------------------------------
    // (b2) Fix wave FIX 1: tampered $isMasterAdmin cannot bypass validation
    // -----------------------------------------------------------------

    /**
     * The combined tamper: a suborg-scoped admin forges BOTH isMasterAdmin
     * (a public, pre-fix client-writable Livewire property) AND shareScope
     * in the same request. Proven at the component-method level -- not via
     * a mounted/persisted save -- because Phase A's master-gate (FIX 2)
     * would otherwise block the suborg admin before this code path is even
     * reachable, masking whether FIX 1's own validation actually closed the
     * hole. This is deliberately independent of FIX 2 so the fix still
     * holds if the master-gate is ever relaxed in SP2.
     */
    public function test_tampered_is_master_admin_property_does_not_bypass_news_share_scope_validation(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.news.manage', 'cms.news.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new NewsForm;
        $component->suborgsEnabled = true;
        // Simulate the forged client payload directly: a raw Livewire
        // "syncInput" update can set any public property regardless of
        // whether it's wire:model-bound in the Blade template. Pre-fix,
        // shareScopeOptions()/rules() trusted this property as-is.
        $component->isMasterAdmin = true;

        $options = $this->invokeProtected($component, 'shareScopeOptions');

        $this->assertArrayNotHasKey(News::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(News::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(News::SHARE_SCOPE_MASTER_ONLY, $options);
        $this->assertSame(News::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        // End-to-end proof against the REAL rules() output (not a
        // reimplementation): Rule::in(array_keys(shareScopeOptions()))
        // must still reject the tampered master_all value.
        $rules = $this->invokeProtected($component, 'rules', ['draft']);
        $validator = Validator::make(['shareScope' => News::SHARE_SCOPE_MASTER_ALL], ['shareScope' => $rules['shareScope']]);
        $this->assertTrue($validator->fails());
    }

    public function test_tampered_is_master_admin_property_does_not_bypass_notice_share_scope_validation(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.notices.manage', 'cms.notices.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new NoticeForm;
        $component->suborgsEnabled = true;
        $component->isMasterAdmin = true;

        $options = $this->invokeProtected($component, 'shareScopeOptions');

        $this->assertArrayNotHasKey(Notice::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(Notice::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(Notice::SHARE_SCOPE_MASTER_ONLY, $options);
        $this->assertSame(Notice::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $rules = $this->invokeProtected($component, 'rules', ['draft']);
        $validator = Validator::make(['shareScope' => Notice::SHARE_SCOPE_MASTER_ALL], ['shareScope' => $rules['shareScope']]);
        $this->assertTrue($validator->fails());
    }

    public function test_tampered_is_master_admin_property_does_not_bypass_event_share_scope_validation(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.events.manage', 'cms.events.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new EventForm;
        $component->suborgsEnabled = true;
        $component->isMasterAdmin = true;

        $options = $this->invokeProtected($component, 'shareScopeOptions');

        $this->assertArrayNotHasKey(Event::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(Event::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(Event::SHARE_SCOPE_MASTER_ONLY, $options);
        $this->assertSame(Event::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $rules = $this->invokeProtected($component, 'rules', ['draft']);
        $validator = Validator::make(['shareScope' => Event::SHARE_SCOPE_MASTER_ALL], ['shareScope' => $rules['shareScope']]);
        $this->assertTrue($validator->fails());
    }

    public function test_tampered_is_master_admin_property_does_not_bypass_press_release_share_scope_validation(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.press_releases.manage', 'cms.press_releases.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new PressReleaseForm;
        $component->suborgsEnabled = true;
        $component->isMasterAdmin = true;

        $options = $this->invokeProtected($component, 'shareScopeOptions');

        $this->assertArrayNotHasKey(PressRelease::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(PressRelease::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(PressRelease::SHARE_SCOPE_MASTER_ONLY, $options);
        $this->assertSame(PressRelease::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $rules = $this->invokeProtected($component, 'rules', ['draft']);
        $validator = Validator::make(['shareScope' => PressRelease::SHARE_SCOPE_MASTER_ALL], ['shareScope' => $rules['shareScope']]);
        $this->assertTrue($validator->fails());
    }

    /**
     * ActivityForm builds its shareScope Rule::in(...) inline inside save()
     * (there's no exposed rules() method to invoke by reflection like
     * Event/PressRelease/News/Notice have) -- this test instead re-derives
     * the exact validator save() would construct from shareScopeOptions()
     * (the same method save() calls), which is equally direct proof: if
     * shareScopeOptions() ever leaked a master-only key to a tampered
     * $isMasterAdmin, this validator would incorrectly pass.
     */
    public function test_tampered_is_master_admin_property_does_not_bypass_activity_share_scope_validation(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['activities.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new ActivityForm;
        $component->suborgsEnabled = true;
        $component->isMasterAdmin = true;

        $options = $this->invokeProtected($component, 'shareScopeOptions');

        $this->assertArrayNotHasKey(Activity::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(Activity::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(Activity::SHARE_SCOPE_MASTER_ONLY, $options);
        $this->assertSame(Activity::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $validator = Validator::make(
            ['shareScope' => Activity::SHARE_SCOPE_MASTER_ALL],
            ['shareScope' => ['required', 'string', Rule::in(array_keys($options))]]
        );
        $this->assertTrue($validator->fails());
    }

    /**
     * AlbumForm's validation rules live in a no-argument albumRules()
     * method (unlike Event/PressRelease/News/Notice's rules($status)) --
     * this test invokes it directly, mirroring the others' proof that the
     * REAL rules() output (not a reimplementation) still rejects the
     * tampered master_all value.
     */
    public function test_tampered_is_master_admin_property_does_not_bypass_media_album_share_scope_validation(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['media.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AlbumForm;
        $component->suborgsEnabled = true;
        $component->isMasterAdmin = true;

        $options = $this->invokeProtected($component, 'shareScopeOptions');

        $this->assertArrayNotHasKey(MediaAlbum::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(MediaAlbum::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(MediaAlbum::SHARE_SCOPE_MASTER_ONLY, $options);
        $this->assertSame(MediaAlbum::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $rules = $this->invokeProtected($component, 'albumRules');
        $validator = Validator::make(['shareScope' => MediaAlbum::SHARE_SCOPE_MASTER_ALL], ['shareScope' => $rules['shareScope']]);
        $this->assertTrue($validator->fails());
    }

    public function test_tampered_is_master_admin_property_does_not_bypass_download_share_scope_validation(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['downloads.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new DownloadForm;
        $component->suborgsEnabled = true;
        $component->isMasterAdmin = true;

        $options = $this->invokeProtected($component, 'shareScopeOptions');

        $this->assertArrayNotHasKey(Download::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(Download::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(Download::SHARE_SCOPE_MASTER_ONLY, $options);
        $this->assertSame(Download::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $rules = $this->invokeProtected($component, 'rules', ['draft']);
        $validator = Validator::make(['shareScope' => Download::SHARE_SCOPE_MASTER_ALL], ['shareScope' => $rules['shareScope']]);
        $this->assertTrue($validator->fails());
    }

    public function test_tampered_is_master_admin_property_does_not_bypass_banner_share_scope_validation(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.app-slider.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AppSliderForm;
        $component->suborgsEnabled = true;
        $component->isMasterAdmin = true;

        $options = $this->invokeProtected($component, 'shareScopeOptions');

        $this->assertArrayNotHasKey(Banner::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(Banner::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(Banner::SHARE_SCOPE_MASTER_ONLY, $options);
        $this->assertSame(Banner::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $rules = $this->invokeProtected($component, 'rules');
        $validator = Validator::make(['shareScope' => Banner::SHARE_SCOPE_MASTER_ALL], ['shareScope' => $rules['shareScope']]);
        $this->assertTrue($validator->fails());
    }

    public function test_tampered_is_master_admin_property_does_not_bypass_announcement_banner_share_scope_validation(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['announcement_banner.view', 'announcement_banner.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AnnouncementBannerManager;
        $component->suborgsEnabled = true;
        $component->isMasterAdmin = true;

        $options = $this->invokeProtected($component, 'shareScopeOptions');

        $this->assertArrayNotHasKey(AnnouncementBanner::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(AnnouncementBanner::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(AnnouncementBanner::SHARE_SCOPE_MASTER_ONLY, $options);
        $this->assertSame(AnnouncementBanner::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $rules = $this->invokeProtected($component, 'rules');
        $validator = Validator::make(['shareScope' => AnnouncementBanner::SHARE_SCOPE_MASTER_ALL], ['shareScope' => $rules['shareScope']]);
        $this->assertTrue($validator->fails());
    }

    public function test_tampered_is_master_admin_property_does_not_bypass_ad_banner_share_scope_validation(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['ad_banner.view', 'ad_banner.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AdBannerManagerPage;
        $component->suborgsEnabled = true;
        $component->isMasterAdmin = true;

        $options = $this->invokeProtected($component, 'shareScopeOptions');

        $this->assertArrayNotHasKey(AdBanner::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(AdBanner::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(AdBanner::SHARE_SCOPE_MASTER_ONLY, $options);
        $this->assertSame(AdBanner::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $rules = $this->invokeProtected($component, 'rules');
        $validator = Validator::make(['shareScope' => AdBanner::SHARE_SCOPE_MASTER_ALL], ['shareScope' => $rules['shareScope']]);
        $this->assertTrue($validator->fails());
    }

    // -----------------------------------------------------------------
    // (b3) Suborg-author option logic (built ahead for SP2) -- component-
    // method level, since the Phase A master-gate blocks a mounted form.
    // -----------------------------------------------------------------

    public function test_suborg_admin_news_option_logic_defaults_to_suborg_private(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.news.manage', 'cms.news.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new NewsForm;
        $component->suborgsEnabled = true;

        $this->assertSame(News::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $options = $this->invokeProtected($component, 'shareScopeOptions');
        $this->assertArrayHasKey(News::SHARE_SCOPE_SUBORG_PRIVATE, $options);
        $this->assertArrayNotHasKey(News::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(News::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(News::SHARE_SCOPE_MASTER_ONLY, $options);
    }

    public function test_suborg_admin_notice_option_logic_defaults_to_suborg_private(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.notices.manage', 'cms.notices.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new NoticeForm;
        $component->suborgsEnabled = true;

        $this->assertSame(Notice::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $options = $this->invokeProtected($component, 'shareScopeOptions');
        $this->assertArrayHasKey(Notice::SHARE_SCOPE_SUBORG_PRIVATE, $options);
        $this->assertArrayNotHasKey(Notice::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(Notice::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(Notice::SHARE_SCOPE_MASTER_ONLY, $options);
    }

    public function test_suborg_admin_event_option_logic_defaults_to_suborg_private(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.events.manage', 'cms.events.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new EventForm;
        $component->suborgsEnabled = true;

        $this->assertSame(Event::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $options = $this->invokeProtected($component, 'shareScopeOptions');
        $this->assertArrayHasKey(Event::SHARE_SCOPE_SUBORG_PRIVATE, $options);
        $this->assertArrayNotHasKey(Event::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(Event::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(Event::SHARE_SCOPE_MASTER_ONLY, $options);
    }

    public function test_suborg_admin_press_release_option_logic_defaults_to_suborg_private(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.press_releases.manage', 'cms.press_releases.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new PressReleaseForm;
        $component->suborgsEnabled = true;

        $this->assertSame(PressRelease::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $options = $this->invokeProtected($component, 'shareScopeOptions');
        $this->assertArrayHasKey(PressRelease::SHARE_SCOPE_SUBORG_PRIVATE, $options);
        $this->assertArrayNotHasKey(PressRelease::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(PressRelease::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(PressRelease::SHARE_SCOPE_MASTER_ONLY, $options);
    }

    public function test_suborg_admin_activity_option_logic_defaults_to_suborg_private(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['activities.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new ActivityForm;
        $component->suborgsEnabled = true;

        $this->assertSame(Activity::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $options = $this->invokeProtected($component, 'shareScopeOptions');
        $this->assertArrayHasKey(Activity::SHARE_SCOPE_SUBORG_PRIVATE, $options);
        $this->assertArrayNotHasKey(Activity::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(Activity::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(Activity::SHARE_SCOPE_MASTER_ONLY, $options);
    }

    public function test_suborg_admin_media_album_option_logic_defaults_to_suborg_private(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['media.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AlbumForm;
        $component->suborgsEnabled = true;

        $this->assertSame(MediaAlbum::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $options = $this->invokeProtected($component, 'shareScopeOptions');
        $this->assertArrayHasKey(MediaAlbum::SHARE_SCOPE_SUBORG_PRIVATE, $options);
        $this->assertArrayNotHasKey(MediaAlbum::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(MediaAlbum::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(MediaAlbum::SHARE_SCOPE_MASTER_ONLY, $options);
    }

    public function test_suborg_admin_news_option_logic_includes_suborg_shared_only_when_policy_allows(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.news.manage', 'cms.news.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new NewsForm;
        $component->suborgsEnabled = true;

        // Default policy: news.suborg_to_suborg = deny -> option unavailable.
        $this->assertArrayNotHasKey(News::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'news', 'direction' => 'suborg_to_suborg'],
            ['mode' => 'allow']
        );

        $this->assertArrayHasKey(News::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_news_option_logic_excludes_submitted_up_when_policy_denies(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.news.manage', 'cms.news.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new NewsForm;
        $component->suborgsEnabled = true;

        // Default policy: news.suborg_to_master = on_approval -> allowed.
        $this->assertArrayHasKey(News::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'news', 'direction' => 'suborg_to_master'],
            ['mode' => 'deny']
        );

        $this->assertArrayNotHasKey(News::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_event_option_logic_includes_suborg_shared_only_when_policy_allows(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.events.manage', 'cms.events.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new EventForm;
        $component->suborgsEnabled = true;

        // Default policy: events.suborg_to_suborg = deny -> option unavailable.
        $this->assertArrayNotHasKey(Event::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'events', 'direction' => 'suborg_to_suborg'],
            ['mode' => 'allow']
        );

        $this->assertArrayHasKey(Event::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_event_option_logic_excludes_submitted_up_when_policy_denies(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.events.manage', 'cms.events.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new EventForm;
        $component->suborgsEnabled = true;

        // Default policy: events.suborg_to_master = on_approval -> allowed.
        $this->assertArrayHasKey(Event::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'events', 'direction' => 'suborg_to_master'],
            ['mode' => 'deny']
        );

        $this->assertArrayNotHasKey(Event::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_press_release_option_logic_includes_suborg_shared_only_when_policy_allows(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.press_releases.manage', 'cms.press_releases.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new PressReleaseForm;
        $component->suborgsEnabled = true;

        // Default policy: press_releases.suborg_to_suborg = deny -> option unavailable.
        $this->assertArrayNotHasKey(PressRelease::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'press_releases', 'direction' => 'suborg_to_suborg'],
            ['mode' => 'allow']
        );

        $this->assertArrayHasKey(PressRelease::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_press_release_option_logic_excludes_submitted_up_when_policy_denies(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.press_releases.manage', 'cms.press_releases.publish'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new PressReleaseForm;
        $component->suborgsEnabled = true;

        // Default policy: press_releases.suborg_to_master = on_approval -> allowed.
        $this->assertArrayHasKey(PressRelease::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'press_releases', 'direction' => 'suborg_to_master'],
            ['mode' => 'deny']
        );

        $this->assertArrayNotHasKey(PressRelease::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_activity_option_logic_includes_suborg_shared_only_when_policy_allows(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['activities.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new ActivityForm;
        $component->suborgsEnabled = true;

        // Default policy: activities.suborg_to_suborg = deny -> option unavailable.
        $this->assertArrayNotHasKey(Activity::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'activities', 'direction' => 'suborg_to_suborg'],
            ['mode' => 'allow']
        );

        $this->assertArrayHasKey(Activity::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_activity_option_logic_excludes_submitted_up_when_policy_denies(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['activities.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new ActivityForm;
        $component->suborgsEnabled = true;

        // Default policy: activities.suborg_to_master = on_approval -> allowed.
        $this->assertArrayHasKey(Activity::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'activities', 'direction' => 'suborg_to_master'],
            ['mode' => 'deny']
        );

        $this->assertArrayNotHasKey(Activity::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_media_album_option_logic_includes_suborg_shared_only_when_policy_allows(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['media.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AlbumForm;
        $component->suborgsEnabled = true;

        // Default policy: media_gallery.suborg_to_suborg = deny -> option unavailable.
        $this->assertArrayNotHasKey(MediaAlbum::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'media_gallery', 'direction' => 'suborg_to_suborg'],
            ['mode' => 'allow']
        );

        $this->assertArrayHasKey(MediaAlbum::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_media_album_option_logic_excludes_submitted_up_when_policy_denies(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['media.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AlbumForm;
        $component->suborgsEnabled = true;

        // Default policy: media_gallery.suborg_to_master = on_approval -> allowed.
        $this->assertArrayHasKey(MediaAlbum::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'media_gallery', 'direction' => 'suborg_to_master'],
            ['mode' => 'deny']
        );

        $this->assertArrayNotHasKey(MediaAlbum::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_download_option_logic_defaults_to_suborg_private(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['downloads.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new DownloadForm;
        $component->suborgsEnabled = true;

        $this->assertSame(Download::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $options = $this->invokeProtected($component, 'shareScopeOptions');
        $this->assertArrayHasKey(Download::SHARE_SCOPE_SUBORG_PRIVATE, $options);
        $this->assertArrayNotHasKey(Download::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(Download::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(Download::SHARE_SCOPE_MASTER_ONLY, $options);
    }

    public function test_suborg_admin_download_option_logic_includes_suborg_shared_only_when_policy_allows(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['downloads.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new DownloadForm;
        $component->suborgsEnabled = true;

        // Default policy: downloads.suborg_to_suborg = deny -> option unavailable.
        $this->assertArrayNotHasKey(Download::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'downloads', 'direction' => 'suborg_to_suborg'],
            ['mode' => 'allow']
        );

        $this->assertArrayHasKey(Download::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_download_option_logic_excludes_submitted_up_when_policy_denies(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['downloads.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new DownloadForm;
        $component->suborgsEnabled = true;

        // Default policy: downloads.suborg_to_master = on_approval -> allowed.
        $this->assertArrayHasKey(Download::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'downloads', 'direction' => 'suborg_to_master'],
            ['mode' => 'deny']
        );

        $this->assertArrayNotHasKey(Download::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_banner_option_logic_defaults_to_suborg_private(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.app-slider.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AppSliderForm;
        $component->suborgsEnabled = true;

        $this->assertSame(Banner::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $options = $this->invokeProtected($component, 'shareScopeOptions');
        $this->assertArrayHasKey(Banner::SHARE_SCOPE_SUBORG_PRIVATE, $options);
        $this->assertArrayNotHasKey(Banner::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(Banner::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(Banner::SHARE_SCOPE_MASTER_ONLY, $options);
    }

    public function test_suborg_admin_banner_option_logic_includes_suborg_shared_only_when_policy_allows(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.app-slider.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AppSliderForm;
        $component->suborgsEnabled = true;

        // Default policy: app_slider.suborg_to_suborg = deny -> option unavailable.
        $this->assertArrayNotHasKey(Banner::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'app_slider', 'direction' => 'suborg_to_suborg'],
            ['mode' => 'allow']
        );

        $this->assertArrayHasKey(Banner::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    /**
     * Unlike news/events/downloads (whose suborg_to_master default is
     * on_approval), app_slider/announcement_banner/ad_banner's default is
     * `deny` per config/suborgs.php -- so this test is the mirror image of
     * Download's: submitted_up is ABSENT by default and only appears once
     * the policy is explicitly relaxed.
     */
    public function test_suborg_admin_banner_option_logic_excludes_submitted_up_by_default_and_includes_when_policy_allows(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['cms.app-slider.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AppSliderForm;
        $component->suborgsEnabled = true;

        // Default policy: app_slider.suborg_to_master = deny -> unavailable.
        $this->assertArrayNotHasKey(Banner::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'app_slider', 'direction' => 'suborg_to_master'],
            ['mode' => 'on_approval']
        );

        $this->assertArrayHasKey(Banner::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_announcement_banner_option_logic_defaults_to_suborg_private(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['announcement_banner.view', 'announcement_banner.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AnnouncementBannerManager;
        $component->suborgsEnabled = true;

        $this->assertSame(AnnouncementBanner::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $options = $this->invokeProtected($component, 'shareScopeOptions');
        $this->assertArrayHasKey(AnnouncementBanner::SHARE_SCOPE_SUBORG_PRIVATE, $options);
        $this->assertArrayNotHasKey(AnnouncementBanner::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(AnnouncementBanner::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(AnnouncementBanner::SHARE_SCOPE_MASTER_ONLY, $options);
    }

    public function test_suborg_admin_announcement_banner_option_logic_includes_suborg_shared_only_when_policy_allows(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['announcement_banner.view', 'announcement_banner.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AnnouncementBannerManager;
        $component->suborgsEnabled = true;

        $this->assertArrayNotHasKey(AnnouncementBanner::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'announcement_banner', 'direction' => 'suborg_to_suborg'],
            ['mode' => 'allow']
        );

        $this->assertArrayHasKey(AnnouncementBanner::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_announcement_banner_option_logic_excludes_submitted_up_by_default_and_includes_when_policy_allows(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['announcement_banner.view', 'announcement_banner.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AnnouncementBannerManager;
        $component->suborgsEnabled = true;

        $this->assertArrayNotHasKey(AnnouncementBanner::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'announcement_banner', 'direction' => 'suborg_to_master'],
            ['mode' => 'on_approval']
        );

        $this->assertArrayHasKey(AnnouncementBanner::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_ad_banner_option_logic_defaults_to_suborg_private(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['ad_banner.view', 'ad_banner.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AdBannerManagerPage;
        $component->suborgsEnabled = true;

        $this->assertSame(AdBanner::SHARE_SCOPE_SUBORG_PRIVATE, $this->invokeProtected($component, 'defaultShareScope'));

        $options = $this->invokeProtected($component, 'shareScopeOptions');
        $this->assertArrayHasKey(AdBanner::SHARE_SCOPE_SUBORG_PRIVATE, $options);
        $this->assertArrayNotHasKey(AdBanner::SHARE_SCOPE_MASTER_ALL, $options);
        $this->assertArrayNotHasKey(AdBanner::SHARE_SCOPE_MASTER_SELECTED, $options);
        $this->assertArrayNotHasKey(AdBanner::SHARE_SCOPE_MASTER_ONLY, $options);
    }

    public function test_suborg_admin_ad_banner_option_logic_includes_suborg_shared_only_when_policy_allows(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['ad_banner.view', 'ad_banner.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AdBannerManagerPage;
        $component->suborgsEnabled = true;

        $this->assertArrayNotHasKey(AdBanner::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'ad_banner', 'direction' => 'suborg_to_suborg'],
            ['mode' => 'allow']
        );

        $this->assertArrayHasKey(AdBanner::SHARE_SCOPE_SUBORG_SHARED, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    public function test_suborg_admin_ad_banner_option_logic_excludes_submitted_up_by_default_and_includes_when_policy_allows(): void
    {
        $this->installSuborgsModule();
        $branch = $this->makeSubOrg('branch', 'Branch');
        $admin = $this->adminWith(['ad_banner.view', 'ad_banner.manage'], subOrgId: $branch->id);
        $this->actingAs($admin, 'admin');

        $component = new AdBannerManagerPage;
        $component->suborgsEnabled = true;

        $this->assertArrayNotHasKey(AdBanner::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));

        SubOrgSharingPolicy::query()->updateOrCreate(
            ['module_key' => 'ad_banner', 'direction' => 'suborg_to_master'],
            ['mode' => 'on_approval']
        );

        $this->assertArrayHasKey(AdBanner::SHARE_SCOPE_SUBMITTED_UP, $this->invokeProtected($component, 'shareScopeOptions'));
    }

    // -----------------------------------------------------------------
    // (c) Module off: control absent + byte-identical save
    // -----------------------------------------------------------------

    public function test_news_form_has_no_share_scope_control_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['cms.news.manage', 'cms.news.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(NewsForm::class)
            ->assertSet('suborgsEnabled', false)
            ->assertDontSee(__('suborgs.share_scope.label'));
    }

    public function test_news_form_saves_unchanged_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['cms.news.manage', 'cms.news.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(NewsForm::class)
            ->set('titleEn', 'Plain Old News')
            ->set('summaryEn', 'Summary')
            ->set('bodyEn', '<p>Body</p>')
            ->call('saveDraft')
            ->assertHasNoErrors();

        // Byte-identical to pre-Task-11 behaviour: only SharesContent's own
        // Task 5 `creating` default applies (out of this task's scope) -- no
        // explicit share_scope / share_targets write from this task's code.
        $this->assertDatabaseHas('news', [
            'title_en' => 'Plain Old News',
            'publish_status' => 'draft',
            'share_scope' => News::SHARE_SCOPE_MASTER_ALL,
            'share_targets' => null,
        ]);
    }

    public function test_notice_form_has_no_share_scope_control_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['cms.notices.manage', 'cms.notices.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(NoticeForm::class)
            ->assertSet('suborgsEnabled', false)
            ->assertDontSee(__('suborgs.share_scope.label'));
    }

    public function test_notice_form_saves_unchanged_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['cms.notices.manage', 'cms.notices.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(NoticeForm::class)
            ->set('titleEn', 'Plain Old Notice')
            ->set('bodyEn', '<p>Body</p>')
            ->call('saveDraft')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('notices', [
            'title_en' => 'Plain Old Notice',
            'publish_status' => 'draft',
            'share_scope' => Notice::SHARE_SCOPE_MASTER_ALL,
            'share_targets' => null,
        ]);
    }

    public function test_event_form_has_no_share_scope_control_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['cms.events.manage', 'cms.events.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(EventForm::class)
            ->assertSet('suborgsEnabled', false)
            ->assertDontSee(__('suborgs.share_scope.label'));
    }

    public function test_event_form_saves_unchanged_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['cms.events.manage', 'cms.events.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(EventForm::class)
            ->set('titleEn', 'Plain Old Event')
            ->set('summaryEn', 'Summary')
            ->set('bodyEn', '<p>Body</p>')
            ->set('startsAt', now()->addDays(10)->format('Y-m-d\TH:i'))
            ->call('saveDraft')
            ->assertHasNoErrors();

        // Byte-identical to pre-Task-14 behaviour: only SharesContent's own
        // Task 5 `creating` default applies (out of this task's scope) -- no
        // explicit share_scope / share_targets write from this task's code.
        $this->assertDatabaseHas('events', [
            'title_en' => 'Plain Old Event',
            'publish_status' => 'draft',
            'share_scope' => Event::SHARE_SCOPE_MASTER_ALL,
            'share_targets' => null,
        ]);
    }

    public function test_press_release_form_has_no_share_scope_control_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['cms.press_releases.manage', 'cms.press_releases.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(PressReleaseForm::class)
            ->assertSet('suborgsEnabled', false)
            ->assertDontSee(__('suborgs.share_scope.label'));
    }

    public function test_press_release_form_saves_unchanged_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['cms.press_releases.manage', 'cms.press_releases.publish']);

        Livewire::actingAs($admin, 'admin')
            ->test(PressReleaseForm::class)
            ->set('titleEn', 'Plain Old Press Release')
            ->set('summaryEn', 'Summary')
            ->set('bodyEn', '<p>Body</p>')
            ->call('saveDraft')
            ->assertHasNoErrors();

        // Byte-identical to pre-Task-15 behaviour: only SharesContent's own
        // Task 5 `creating` default applies (out of this task's scope) -- no
        // explicit share_scope / share_targets write from this task's code.
        $this->assertDatabaseHas('press_releases', [
            'title_en' => 'Plain Old Press Release',
            'publish_status' => 'draft',
            'share_scope' => PressRelease::SHARE_SCOPE_MASTER_ALL,
            'share_targets' => null,
        ]);
    }

    public function test_activity_form_has_no_share_scope_control_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['activities.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(ActivityForm::class)
            ->assertSet('suborgsEnabled', false)
            ->assertDontSee(__('suborgs.share_scope.label'));
    }

    public function test_activity_form_saves_unchanged_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['activities.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(ActivityForm::class)
            ->set('title_en', 'Plain Old Activity')
            ->call('save')
            ->assertHasNoErrors();

        // Byte-identical to pre-Task-16 behaviour: only SharesContent's own
        // Task 5 `creating` default applies (out of this task's scope) -- no
        // explicit share_scope / share_targets write from this task's code.
        $this->assertDatabaseHas('activities', [
            'title_en' => 'Plain Old Activity',
            'share_scope' => Activity::SHARE_SCOPE_MASTER_ALL,
            'share_targets' => null,
        ]);
    }

    public function test_media_album_form_has_no_share_scope_control_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['media.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(AlbumForm::class)
            ->assertSet('suborgsEnabled', false)
            ->assertDontSee(__('suborgs.share_scope.label'));
    }

    public function test_media_album_form_saves_unchanged_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['media.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(AlbumForm::class)
            ->set('titleEn', 'Plain Old Album')
            ->call('save')
            ->assertHasNoErrors();

        // Byte-identical to pre-Task-17 behaviour: only SharesContent's own
        // Task 5 `creating` default applies (out of this task's scope) -- no
        // explicit share_scope / share_targets write from this task's code.
        $this->assertDatabaseHas('media_albums', [
            'title_en' => 'Plain Old Album',
            'share_scope' => MediaAlbum::SHARE_SCOPE_MASTER_ALL,
            'share_targets' => null,
        ]);
    }

    public function test_download_form_has_no_share_scope_control_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['downloads.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(DownloadForm::class)
            ->assertSet('suborgsEnabled', false)
            ->assertDontSee(__('suborgs.share_scope.label'));
    }

    public function test_download_form_saves_unchanged_when_module_off(): void
    {
        Storage::fake('public');
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['downloads.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(DownloadForm::class)
            ->set('titleEn', 'Plain Old Download')
            ->set('fileUpload', UploadedFile::fake()->create('handbook.pdf', 100, 'application/pdf'))
            ->call('saveDraft')
            ->assertHasNoErrors();

        // Byte-identical to pre-Task-18 behaviour: only SharesContent's own
        // Task 5 `creating` default applies (out of this task's scope) -- no
        // explicit share_scope / share_targets write from this task's code.
        $this->assertDatabaseHas('downloads', [
            'title_en' => 'Plain Old Download',
            'publish_status' => 'draft',
            'share_scope' => Download::SHARE_SCOPE_MASTER_ALL,
            'share_targets' => null,
        ]);
    }

    public function test_banner_form_has_no_share_scope_control_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['cms.app-slider.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(AppSliderForm::class)
            ->assertSet('suborgsEnabled', false)
            ->assertDontSee(__('suborgs.share_scope.label'));
    }

    public function test_banner_form_saves_unchanged_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['cms.app-slider.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(AppSliderForm::class)
            ->set('form.title_en', 'Plain Old Slide')
            ->set('imageUpload', UploadedFile::fake()->image('slide.jpg', 1600, 900))
            ->call('saveDraft')
            ->assertHasNoErrors();

        // Byte-identical to pre-Task-19a behaviour: only SharesContent's own
        // Task 5 `creating` default applies (out of this task's scope) -- no
        // explicit share_scope / share_targets write from this task's code.
        $this->assertDatabaseHas('banners', [
            'title_en' => 'Plain Old Slide',
            'publish_status' => 'draft',
            'share_scope' => Banner::SHARE_SCOPE_MASTER_ALL,
            'share_targets' => null,
        ]);
    }

    public function test_announcement_banner_manager_has_no_share_scope_control_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['announcement_banner.view', 'announcement_banner.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(AnnouncementBannerManager::class)
            ->call('openCreate')
            ->assertSet('suborgsEnabled', false)
            ->assertDontSee(__('suborgs.share_scope.label'));
    }

    public function test_announcement_banner_manager_saves_unchanged_when_module_off(): void
    {
        Storage::fake('public');
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['announcement_banner.view', 'announcement_banner.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(AnnouncementBannerManager::class)
            ->call('openCreate')
            ->set('title', 'Plain Old Announcement')
            ->set('imageUpload', UploadedFile::fake()->image('banner.jpg', 800, 600))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('announcement_banners', [
            'title' => 'Plain Old Announcement',
            'is_active' => true,
            'share_scope' => AnnouncementBanner::SHARE_SCOPE_MASTER_ALL,
            'share_targets' => null,
        ]);
    }

    public function test_ad_banner_manager_page_has_no_share_scope_control_when_module_off(): void
    {
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['ad_banner.view', 'ad_banner.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(AdBannerManagerPage::class)
            ->call('openCreate')
            ->assertSet('suborgsEnabled', false)
            ->assertDontSee(__('suborgs.share_scope.label'));
    }

    public function test_ad_banner_manager_page_saves_unchanged_when_module_off(): void
    {
        Storage::fake('public');
        $this->uninstallSuborgsModule();
        $admin = $this->adminWith(['ad_banner.view', 'ad_banner.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(AdBannerManagerPage::class)
            ->call('openCreate')
            ->set('title', 'Plain Old Ad Banner')
            ->set('redirectUrl', 'https://example.com')
            ->set('targetPages', [AdBanner::PAGE_HOME])
            ->set('imageUpload', UploadedFile::fake()->image('ad.jpg', 900, 600))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('ad_banners', [
            'title' => 'Plain Old Ad Banner',
            'is_active' => true,
            'share_scope' => AdBanner::SHARE_SCOPE_MASTER_ALL,
            'share_targets' => null,
        ]);
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    private function installSuborgsModule(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => true]);
        Settings::flushCache();
    }

    private function uninstallSuborgsModule(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => false]);
        Settings::flushCache();
    }

    private function makeSubOrg(string $slug, string $name): SubOrg
    {
        return SubOrg::withoutEvents(fn () => SubOrg::create([
            'slug' => $slug,
            'name_en' => $name,
            'status' => SubOrg::STATUS_ACTIVE,
        ]));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions, ?int $subOrgId = null): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true, 'sub_org_id' => $subOrgId]);

        foreach ($permissions as $name) {
            $this->grantPermission($admin, $name);
        }

        return $admin;
    }

    private function grantPermission(AdminUser $admin, string $name): void
    {
        $permission = Permission::query()->firstOrCreate(
            ['name' => $name],
            ['display_name' => ucfirst(str_replace('.', ' ', $name)), 'group' => 'content'],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);
    }

    /**
     * Invokes a protected/private method on a Livewire component instance
     * without going through mount() -- mirrors DocsTabSchemaTreeTest's
     * ReflectionMethod idiom. Used to exercise shareScopeOptions()/
     * defaultShareScope()/rules() directly for cases the Phase A
     * master-gate would otherwise make unreachable through a mounted form.
     *
     * @param  array<int,mixed>  $args
     */
    private function invokeProtected(object $component, string $method, array $args = []): mixed
    {
        $reflection = new ReflectionMethod($component, $method);
        $reflection->setAccessible(true);

        return $reflection->invoke($component, ...$args);
    }
}
