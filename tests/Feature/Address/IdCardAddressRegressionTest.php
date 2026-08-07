<?php

namespace Tests\Feature\Address;

use App\Livewire\Superadmin\Tenants\TenantIdCard;
use App\Models\Address;
use App\Models\District;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\LocalLevel;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\Province;
use App\Services\Address\AddressService;
use App\Services\IdCards\IssueService;
use App\Services\IdCards\Renderer;
use App\Services\IdCards\Rendering\IdCardRendererDriver;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * THE HIGHEST-SEVERITY RISK IN THIS DESIGN (spec §5, §12).
 *
 * Rolpali's live `institutional-portrait-v2` card prints {{permanent_address}} and
 * {{temporary_address}}. Both resolve through IssueService, whose `custom:` branch
 * requires is_scalar(). The moment an address became STRUCTURED, that check would
 * fail and Rolpali's own ID cards would silently print BLANK.
 *
 * This test issues a real card for a member with STRUCTURED addresses, through the
 * real IssueService slot-map + the real Renderer, and asserts both address lines
 * render non-empty. It is the lock on the dual-write, not a driver for new code —
 * Task 4's AddressService already writes the flattened line into the two custom
 * fields the slot map binds, so this may (correctly) pass the moment it is written.
 * If it ever FAILS, the dual-write is writing the wrong key — fix AddressService,
 * never this test.
 */
class IdCardAddressRegressionTest extends TestCase
{
    use RefreshDatabase;

    private object $spy;

    protected function setUp(): void
    {
        parent::setUp();

        // Capture the SVG handed to the driver, exactly as InstitutionalPortraitV2LayoutTest does.
        $this->spy = new class implements IdCardRendererDriver
        {
            /** @var array<int, string> */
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

    /** The Rolpali card template, with the production slot map that binds both address tokens. */
    private function template(): IdCardTemplate
    {
        return IdCardTemplate::factory()->create([
            'preset_key' => 'institutional-portrait-v2',
            'layout_key' => 'institutional-portrait-v2',
            'has_back' => true,
            'width' => 638,
            'height' => 1012,
            'primary_color' => '#12284C',
            'secondary_color' => '#C9A24B',
            'accent_color' => '#B01E28',
            // The exact bindings a Rolpali tenant ships with:
            //   {{permanent_address}} → custom:permanent_address
            //   {{temporary_address}} → custom:temporary_address
            'options_json' => ['fields' => TenantIdCard::defaultFieldSlotMap()],
        ]);
    }

    private function memberWithStructuredAddresses(): Member
    {
        $lumbini = Province::create(['name_en' => 'Lumbini', 'name_ne' => 'लुम्बिनी', 'is_active' => true]);
        $rolpa = District::create([
            'province_id' => $lumbini->id, 'name_en' => 'Rolpa', 'name_ne' => 'रोल्पा', 'is_active' => true,
        ]);
        $rolpaMun = LocalLevel::create([
            'district_id' => $rolpa->id, 'name_en' => 'Rolpa Municipality', 'name_ne' => 'रोल्पा नगरपालिका',
            'is_active' => true,
        ]);

        $member = Member::factory()->create();
        MembershipRequest::factory()->create([
            'user_id' => $member->user_id, 'submitted_at' => now(),
        ]);

        $service = app(AddressService::class);

        // Nepal permanent (structured — the exact shape that would resolve to NULL
        // under is_scalar() without the dual-write) + a UAE temporary.
        $service->save($member, Address::KIND_PERMANENT, [
            'country_code' => 'NP',
            'province_id' => $lumbini->id,
            'district_id' => $rolpa->id,
            'local_level_id' => $rolpaMun->id,
            'ward' => 7,
        ]);
        $service->save($member, Address::KIND_TEMPORARY, [
            'country_code' => 'AE',
            'administrative_area' => 'Dubai',
            'locality' => 'Al Barsha',
        ]);

        return $member->fresh();
    }

    public function test_the_dual_write_lands_in_the_two_custom_fields_the_slot_map_binds(): void
    {
        $member = $this->memberWithStructuredAddresses();
        $custom = $member->latestMembershipRequest->custom_field_values;

        $this->assertSame('Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal', $custom['permanent_address'] ?? null);
        $this->assertSame('Al Barsha, Dubai, United Arab Emirates', $custom['temporary_address'] ?? null);
    }

    public function test_rolpalis_id_card_still_prints_both_addresses_when_they_are_structured(): void
    {
        Storage::fake('private');

        $member = $this->memberWithStructuredAddresses();
        $template = $this->template();

        // The REAL pipeline: build the member payload, then createDraft resolves the
        // slot map (reading the dual-written custom fields) into payload_json.
        $issueService = app(IssueService::class);
        $base = $issueService->buildPayloadForRecipient('member', $member->id);
        $issue = $issueService->createDraft($template, $base, null, 'member', $member->id);

        // The slot map resolved the structured address to a scalar line.
        $this->assertStringContainsString('Rolpa Municipality', (string) ($issue->payload_json['permanent_address'] ?? ''));
        $this->assertStringContainsString('Dubai', (string) ($issue->payload_json['temporary_address'] ?? ''));

        // …and the REAL Renderer substitutes it into the card.
        $this->renderer()->render($template, $issue, $issue->payload_json);
        $front = $this->spy->svgs[0];

        $this->assertStringContainsString('Rolpa Municipality', $front, 'The permanent address must print on the card.');
        $this->assertStringNotContainsString('{{permanent_address}}', $front, 'Unsubstituted placeholder = blank card.');
        $this->assertStringNotContainsString('{{temporary_address}}', $front, 'Unsubstituted placeholder = blank card.');
    }

    /** The issue's stored payload is what the async render job replays — it must carry the scalar. */
    public function test_the_issued_payload_carries_the_flattened_scalar_not_a_structure(): void
    {
        $member = $this->memberWithStructuredAddresses();
        $template = $this->template();

        $issue = app(IssueService::class)->createDraft(
            $template,
            app(IssueService::class)->buildPayloadForRecipient('member', $member->id),
            null,
            'member',
            $member->id,
        );

        $issue = IdCardIssue::findOrFail($issue->id);

        $this->assertIsString($issue->payload_json['permanent_address']);
        $this->assertSame('Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal', $issue->payload_json['permanent_address']);
    }
}
