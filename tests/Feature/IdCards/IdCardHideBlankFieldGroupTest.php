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
 * End-to-end regression for the generic "hide a field row when its value is
 * blank" mechanism (Renderer::stripBlankFieldGroups()), driven through the
 * REAL production pipeline — IssueService::createDraft() (which runs
 * applyFieldSlotMap()) -> Renderer::render() — not a Livewire fragment (see
 * CLAUDE.md's Livewire full-page testing note: this is a service-layer
 * concern, and Livewire::test() would prove nothing about the SVG output).
 *
 * Background: PR #301 stopped Rolpali Sewa Samaj's phone number from
 * PRINTING on their institutional-portrait-v2 card by removing the
 * `contact_no` entry from Rolpali's OWN id_card_templates.options_json
 * (RolpaliContactFieldRemoval). That fix left a known cosmetic residue: the
 * "सम्पर्क नं" (Contact No) LABEL is static SVG markup, not a token, so it kept
 * rendering with nothing after the colon. This test proves that residue is
 * now gone — the whole row (label + colon + value) is suppressed — while
 * simultaneously proving NCDA, which is ALSO live on this exact preset with
 * its OWN populated contact_no entry, is completely unaffected: its row still
 * shows both the label and the real phone number, unchanged.
 */
class IdCardHideBlankFieldGroupTest extends TestCase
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
    }

    private function renderer(): Renderer
    {
        return new Renderer($this->spy, app(FilesystemFactory::class));
    }

    private function baseTemplate(): IdCardTemplate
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
            'options_json' => [
                'fields' => TenantIdCard::defaultFieldSlotMap(),
            ],
        ]);
    }

    private function makeMember(string $name, string $phone): Member
    {
        $type = MembershipType::factory()->create();

        $user = User::factory()->create([
            'name' => $name,
            'phone' => $phone,
            'is_member' => true,
            'is_active' => true,
        ]);

        return Member::factory()
            ->for($user)
            ->for($type, 'membershipType')
            ->create([
                'is_active' => true,
                'is_public' => true,
                'suspended_at' => null,
            ]);
    }

    // ── Rolpali: contact_no entry removed from the slot map (blank token) ──

    public function test_rolpali_contact_no_row_is_fully_hidden_when_blank(): void
    {
        Storage::fake('private');

        $member = $this->makeMember('Naul Bahadur Gharti Magar', '9811222333');

        $template = $this->baseTemplate();

        // Exactly what production looks like after RolpaliContactFieldRemoval
        // ran against Rolpali's own template rows (PR #301) — contact_no is
        // stripped from the field-slot map entirely.
        $rolpali = new Tenant;
        $rolpali->id = RolpaliContactFieldRemoval::ROLPALI_TENANT;
        $rolpali->slug = RolpaliContactFieldRemoval::ROLPALI_TENANT;
        $removed = RolpaliContactFieldRemoval::removeForTenant($rolpali);
        $this->assertSame(1, $removed, 'sanity: the fixture must actually lack contact_no before we assert on it');
        $template = $template->fresh();

        $issue = app(IssueService::class)->createDraft(
            template: $template,
            payload: ['name' => $member->user->name],
            actor: null,
            recipientType: 'member',
            recipientId: $member->id,
        );

        $this->assertArrayNotHasKey('contact_no', $issue->payload_json);

        $this->renderer()->render($template, $issue, $issue->payload_json);
        $front = $this->spy->svgs[0];

        // The bug being fixed TODAY: the orphaned label must be gone too, not
        // just the value.
        $this->assertStringNotContainsString('सम्पर्क नं', $front, 'the Contact No label must be hidden, not just its value');
        $this->assertStringNotContainsString('9811222333', $front);
        $this->assertStringNotContainsString('{{contact_no}}', $front);
        // The SVG's row-6 group is keyed by the GENERIC field_slot_6 token
        // (App\Livewire\Superadmin\Tenants\TenantIdCard's field-slot picker
        // generalised all six configurable rows past the one-off contact_no
        // wiring) — IssueService::applyFieldSlotMap() positionally aliases the
        // remaining 5 labelled entries (position, permanent_address,
        // temporary_address, citizenship_no, joined_bs — contact_no was the
        // 6th and is now gone entirely) onto field_slot_1..5, leaving
        // field_slot_6 completely unset, so the group hides via the exact
        // same mechanism as any tenant who simply picks fewer than 6 fields.
        $this->assertStringNotContainsString('data-field="field_slot_6"', $front, 'the whole wrapping group must be removed, not left empty');
        // The row's unique y-coordinate (no other front.svg row reuses y="862")
        // proves the ENTIRE row — including its colon glyph — is gone, not just
        // the value text node.
        $this->assertStringNotContainsString('y="862"', $front, 'no leftover markup from the hidden row (e.g. a bare colon) may remain');

        // Every other field on the card still renders normally.
        $this->assertStringContainsString('Naul Bahadur Gharti Magar', $front);
    }

    // ── NCDA: contact_no entry IS present and populated — must be unaffected ──

    public function test_ncda_contact_no_row_still_shows_label_and_value_when_populated(): void
    {
        Storage::fake('private');

        $member = $this->makeMember('Ang Dorje Sherpa', '9800099999');

        // NCDA carries the SAME preset with the SAME default contact_no entry
        // (column:phone) — confirmed live in production per PR #301's
        // investigation. No RolpaliContactFieldRemoval call here: this template
        // keeps the full, untouched defaultFieldSlotMap().
        $template = $this->baseTemplate();

        $issue = app(IssueService::class)->createDraft(
            template: $template,
            payload: ['name' => $member->user->name],
            actor: null,
            recipientType: 'member',
            recipientId: $member->id,
        );

        $this->assertArrayHasKey('contact_no', $issue->payload_json);
        $this->assertSame('9800099999', $issue->payload_json['contact_no']);

        $this->renderer()->render($template, $issue, $issue->payload_json);
        $front = $this->spy->svgs[0];

        // NCDA's row renders EXACTLY as before this fix: label AND value both present.
        $this->assertStringContainsString('सम्पर्क नं', $front, 'NCDA must keep its Contact No label — this is the critical regression to avoid');
        $this->assertStringContainsString('9800099999', $front, 'NCDA must keep printing its real phone number');
        $this->assertStringContainsString('data-field="field_slot_6"', $front, 'the wrapping group markup is harmless and passes through untouched when populated');
        $this->assertStringNotContainsString('{{contact_no}}', $front);
    }

    // ── Generic proof, using the real template's OWN field-slot map (no wider
    //    SVG refactor needed): another slot-map field with a real value must
    //    render normally alongside the hidden contact_no row in the SAME card.

    public function test_another_populated_field_renders_normally_next_to_the_hidden_contact_no_row(): void
    {
        Storage::fake('private');

        $member = $this->makeMember('Sita Kumari Thapa', '9812345678');

        $template = $this->baseTemplate();

        $rolpali = new Tenant;
        $rolpali->id = RolpaliContactFieldRemoval::ROLPALI_TENANT;
        $rolpali->slug = RolpaliContactFieldRemoval::ROLPALI_TENANT;
        RolpaliContactFieldRemoval::removeForTenant($rolpali);
        $template = $template->fresh();

        // 'joined_bs' resolves from `column:member.created_at|bs` — a real value
        // requires no registration custom-field fixture, so it is a real,
        // non-blank sibling field on the SAME card with zero extra setup. It is
        // NOT wrapped in a data-field group and has nothing to do with
        // contact_no/phone — applyFieldSlotMap() always resolves it from the
        // member regardless of what's passed in $payload here.
        $issue = app(IssueService::class)->createDraft(
            template: $template,
            payload: ['name' => $member->user->name],
            actor: null,
            recipientType: 'member',
            recipientId: $member->id,
        );

        $this->assertNotSame('', $issue->payload_json['joined_bs'] ?? '', 'sanity: joined_bs must resolve to a real value for this proof to mean anything');

        $this->renderer()->render($template, $issue, $issue->payload_json);
        $front = $this->spy->svgs[0];

        // contact_no row still hidden (Rolpali-shaped template)...
        $this->assertStringNotContainsString('सम्पर्क नं', $front);
        // ...while an unwrapped sibling row with a real value renders completely
        // normally, proving the hide-if-blank mechanism only ever touches rows
        // that explicitly opt in via data-field.
        $this->assertStringContainsString('सदस्यता मिति', $front); // "joined_bs" label, untouched
        $this->assertStringContainsString((string) $issue->payload_json['joined_bs'], $front);
    }
}
