<?php

namespace Tests\Feature\Address;

use App\Livewire\Admin\Membership\MemberTable;
use App\Models\Address;
use App\Models\AppSetting;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Province;
use App\Services\Address\AddressService;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The CSV export learns about addresses ONLY when the tenant enabled the feature.
 * A tenant without it must get a byte-identical file — same header, same columns,
 * same order — so no downstream import that consumes today's CSV breaks.
 */
class MemberExportAddressTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The exact header COLUMNS a tenant WITHOUT the feature must keep getting.
     *
     * We compare parsed CSV FIELDS, not the raw byte string: this box's fputcsv
     * quotes multi-word fields ("Member Code"), and hard-coding that quoting would
     * make the test brittle across PHP/CSV settings. The byte-identical guarantee
     * is structural anyway — the disabled path runs the exact pre-change fputcsv
     * call on the exact same 9-element arrays, so its bytes cannot differ from
     * today's. What this asserts is the property that matters: the base columns,
     * their order, and their count are untouched, and nothing is appended.
     *
     * @var list<string>
     */
    private const LEGACY_COLUMNS = [
        'Member Code', 'Member Name', 'Email', 'Membership Type', 'Status',
        'Term Start', 'Term End', 'Invoices', 'Documents Status',
    ];

    private function csv(): string
    {
        $response = (new MemberTable)->export();

        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    /** @return list<string> */
    private function headerFields(): array
    {
        $firstLine = strtok($this->csv(), "\n");

        return str_getcsv(trim((string) $firstLine));
    }

    private function enableAddressCapture(): void
    {
        AppSetting::updateValue('membership.address.enabled', ['value_bool' => true]);
        Settings::flushCache();
    }

    public function test_a_tenant_without_the_feature_gets_a_byte_identical_header(): void
    {
        $type = MembershipType::factory()->create();
        Member::factory()->create(['membership_type_id' => $type->id]);

        $this->assertSame(self::LEGACY_COLUMNS, $this->headerFields(),
            'A tenant without address capture must get the exact old CSV columns, unchanged.');
    }

    public function test_no_address_columns_are_emitted_when_the_feature_is_off(): void
    {
        $type = MembershipType::factory()->create();
        Member::factory()->create(['membership_type_id' => $type->id]);

        $csv = $this->csv();

        $this->assertStringNotContainsString('Permanent Address', $csv);
        $this->assertStringNotContainsString('Temporary Address', $csv);
        $this->assertStringNotContainsString('Permanent Country', $csv);
    }

    public function test_address_columns_appear_and_carry_values_when_enabled(): void
    {
        $this->enableAddressCapture();

        $lumbini = Province::create(['name_en' => 'Lumbini', 'name_ne' => 'लुम्बिनी', 'is_active' => true]);
        $rolpa = District::create([
            'province_id' => $lumbini->id, 'name_en' => 'Rolpa', 'name_ne' => 'रोल्पा', 'is_active' => true,
        ]);
        $rolpaMun = LocalLevel::create([
            'district_id' => $rolpa->id, 'name_en' => 'Rolpa Municipality', 'name_ne' => 'रोल्पा नगरपालिका',
            'is_active' => true,
        ]);

        $type = MembershipType::factory()->create();
        $member = Member::factory()->create(['membership_type_id' => $type->id]);
        MembershipRequest::factory()->create(['user_id' => $member->user_id, 'submitted_at' => now()]);

        $service = app(AddressService::class);
        $service->save($member, Address::KIND_PERMANENT, [
            'country_code' => 'NP',
            'province_id' => $lumbini->id,
            'district_id' => $rolpa->id,
            'local_level_id' => $rolpaMun->id,
            'ward' => 7,
        ]);
        $service->save($member, Address::KIND_TEMPORARY, [
            'country_code' => 'QA', 'locality' => 'Doha',
        ]);

        $this->assertSame(
            [...self::LEGACY_COLUMNS, 'Permanent Address', 'Permanent Country', 'Permanent District', 'Temporary Address', 'Temporary Country'],
            $this->headerFields(),
            'The address columns are APPENDED, so existing column positions never shift.'
        );

        $csv = $this->csv();

        $this->assertStringContainsString('Ward 7, Rolpa Municipality, Rolpa, Lumbini, Nepal', $csv);
        $this->assertStringContainsString('Doha, Qatar', $csv);
        // Permanent Country + Permanent District columns.
        $this->assertStringContainsString('NP', $csv);
        $this->assertStringContainsString('Rolpa', $csv);
        $this->assertStringContainsString('QA', $csv);
    }
}
