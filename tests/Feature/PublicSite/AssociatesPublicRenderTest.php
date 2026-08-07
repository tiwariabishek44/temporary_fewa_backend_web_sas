<?php

namespace Tests\Feature\PublicSite;

use App\Models\Associate;
use App\Models\AssociateType;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 — public rendering of associates.
 *
 * Exercises the reusable <x-public.associates-block :placement="..."> component
 * and the grouped /associates page view, asserting that only the right
 * placement's active associates surface and that inactive types/associates and
 * empty placements are hidden. Component/view render assertions are used
 * (rather than HTTP requests to / or /associates) because the test host is a
 * central domain without tenant context (see feedback_tenant_api_tests_404_locally).
 */
class AssociatesPublicRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
        app()->setLocale('en');
    }

    private function renderBlock(string $placement): string
    {
        return Blade::render(
            '<x-public.associates-block :placement="$placement" />',
            ['placement' => $placement]
        );
    }

    private function renderFooterBlock(string $placement): string
    {
        return Blade::render(
            '<x-public.associates-block :placement="$placement" variant="footer" />',
            ['placement' => $placement]
        );
    }

    private function seedAssociate(AssociateType $type, array $attrs = []): Associate
    {
        return Associate::factory()->for($type, 'associateType')->create($attrs);
    }

    // ------------------------------------------------------------------
    // Reusable block component
    // ------------------------------------------------------------------

    public function test_above_footer_block_renders_only_above_footer_active_associates(): void
    {
        $aboveType = AssociateType::factory()->placement('above_footer')->create(['name_en' => 'Above Partners']);
        $this->seedAssociate($aboveType, ['name_en' => 'Above Co', 'logo_path' => 'logos/above.png']);

        $footerType = AssociateType::factory()->placement('in_footer')->create(['name_en' => 'Footer Partners']);
        $this->seedAssociate($footerType, ['name_en' => 'Footer Co', 'logo_path' => 'logos/footer.png']);

        $html = $this->renderBlock('above_footer');

        $this->assertStringContainsString('Above Co', $html);
        $this->assertStringNotContainsString('Footer Co', $html);
    }

    public function test_in_footer_block_renders_only_in_footer_active_associates(): void
    {
        $footerType = AssociateType::factory()->placement('in_footer')->create(['name_en' => 'Footer Partners']);
        $this->seedAssociate($footerType, ['name_en' => 'Footer Co', 'logo_path' => 'logos/footer.png']);

        $aboveType = AssociateType::factory()->placement('above_footer')->create(['name_en' => 'Above Partners']);
        $this->seedAssociate($aboveType, ['name_en' => 'Above Co', 'logo_path' => 'logos/above.png']);

        $html = $this->renderFooterBlock('in_footer');

        $this->assertStringContainsString('Footer Co', $html);
        $this->assertStringNotContainsString('Above Co', $html);
    }

    public function test_block_renders_outbound_link_with_noopener_when_link_present(): void
    {
        $type = AssociateType::factory()->placement('above_footer')->create();
        $this->seedAssociate($type, [
            'name_en' => 'Linked Co',
            'logo_path' => 'logos/linked.png',
            'link_url' => 'https://partner.example.com',
        ]);

        $html = $this->renderBlock('above_footer');

        $this->assertStringContainsString('https://partner.example.com', $html);
        $this->assertStringContainsString('target="_blank"', $html);
        $this->assertStringContainsString('rel="noopener', $html);
    }

    public function test_block_is_empty_when_placement_has_no_active_associates(): void
    {
        // Inactive type with an active associate — must not surface.
        $inactiveType = AssociateType::factory()->inactive()->placement('above_footer')->create();
        $this->seedAssociate($inactiveType, ['name_en' => 'Hidden Co', 'logo_path' => 'logos/hidden.png']);

        // Active type but the associate itself is inactive — must not surface.
        $activeType = AssociateType::factory()->placement('above_footer')->create();
        $this->seedAssociate($activeType, ['name_en' => 'Dormant Co', 'logo_path' => 'logos/dormant.png', 'is_active' => false]);

        $html = trim($this->renderBlock('above_footer'));

        $this->assertSame('', $html, 'Empty placement must render nothing at all');
    }

    public function test_block_renders_nothing_for_placement_with_no_types(): void
    {
        $html = trim($this->renderBlock('above_footer'));

        $this->assertSame('', $html);
    }

    // ------------------------------------------------------------------
    // Grouped /associates page view
    // ------------------------------------------------------------------

    private function renderAssociatesPage(): string
    {
        $groups = \App\Support\Content\HomePageRepository::groupedAssociates('en', null);

        return view('public.associates', ['groups' => $groups])->render();
    }

    public function test_associates_page_lists_all_active_types_grouped_with_their_associates(): void
    {
        $hiddenType = AssociateType::factory()->placement('hidden')->create([
            'name_en' => 'Strategic Allies',
            'description_en' => 'Long-term strategic relationships.',
            'order_index' => 1,
        ]);
        $this->seedAssociate($hiddenType, ['name_en' => 'Ally One', 'logo_path' => 'logos/ally.png']);

        $homeType = AssociateType::factory()->placement('home_section')->create([
            'name_en' => 'Sponsors',
            'order_index' => 2,
        ]);
        $this->seedAssociate($homeType, ['name_en' => 'Sponsor Two', 'logo_path' => 'logos/sponsor.png']);

        $html = $this->renderAssociatesPage();

        // Both active types appear regardless of placement.
        $this->assertStringContainsString('Strategic Allies', $html);
        $this->assertStringContainsString('Long-term strategic relationships.', $html);
        $this->assertStringContainsString('Sponsors', $html);
        // Their active associates appear.
        $this->assertStringContainsString('Ally One', $html);
        $this->assertStringContainsString('Sponsor Two', $html);
    }

    public function test_associates_page_hides_inactive_types_and_inactive_associates(): void
    {
        $inactiveType = AssociateType::factory()->inactive()->placement('hidden')->create([
            'name_en' => 'Retired Partners',
        ]);
        $this->seedAssociate($inactiveType, ['name_en' => 'Old Co', 'logo_path' => 'logos/old.png']);

        $activeType = AssociateType::factory()->placement('hidden')->create([
            'name_en' => 'Current Partners',
        ]);
        $this->seedAssociate($activeType, ['name_en' => 'Now Co', 'logo_path' => 'logos/now.png']);
        $this->seedAssociate($activeType, ['name_en' => 'Gone Co', 'logo_path' => 'logos/gone.png', 'is_active' => false]);

        $html = $this->renderAssociatesPage();

        $this->assertStringContainsString('Current Partners', $html);
        $this->assertStringContainsString('Now Co', $html);
        $this->assertStringNotContainsString('Retired Partners', $html);
        $this->assertStringNotContainsString('Old Co', $html);
        $this->assertStringNotContainsString('Gone Co', $html);
    }

    public function test_associates_page_renders_empty_state_when_no_active_associates(): void
    {
        $html = $this->renderAssociatesPage();

        // The page still renders (no 404 coupling) and shows the empty copy.
        $this->assertStringContainsString(__('associates.public.empty'), $html);
    }

    public function test_associates_page_renders_outbound_links_with_noopener(): void
    {
        $type = AssociateType::factory()->placement('hidden')->create(['name_en' => 'Linked Group']);
        $this->seedAssociate($type, [
            'name_en' => 'Linked Co',
            'logo_path' => 'logos/linked.png',
            'link_url' => 'https://group.example.com',
        ]);

        $html = $this->renderAssociatesPage();

        $this->assertStringContainsString('https://group.example.com', $html);
        $this->assertStringContainsString('rel="noopener', $html);
    }

    // ------------------------------------------------------------------
    // Item 1 — optional associate name (null name must not break render)
    // ------------------------------------------------------------------

    public function test_block_renders_logo_for_an_associate_without_a_name(): void
    {
        $type = AssociateType::factory()->placement('above_footer')->create(['name_en' => 'No Name Partners']);
        $this->seedAssociate($type, [
            'name_en' => null,
            'name_ne' => null,
            'logo_path' => 'logos/anon.png',
            'logo_alt_en' => null,
            'logo_alt_ne' => null,
        ]);

        $html = $this->renderBlock('above_footer');

        // The logo still renders and nothing fatals on the null name.
        $this->assertStringContainsString('logos/anon.png', $html);
        // No empty caption element is emitted for the missing name.
        $this->assertStringNotContainsString('<p class="text-center text-sm font-medium text-text"></p>', $html);
    }

    public function test_associates_page_renders_logo_for_an_associate_without_a_name(): void
    {
        $type = AssociateType::factory()->placement('hidden')->create(['name_en' => 'Anonymous Group']);
        $this->seedAssociate($type, [
            'name_en' => null,
            'name_ne' => null,
            'logo_path' => 'logos/no-name.png',
            'logo_alt_en' => null,
            'logo_alt_ne' => null,
        ]);

        $html = $this->renderAssociatesPage();

        // Logo and its group still render without error.
        $this->assertStringContainsString('logos/no-name.png', $html);
        $this->assertStringContainsString('Anonymous Group', $html);
        // No empty name caption is emitted for the null-name item.
        $this->assertStringNotContainsString('<p class="line-clamp-2 text-center text-xs font-medium text-text"></p>', $html);
    }

    // ------------------------------------------------------------------
    // Item 3 — home page renders each home_section TYPE as its own block
    // ------------------------------------------------------------------

    private function renderHomeAssociates(string $variant, string $locale): string
    {
        app()->setLocale($locale);

        $home = \App\Support\Content\HomePageRepository::forWeb($locale);

        return Blade::render(
            '@include("public.home.sections.associates.'.$variant.'")',
            ['home' => $home]
        );
    }

    public function test_home_associates_render_each_active_type_as_its_own_heading_en(): void
    {
        $partners = AssociateType::factory()->placement('home_section')->create([
            'name_en' => 'Strategic Partners',
            'name_ne' => 'रणनीतिक साझेदार',
            'order_index' => 1,
        ]);
        $this->seedAssociate($partners, ['name_en' => 'Partner Co', 'logo_path' => 'logos/partner.png']);

        $remittance = AssociateType::factory()->placement('home_section')->create([
            'name_en' => 'Remittance Services',
            'name_ne' => 'रेमिट्यान्स सेवा',
            'order_index' => 2,
        ]);
        $this->seedAssociate($remittance, ['name_en' => 'Remit Co', 'logo_path' => 'logos/remit.png']);

        foreach (['default', 'marquee', 'compact-grid'] as $variant) {
            $html = $this->renderHomeAssociates($variant, 'en');

            $this->assertStringContainsString('Strategic Partners', $html, "[$variant] type 1 heading missing");
            $this->assertStringContainsString('Remittance Services', $html, "[$variant] type 2 heading missing");
            $this->assertStringContainsString('Partner Co', $html, "[$variant] type 1 associate missing");
            $this->assertStringContainsString('Remit Co', $html, "[$variant] type 2 associate missing");
            // The generic catch-all heading is no longer the (sole) heading.
            $this->assertStringNotContainsString(__('home.sections.associates'), $html, "[$variant] generic heading leaked");
        }
    }

    public function test_home_associates_render_type_names_in_nepali(): void
    {
        $partners = AssociateType::factory()->placement('home_section')->create([
            'name_en' => 'Strategic Partners',
            'name_ne' => 'रणनीतिक साझेदार',
            'order_index' => 1,
        ]);
        $this->seedAssociate($partners, ['name_en' => 'Partner Co', 'logo_path' => 'logos/partner.png']);

        $html = $this->renderHomeAssociates('default', 'ne');

        $this->assertStringContainsString('रणनीतिक साझेदार', $html);
    }

    public function test_home_associates_skip_type_groups_with_no_active_associates(): void
    {
        $withItems = AssociateType::factory()->placement('home_section')->create([
            'name_en' => 'Has Logos',
            'order_index' => 1,
        ]);
        $this->seedAssociate($withItems, ['name_en' => 'Visible Co', 'logo_path' => 'logos/visible.png']);

        // Active type but only an inactive associate — must be skipped entirely.
        $empty = AssociateType::factory()->placement('home_section')->create([
            'name_en' => 'Empty Group',
            'order_index' => 2,
        ]);
        $this->seedAssociate($empty, ['name_en' => 'Hidden Co', 'logo_path' => 'logos/hidden.png', 'is_active' => false]);

        $html = $this->renderHomeAssociates('default', 'en');

        $this->assertStringContainsString('Has Logos', $html);
        $this->assertStringContainsString('Visible Co', $html);
        $this->assertStringNotContainsString('Empty Group', $html);
    }

    public function test_home_associates_render_nothing_when_no_home_section_groups(): void
    {
        // A type on a different placement must not surface on the home page.
        $footer = AssociateType::factory()->placement('in_footer')->create(['name_en' => 'Footer Group']);
        $this->seedAssociate($footer, ['name_en' => 'Footer Co', 'logo_path' => 'logos/footer.png']);

        $html = trim($this->renderHomeAssociates('default', 'en'));

        $this->assertStringNotContainsString('Footer Group', $html);
        $this->assertStringNotContainsString('Footer Co', $html);
    }
}
