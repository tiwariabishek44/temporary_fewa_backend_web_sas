<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Support\Content\HomePageRepository;
use App\Support\Settings\Settings;
use App\Support\Theme\PageSectionLayout;
use App\Support\Theme\Theme;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SectionScopeRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
        Theme::clear();
        app()->setLocale('en');
    }

    private function renderHome(): string
    {
        return view('public.home', [
            'home' => HomePageRepository::forWeb('en'),
            'locale' => 'en',
            'latestDownloads' => [],
            'latestPressReleases' => [],
            'latestNotices' => [],
            'upcomingEvents' => [],
            'sections' => PageSectionLayout::resolve('home'),
        ])->render();
    }

    public function test_custom_section_emits_scope_wrapper_with_raw_and_alias_vars(): void
    {
        AppSetting::updateValue('theme.sections.home', ['value_json' => [
            ['key' => 'banner', 'color_scheme' => 'custom', 'colors' => ['background' => '#0F172A', 'text' => '#FFFFFF']],
        ]]);
        Settings::flushCache();

        $html = $this->renderHome();

        $this->assertStringContainsString('--color-background:#0F172A', $html);
        $this->assertStringContainsString('--color-text:#FFFFFF', $html);
        // Drift guard (spec §5b): derived alias re-declared so it recomputes under override.
        $this->assertStringContainsString('--color-brand-primary:var(--color-primary)', $html);
    }

    public function test_no_overrides_emits_no_scope_style(): void
    {
        $html = $this->renderHome();
        $this->assertStringNotContainsString('--color-brand-primary:var(--color-primary)', $html);
    }
}
