<?php

namespace Tests\Feature\I18n;

use App\Http\Resources\ActivityResource;
use App\Http\Resources\BannerResource;
use App\Models\Activity;
use App\Models\Banner;
use App\Models\ContactPage;
use App\Models\Event;
use App\Models\HomePage;
use App\Models\News;
use App\Support\Content\HomePageRepository;
use App\Support\Content\StaticPageRepository;
use App\Support\I18n\LocalePicker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Str;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Read/presentation layer is locale-DYNAMIC: content renders in the active
 * locale (en/ne/ko/…), not just en/ne. Proves the converted `localizedX()`
 * model accessors, the content repositories (HomePage/StaticPage) and the API
 * resources now serve `ko` while keeping en/ne output byte-identical.
 */
class LocaleDynamicReadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        EventFacade::fake([TenantCreated::class, TenantDeleted::class]);
        App::setLocale('en');
    }

    public function test_news_localized_accessors_render_ko_and_hold_en_ne_parity(): void
    {
        $news = News::create([
            'title' => ['en' => 'Title EN', 'ne' => 'शीर्षक', 'ko' => '제목'],
            'summary' => ['en' => 'Sum EN', 'ne' => 'सारांश', 'ko' => '요약'],
            'body' => ['en' => 'Body EN', 'ne' => 'विवरण', 'ko' => '본문'],
            'slug' => 'ko-news-'.Str::random(6),
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        // en/ne parity — byte-identical to the old ternary output.
        $this->assertSame('Title EN', $news->localizedTitle('en'));
        $this->assertSame('शीर्षक', $news->localizedTitle('ne'));
        $this->assertSame('Sum EN', $news->localizedSummary('en'));
        $this->assertSame('सारांश', $news->localizedSummary('ne'));

        // ko now renders (previously fell back to English).
        $this->assertSame('제목', $news->localizedTitle('ko'));
        $this->assertSame('요약', $news->localizedSummary('ko'));
        $this->assertSame('본문', $news->localizedBody('ko'));
    }

    public function test_ko_missing_value_falls_back_to_english(): void
    {
        $news = News::create([
            'title' => ['en' => 'Only EN', 'ne' => 'ने'],
            'summary' => ['en' => 'S'],
            'body' => ['en' => 'B'],
            'slug' => 'fb-news-'.Str::random(6),
        ]);

        // No ko value -> fallback chain (ko -> default -> en) yields English.
        $this->assertSame('Only EN', $news->localizedTitle('ko'));
        // summary has only en -> ko falls back to the English value.
        $this->assertSame('S', $news->localizedSummary('ko'));
        $this->assertSame('S', $news->localizedSummary('en'));

        // A base with no value in ANY locale -> nullable accessor stays null.
        $empty = News::create([
            'title' => ['en' => 'T'],
            'slug' => 'empty-'.Str::random(6),
        ]);
        $this->assertNull($empty->localizedSummary('ko'));
        $this->assertNull($empty->localizedSummary('en'));
    }

    public function test_event_localized_accessors_render_ko(): void
    {
        $event = Event::factory()->create();
        $event->setTranslations('title', ['en' => 'Event EN', 'ne' => 'कार्यक्रम', 'ko' => '행사'])
            ->setTranslations('summary', ['en' => 'ES', 'ko' => '요약'])
            ->setTranslations('venue', ['en' => 'Hall', 'ne' => 'हल', 'ko' => '홀'])
            ->save();
        $event = $event->fresh();

        $this->assertSame('Event EN', $event->localizedTitle('en'));
        $this->assertSame('कार्यक्रम', $event->localizedTitle('ne'));
        $this->assertSame('행사', $event->localizedTitle('ko'));
        $this->assertSame('요약', $event->localizedSummary('ko'));
        $this->assertSame('홀', $event->localizedVenue('ko'));
    }

    public function test_app_locale_drives_accessor_when_locale_arg_omitted(): void
    {
        $news = News::create([
            'title' => ['en' => 'EN', 'ne' => 'ने', 'ko' => '한국'],
            'summary' => ['en' => 'S'],
            'body' => ['en' => 'B'],
            'slug' => 'app-loc-'.Str::random(6),
        ]);

        App::setLocale('ko');
        // localized() (no arg) resolves via the cached app locale.
        $this->assertSame('한국', $news->localized('title'));
    }

    public function test_home_page_repository_renders_ko_and_keeps_en_ne(): void
    {
        $page = HomePage::factory()->create();
        $page->setTranslations('who_title', ['en' => 'Who We Are', 'ne' => 'हाम्रो बारे', 'ko' => '우리는'])
            ->setTranslations('president_title', ['en' => 'President Message', 'ko' => '회장 메시지'])
            ->save();

        $this->assertSame('Who We Are', HomePageRepository::forWeb('en')['who_we_are']['title']);
        $this->assertSame('हाम्रो बारे', HomePageRepository::forWeb('ne')['who_we_are']['title']);
        $this->assertSame('우리는', HomePageRepository::forWeb('ko')['who_we_are']['title']);

        // Missing ne on president_title -> ne falls back to en (unchanged behaviour).
        $this->assertSame('President Message', HomePageRepository::forWeb('ne')['president']['title']);
        // ko present -> renders Korean.
        $this->assertSame('회장 메시지', HomePageRepository::forWeb('ko')['president']['title']);
    }

    public function test_static_page_repository_contact_renders_ko(): void
    {
        $page = ContactPage::factory()->create();
        $page->setTranslations('banner_title', ['en' => 'Contact Us', 'ne' => 'सम्पर्क', 'ko' => '연락처'])
            ->setTranslations('intro_title', ['en' => 'Reach us', 'ko' => '문의'])
            ->save();

        $this->assertSame('Contact Us', StaticPageRepository::contact('en')['banner']['title']);
        $this->assertSame('सम्पर्क', StaticPageRepository::contact('ne')['banner']['title']);
        $this->assertSame('연락처', StaticPageRepository::contact('ko')['banner']['title']);
        $this->assertSame('문의', StaticPageRepository::contact('ko')['intro']['title']);
    }

    public function test_activity_resource_serves_ko_and_preserves_raw_suffix_keys(): void
    {
        $activity = Activity::factory()->create();
        $activity->setTranslations('title', ['en' => 'Activity EN', 'ne' => 'गतिविधि', 'ko' => '활동'])
            ->setTranslations('description', ['en' => 'Desc EN', 'ko' => '설명'])
            ->save();

        $ko = (new ActivityResource($activity->fresh()))->toArray(Request::create('/api/v1/activities?lang=ko'));
        $en = (new ActivityResource($activity->fresh()))->toArray(Request::create('/api/v1/activities?lang=en'));

        $this->assertSame('활동', $ko['title']);
        $this->assertSame('설명', $ko['description']);
        // Raw suffix keys (Flutter back-compat) unchanged and still English.
        $this->assertSame('Activity EN', $ko['title_en']);
        $this->assertSame('Activity EN', $en['title']);
    }

    public function test_banner_resource_serves_ko(): void
    {
        $banner = Banner::factory()->create();
        $banner->setTranslations('title', ['en' => 'Banner EN', 'ne' => 'ब्यानर', 'ko' => '배너'])
            ->setTranslations('alt_text', ['en' => 'Alt EN', 'ko' => '대체'])
            ->save();

        $ko = (new BannerResource($banner->fresh()))->toArray(Request::create('/api/v1/banners?lang=ko'));

        $this->assertSame('배너', $ko['title']);
        $this->assertSame('대체', $ko['alt']);
    }

    public function test_form_and_availability_network_accessors_render_ko(): void
    {
        $form = \App\Models\Form::factory()->create();
        $form->setTranslations('title', ['en' => 'Form EN', 'ne' => 'फारम', 'ko' => '양식'])->save();
        $this->assertSame('Form EN', $form->title('en'));
        $this->assertSame('फारम', $form->title('ne'));
        $this->assertSame('양식', $form->title('ko'));

        $network = \App\Models\AvailabilityNetwork::factory()->create();
        $network->setTranslations('title', ['en' => 'Net EN', 'ne' => 'नेट', 'ko' => '네트'])->save();
        $this->assertSame('Net EN', $network->title('en'));
        $this->assertSame('नेट', $network->title('ne'));
        $this->assertSame('네트', $network->title('ko'));
    }

    public function test_seo_meta_for_locale_renders_ko(): void
    {
        $seo = \App\Models\SeoMeta::create([
            'metable_type' => HomePage::class,
            'metable_id' => 1,
            'route_name' => 'public.home',
            'meta_title' => ['en' => 'Home', 'ne' => 'गृह', 'ko' => '홈'],
            'meta_description' => ['en' => 'Desc', 'ko' => '설명'],
        ]);

        $this->assertSame('Home', $seo->forLocale('en')['meta_title']);
        $this->assertSame('गृह', $seo->forLocale('ne')['meta_title']);
        $this->assertSame('홈', $seo->forLocale('ko')['meta_title']);
        // meta_description missing ne -> ne falls back to en; ko present.
        $this->assertSame('Desc', $seo->forLocale('ne')['meta_description']);
        $this->assertSame('설명', $seo->forLocale('ko')['meta_description']);
    }

    public function test_locale_picker_fallback_chain(): void
    {
        $this->assertSame('K', LocalePicker::pick(['en' => 'E', 'ne' => 'N', 'ko' => 'K'], 'ko'));
        // ko missing -> falls back to en.
        $this->assertSame('E', LocalePicker::pick(['en' => 'E', 'ne' => 'N'], 'ko'));
        // requested + en both empty -> first non-empty wins.
        $this->assertSame('N', LocalePicker::pick(['ne' => 'N'], 'en'));
        // empty map -> null.
        $this->assertNull(LocalePicker::pick([], 'en'));
        // empty-string values are skipped.
        $this->assertSame('K', LocalePicker::pick(['en' => '', 'ko' => 'K'], 'en'));
    }
}
