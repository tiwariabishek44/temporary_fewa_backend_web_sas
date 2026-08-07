<?php

namespace Tests\Feature\Marketing;

use App\Livewire\Superadmin\Marketing\FaqsTable;
use App\Livewire\Superadmin\Marketing\LandingPageEditor;
use App\Livewire\Superadmin\Marketing\TestimonialsTable;
use App\Livewire\Superadmin\Plans\PlanForm;
use App\Models\LandingFaq;
use App\Models\LandingPage;
use App\Models\LandingPageSection;
use App\Models\LandingTestimonial;
use App\Models\Plan;
use App\Models\SuperadminUser;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class SuperadminMarketingTest extends TestCase
{
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    protected function setUp(): void
    {
        parent::setUp();

        // SetCentralUrlDefaults middleware sets this on real requests; Livewire
        // test rendering bypasses HTTP middleware so we set it manually.
        $hosts = config('tenancy.central_domains', []);
        \URL::defaults(['centraldomain' => $hosts[0] ?? 'localhost']);

        $admin = SuperadminUser::create([
            'name' => 'Test Superadmin',
            'email' => 'super@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        Auth::guard('superadmin')->login($admin);
    }

    public function test_plan_form_round_trips_marketing_features_and_public_fields(): void
    {
        $component = Livewire::test(PlanForm::class)
            ->set('name', 'Test Plan')
            ->set('slug', 'test-plan')
            ->set('price_monthly', '2500')
            ->set('currency', 'NPR')
            ->set('included_modules', ['membership'])
            ->set('is_active', true)
            ->set('is_public', true)
            ->set('public_sort_order', '5')
            ->set('marketing_features_en_raw', "Up to 200 members\nPDF exports\nBilingual notifications")
            ->set('marketing_features_ne_raw', "२०० सदस्य\nPDF निर्यात")
            ->set('sort_order', '0')
            ->set('sms_quota_monthly', '0')
            ->set('ai_calls_monthly', '0')
            ->set('sms_overage_rate', '0')
            ->set('ai_overage_rate', '0')
            ->set('storage_overage_rate', '0')
            ->call('save');

        $plan = Plan::where('slug', 'test-plan')->first();
        $this->assertNotNull($plan);
        $this->assertTrue($plan->is_public);
        $this->assertSame(5, $plan->public_sort_order);
        $this->assertSame(['Up to 200 members', 'PDF exports', 'Bilingual notifications'], $plan->marketing_features_en);
        $this->assertSame(['२०० सदस्य', 'PDF निर्यात'], $plan->marketing_features_ne);
    }

    public function test_plan_form_strips_blank_lines_from_marketing_features(): void
    {
        Livewire::test(PlanForm::class)
            ->set('name', 'Spaced Plan')
            ->set('slug', 'spaced-plan')
            ->set('price_monthly', '1000')
            ->set('currency', 'NPR')
            ->set('included_modules', ['membership'])
            ->set('is_active', true)
            ->set('is_public', true)
            ->set('public_sort_order', '1')
            ->set('marketing_features_en_raw', "Feature one\n\n\nFeature two\n   \nFeature three")
            ->set('sort_order', '0')
            ->set('sms_quota_monthly', '0')
            ->set('ai_calls_monthly', '0')
            ->set('sms_overage_rate', '0')
            ->set('ai_overage_rate', '0')
            ->set('storage_overage_rate', '0')
            ->call('save');

        $plan = Plan::where('slug', 'spaced-plan')->first();
        $this->assertSame(['Feature one', 'Feature two', 'Feature three'], $plan->marketing_features_en);
    }

    public function test_landing_page_editor_persists_section_with_bilingual_json_content(): void
    {
        $page = LandingPage::create([
            'slug' => 'about',
            'title' => 'About',
            'is_published' => true,
            'is_system' => true,
        ]);

        $bilingualJson = json_encode([
            'title' => ['en' => 'Hello', 'ne' => 'नमस्ते'],
            'body' => ['en' => 'World', 'ne' => 'संसार'],
        ], JSON_UNESCAPED_UNICODE);

        Livewire::test(LandingPageEditor::class, ['page' => $page->id])
            ->set('sections', [
                [
                    'id' => null,
                    'type' => LandingPageSection::TYPE_TEXT,
                    'title' => 'admin label',
                    'subtitle' => '',
                    'content_json' => $bilingualJson,
                    'sort_order' => '1',
                    'is_visible' => true,
                ],
            ])
            ->call('save');

        $section = LandingPageSection::where('page_id', $page->id)->first();
        $this->assertNotNull($section);
        $this->assertSame(['en' => 'Hello', 'ne' => 'नमस्ते'], $section->content['title']);
        $this->assertSame('admin label', $section->title);
        $this->assertSame('Hello', $section->localized('title', 'en'));
        $this->assertSame('नमस्ते', $section->localized('title', 'ne'));
    }

    public function test_landing_page_editor_rejects_invalid_json(): void
    {
        $page = LandingPage::create([
            'slug' => 'about',
            'title' => 'About',
            'is_published' => true,
            'is_system' => true,
        ]);

        Livewire::test(LandingPageEditor::class, ['page' => $page->id])
            ->set('sections', [
                [
                    'id' => null,
                    'type' => LandingPageSection::TYPE_TEXT,
                    'title' => '',
                    'subtitle' => '',
                    'content_json' => '{this is not json}',
                    'sort_order' => '1',
                    'is_visible' => true,
                ],
            ])
            ->call('save')
            ->assertHasErrors('sections.0.content_json');

        $this->assertSame(0, LandingPageSection::query()->count());
    }

    public function test_landing_page_editor_round_trips_existing_sections(): void
    {
        $page = LandingPage::create([
            'slug' => 'about',
            'title' => 'About',
            'is_published' => true,
            'is_system' => true,
        ]);

        $existing = LandingPageSection::create([
            'page_id' => $page->id,
            'type' => LandingPageSection::TYPE_TEXT,
            'title' => 'kept',
            'content' => ['title' => 'Kept', 'body' => 'Original'],
            'sort_order' => 1,
            'is_visible' => true,
        ]);

        $component = Livewire::test(LandingPageEditor::class, ['page' => $page->id]);

        // Loaded section should be in $sections array
        $this->assertCount(1, $component->get('sections'));
        $loaded = $component->get('sections')[0];
        $this->assertSame($existing->id, $loaded['id']);
        $this->assertStringContainsString('Kept', $loaded['content_json']);
    }

    public function test_testimonials_table_inline_crud(): void
    {
        Livewire::test(TestimonialsTable::class)
            ->set('name', 'Sita')
            ->set('organization', 'HC')
            ->set('role', 'Secretary')
            ->set('quote', 'Great product')
            ->set('sort_order', '1')
            ->set('is_active', true)
            ->call('save');

        $row = LandingTestimonial::query()->first();
        $this->assertNotNull($row);
        $this->assertSame('Sita', $row->name);

        // Edit
        Livewire::test(TestimonialsTable::class)
            ->call('startEdit', $row->id)
            ->set('quote', 'Updated quote')
            ->call('save');

        $this->assertSame('Updated quote', $row->fresh()->quote);

        // Toggle
        Livewire::test(TestimonialsTable::class)->call('toggle', $row->id);
        $this->assertFalse((bool) $row->fresh()->is_active);

        // Delete
        Livewire::test(TestimonialsTable::class)->call('delete', $row->id);
        $this->assertSame(0, LandingTestimonial::query()->count());
    }

    public function test_faqs_table_inline_crud(): void
    {
        Livewire::test(FaqsTable::class)
            ->set('question', 'Is there a trial?')
            ->set('answer', 'Yes, 14 days.')
            ->set('category', 'pricing')
            ->set('sort_order', '1')
            ->set('is_active', true)
            ->call('save');

        $faq = LandingFaq::query()->first();
        $this->assertNotNull($faq);
        $this->assertSame('Is there a trial?', $faq->question);
        $this->assertSame('pricing', $faq->category);
    }
}
