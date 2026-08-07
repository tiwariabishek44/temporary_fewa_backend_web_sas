<?php

namespace Tests\Feature\IdCards;

use App\Livewire\Superadmin\Tenants\TenantIdCard;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\Tenant;
use App\Models\User;
use App\Services\IdCards\IssueService;
use App\Services\IdCards\Renderer;
use App\Services\IdCards\Rendering\IdCardRendererDriver;
use App\Support\IdCards\RolpaliContactFieldRemoval;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * End-to-end regression for the Rolpali phone-number removal fix — drives the
 * REAL production pipeline (IssueService::createDraft() -> applyFieldSlotMap()
 * -> Renderer::render()) rather than a Livewire component fragment (see
 * CLAUDE.md's Livewire full-page testing gotcha: Livewire::test() never proves
 * a real render path here anyway — this is a service-layer, not UI, concern).
 *
 * institutional-portrait-v2 is ALSO live for NCDA with the identical
 * `contact_no` slot-map entry (confirmed against a read-only production DB
 * check on 2026-07-15), so the fix is data-only: RolpaliContactFieldRemoval
 * strips Rolpali's OWN id_card_templates.options_json['fields'] entry; the
 * shared SVG layout and TenantIdCard::defaultFieldSlotMap() code default are
 * untouched. This test builds a template shaped exactly like Rolpali's AFTER
 * that fix has run, issues a real member's card through it, and proves the
 * member's phone number never reaches the rendered SVG while the rest of the
 * card (name, photo placeholder, other slot-map fields) still does.
 *
 * RESOLVED (2026-07-15, fix/idcard-hide-blank-field-rows): the static
 * "सम्पर्क नं :" label baked into front.svg used to keep rendering with nothing
 * after the colon even after this fix — front.svg's contact_no row is now
 * wrapped `<g data-field="contact_no">…</g>` and
 * Renderer::stripBlankFieldGroups() hides the whole group when blank. See
 * tests/Feature/IdCards/IdCardHideBlankFieldGroupTest.php for the assertion
 * that the label itself (not just the value) is gone for Rolpali, while NCDA's
 * populated row is unaffected.
 */
class RolpaliContactNoRemovalRenderTest extends TestCase
{
    use RefreshDatabase;

    /** @var object{svgs: array<int,string>} */
    private object $spy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->spy = new class implements IdCardRendererDriver
        {
            /** @var array<int,string> */
            public array $svgs = [];

            public function render(string $svg, array $options = []): string
            {
                $this->svgs[] = $svg;

                return "\x89PNG\r\n\x1a\n";
            }
        };

        config([
            'settings.defaults.org.name_en' => 'Rolpali Sewa Samaj',
            'settings.defaults.org.name_ne' => 'रोल्पाली सेवा समाज',
        ]);
    }

    private function renderer(): Renderer
    {
        return new Renderer($this->spy, app(FilesystemFactory::class));
    }

    /**
     * A Rolpali-shaped institutional-portrait-v2 template AFTER
     * RolpaliContactFieldRemoval::removeForTenant() has run against it — i.e.
     * exactly what every Rolpali card renders from once this task's migration
     * has executed in production.
     */
    private function makeFixedTemplate(): IdCardTemplate
    {
        $template = IdCardTemplate::factory()->create([
            'preset_key' => 'institutional-portrait-v2',
            'layout_key' => 'institutional-portrait-v2',
            'has_back' => true,
            'width' => 638,
            'height' => 1012,
            'primary_color' => '#12284C',
            'secondary_color' => '#C9A24B',
            'accent_color' => '#B01E28',
            'options_json' => [
                'fields' => TenantIdCard::defaultFieldSlotMap(),
            ],
        ]);

        $rolpali = new Tenant;
        $rolpali->id = RolpaliContactFieldRemoval::ROLPALI_TENANT;
        $rolpali->slug = RolpaliContactFieldRemoval::ROLPALI_TENANT;

        $removed = RolpaliContactFieldRemoval::removeForTenant($rolpali);
        $this->assertSame(1, $removed, 'sanity: the fix must actually strip contact_no from the fixture template');

        return $template->fresh();
    }

    public function test_phone_number_is_absent_after_the_fix_while_other_fields_still_render(): void
    {
        Storage::fake('private');

        $type = MembershipType::factory()->create();

        $user = User::factory()->create([
            'name' => 'Naul Bahadur Gharti Magar',
            'phone' => '9800011122',
            'is_member' => true,
            'is_active' => true,
        ]);

        $member = Member::factory()
            ->for($user)
            ->for($type, 'membershipType')
            ->create([
                'is_active' => true,
                'is_public' => true,
                'suspended_at' => null,
            ]);

        $template = $this->makeFixedTemplate();

        // Drives the REAL public entry point IssueService::createDraft(), which
        // internally calls applyFieldSlotMap() before persisting payload_json —
        // exactly what the Generate-card admin action does.
        $issue = app(IssueService::class)->createDraft(
            template: $template,
            payload: ['name' => $user->name],
            actor: null,
            recipientType: 'member',
            recipientId: $member->id,
        );

        $this->assertArrayNotHasKey(
            'contact_no',
            $issue->payload_json,
            'the slot map must never populate contact_no once the fix has removed it'
        );

        $this->renderer()->render($template, $issue, $issue->payload_json);
        $front = $this->spy->svgs[0];

        // The bug this fixes: the member's phone number must never appear.
        $this->assertStringNotContainsString('9800011122', $front);
        // An unresolved token must never leak literally onto the card.
        $this->assertStringNotContainsString('{{contact_no}}', $front);

        // Everything else on the card still renders normally.
        $this->assertStringContainsString('Naul Bahadur Gharti Magar', $front);
        $this->assertStringContainsString('रोल्पाली सेवा समाज', $front); // org_name_ne
        // Photo placeholder: no real photo was supplied, so the 1x1 blank PNG
        // data URI is used — proves the photo slot still resolves to SOMETHING
        // rather than an empty/broken href.
        $this->assertStringContainsString('data:image/png;base64,', $front);
    }
}
