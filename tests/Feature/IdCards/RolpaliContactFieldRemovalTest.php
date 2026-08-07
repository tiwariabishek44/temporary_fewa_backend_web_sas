<?php

namespace Tests\Feature\IdCards;

use App\Models\IdCardTemplate;
use App\Models\Tenant;
use App\Support\IdCards\RolpaliContactFieldRemoval;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Proves the Rolpali-only phone-field removal fix:
 *   - fires ONLY for the Rolpali tenant (id or slug match), matching the
 *     App\Support\Home\GuestCtaDefault::isRolpali() precedent this mirrors;
 *   - strips ONLY the `contact_no` slot-map entry, leaving every other field
 *     (position, addresses, citizenship, join date, estd, reg numbers) intact
 *     and in order;
 *   - leaves non-institutional-portrait-v2 templates (e.g. Rolpali's own
 *     vertical-standard templates) completely untouched;
 *   - is idempotent, and reversible via restoreForTenant() (the migration's
 *     down()).
 *
 * institutional-portrait-v2 is ALSO live for NCDA with the identical
 * contact_no entry (confirmed against a read-only production DB check on
 * 2026-07-15), which is exactly why this fix is tenant-identity gated rather
 * than a change to the shared SVG layout or the shared
 * TenantIdCard::defaultFieldSlotMap() code default.
 */
class RolpaliContactFieldRemovalTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(string $id, ?string $slug = null): Tenant
    {
        $tenant = new Tenant;
        $tenant->id = $id;
        $tenant->slug = $slug ?? $id;

        return $tenant;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function fullFieldMap(): array
    {
        return [
            ['token' => 'position', 'source' => 'custom:position', 'label_ne' => 'पद'],
            ['token' => 'permanent_address', 'source' => 'custom:permanent_address', 'label_ne' => 'स्था.ठेगाना'],
            ['token' => 'temporary_address', 'source' => 'custom:temporary_address', 'label_ne' => 'अ.ठेगाना'],
            ['token' => 'citizenship_no', 'source' => 'custom:citizenship_number', 'label_ne' => 'ना.प्र.नं'],
            ['token' => 'joined_bs', 'source' => 'column:member.created_at|bs', 'label_ne' => 'सदस्यता मिति'],
            ['token' => 'contact_no', 'source' => 'column:phone', 'label_ne' => 'सम्पर्क नं'],
            ['token' => 'estd', 'source' => 'text:२०७५'],
            ['token' => 'reg_no_primary', 'source' => 'text:३२१/०७४/०७५'],
            ['token' => 'reg_no_secondary', 'source' => 'text:५८०९२'],
        ];
    }

    private function makeTemplate(string $presetKey, array $fields, bool $isDefault = false): IdCardTemplate
    {
        return IdCardTemplate::factory()->create([
            'preset_key' => $presetKey,
            'layout_key' => $presetKey === RolpaliContactFieldRemoval::PRESET_KEY ? $presetKey : 'horizontal-photo-left',
            'is_default' => $isDefault,
            'options_json' => ['fields' => $fields],
        ]);
    }

    // ── identity gate ────────────────────────────────────────────────────────

    public function test_is_rolpali_matches_id_or_slug_only(): void
    {
        $this->assertTrue(RolpaliContactFieldRemoval::isRolpali($this->tenant('rolpali-sewa')));
        $this->assertTrue(RolpaliContactFieldRemoval::isRolpali($this->tenant('some-id', 'rolpali-sewa')));
        $this->assertTrue(RolpaliContactFieldRemoval::isRolpali($this->tenant('rolpali-sewa', 'other')));

        $this->assertFalse(RolpaliContactFieldRemoval::isRolpali($this->tenant('ncda')));
        $this->assertFalse(RolpaliContactFieldRemoval::isRolpali($this->tenant('rolpali')));
        $this->assertFalse(RolpaliContactFieldRemoval::isRolpali(null));
    }

    // ── removeForTenant() ────────────────────────────────────────────────────

    public function test_it_removes_contact_no_for_rolpali_and_preserves_every_other_field_in_order(): void
    {
        $template = $this->makeTemplate(RolpaliContactFieldRemoval::PRESET_KEY, $this->fullFieldMap(), isDefault: true);

        $changed = RolpaliContactFieldRemoval::removeForTenant($this->tenant('rolpali-sewa'));

        $this->assertSame(1, $changed);

        $fields = $template->fresh()->options_json['fields'];
        $tokens = array_column($fields, 'token');

        $this->assertNotContains('contact_no', $tokens);
        $this->assertSame(
            ['position', 'permanent_address', 'temporary_address', 'citizenship_no', 'joined_bs', 'estd', 'reg_no_primary', 'reg_no_secondary'],
            $tokens,
            'every other slot-map entry must survive untouched and in order'
        );

        // The surviving entries are byte-identical to the originals (not just
        // present by token) — proves this only ever filters the array, never
        // rewrites neighbouring entries.
        $original = $this->fullFieldMap();
        foreach ($fields as $field) {
            $match = collect($original)->firstWhere('token', $field['token']);
            $this->assertSame($match, $field);
        }
    }

    public function test_it_no_ops_for_a_non_rolpali_tenant_and_leaves_data_untouched(): void
    {
        $template = $this->makeTemplate(RolpaliContactFieldRemoval::PRESET_KEY, $this->fullFieldMap());

        $changed = RolpaliContactFieldRemoval::removeForTenant($this->tenant('ncda'));

        $this->assertSame(0, $changed);
        $this->assertContains('contact_no', array_column($template->fresh()->options_json['fields'], 'token'));
    }

    public function test_it_no_ops_for_a_null_tenant(): void
    {
        $template = $this->makeTemplate(RolpaliContactFieldRemoval::PRESET_KEY, $this->fullFieldMap());

        $this->assertSame(0, RolpaliContactFieldRemoval::removeForTenant(null));
        $this->assertContains('contact_no', array_column($template->fresh()->options_json['fields'], 'token'));
    }

    public function test_it_leaves_non_matching_preset_templates_untouched(): void
    {
        // Rolpali's own vertical-standard cards (no field-slot map at all)
        // must never be touched by this fix — only institutional-portrait-v2.
        $template = $this->makeTemplate('vertical-standard', []);
        $template->update(['options_json' => null]);

        RolpaliContactFieldRemoval::removeForTenant($this->tenant('rolpali-sewa'));

        $this->assertNull($template->fresh()->options_json);
    }

    public function test_it_is_idempotent_for_rolpali(): void
    {
        $template = $this->makeTemplate(RolpaliContactFieldRemoval::PRESET_KEY, $this->fullFieldMap());

        $this->assertSame(1, RolpaliContactFieldRemoval::removeForTenant($this->tenant('rolpali-sewa')));
        // Second run: nothing left to remove.
        $this->assertSame(0, RolpaliContactFieldRemoval::removeForTenant($this->tenant('rolpali-sewa')));

        $this->assertNotContains('contact_no', array_column($template->fresh()->options_json['fields'], 'token'));
    }

    public function test_it_no_ops_when_the_template_has_no_fields_array(): void
    {
        $template = $this->makeTemplate(RolpaliContactFieldRemoval::PRESET_KEY, []);
        $template->update(['options_json' => ['tagline' => 'Some tagline, no fields key']]);

        $changed = RolpaliContactFieldRemoval::removeForTenant($this->tenant('rolpali-sewa'));

        $this->assertSame(0, $changed);
        $this->assertSame('Some tagline, no fields key', $template->fresh()->options_json['tagline']);
    }

    // ── restoreForTenant() — the migration's down() ─────────────────────────

    public function test_restore_reverses_the_removal_for_rolpali(): void
    {
        $template = $this->makeTemplate(RolpaliContactFieldRemoval::PRESET_KEY, $this->fullFieldMap());

        RolpaliContactFieldRemoval::removeForTenant($this->tenant('rolpali-sewa'));
        $this->assertNotContains('contact_no', array_column($template->fresh()->options_json['fields'], 'token'));

        $changed = RolpaliContactFieldRemoval::restoreForTenant($this->tenant('rolpali-sewa'));

        $this->assertSame(1, $changed);
        $fields = $template->fresh()->options_json['fields'];
        $this->assertContains('contact_no', array_column($fields, 'token'));
        $this->assertSame(
            RolpaliContactFieldRemoval::DEFAULT_ENTRY,
            collect($fields)->firstWhere('token', 'contact_no')
        );
    }

    public function test_restore_no_ops_when_contact_no_already_present(): void
    {
        $template = $this->makeTemplate(RolpaliContactFieldRemoval::PRESET_KEY, $this->fullFieldMap());

        $changed = RolpaliContactFieldRemoval::restoreForTenant($this->tenant('rolpali-sewa'));

        $this->assertSame(0, $changed);
        $this->assertCount(9, $template->fresh()->options_json['fields']);
    }

    public function test_restore_no_ops_for_a_non_rolpali_tenant(): void
    {
        $template = $this->makeTemplate(RolpaliContactFieldRemoval::PRESET_KEY, []);
        $template->update(['options_json' => ['fields' => []]]);

        $changed = RolpaliContactFieldRemoval::restoreForTenant($this->tenant('ncda'));

        $this->assertSame(0, $changed);
        $this->assertSame([], $template->fresh()->options_json['fields']);
    }
}
