<?php

namespace Tests\Unit\Membership;

use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Services\Membership\PositionFieldProvisioner;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Idempotent provisioning of the `position` (पद) ID-card custom field. Runs
 * inside the tenant test context via RefreshTwoDatabases (same pattern as
 * FormSubmissionMembershipImporterTest) so registration_fields + membership_types
 * resolve against the migrated tenant schema.
 */
class PositionFieldProvisionerTest extends TestCase
{
    use RefreshDatabase;

    private function makeType(string $nameEn, string $code): MembershipType
    {
        return MembershipType::query()->create([
            'code_numeric' => $code,
            'name_en' => $nameEn,
            'name_ne' => $nameEn,
            'is_lifetime' => false,
            'payment_mode' => 'paid',
            'default_renewal_charge' => 500,
            'period_months' => 12,
            'is_active' => true,
            'order_index' => 10,
        ]);
    }

    public function test_creates_position_field_and_attaches_to_all_types(): void
    {
        $a = $this->makeType('General', '11');
        $b = $this->makeType('Lifetime', '12');

        $result = app(PositionFieldProvisioner::class)->ensure();

        $this->assertTrue($result['created']);

        $field = RegistrationField::query()->where('code', 'position')->firstOrFail();
        $this->assertSame('text', $field->field_type);
        $this->assertSame('Position', $field->label_en);
        $this->assertSame('पद', $field->label_ne);
        $this->assertTrue($field->is_active);

        // ensure() with no args attaches to ALL membership types. Beyond the two
        // we created, the tenant schema pre-seeds a `Default` (`_DF_`) type
        // (migration 2026_04_21_100000_add_membership_simplification_settings) —
        // so assert the field covers EVERY type id (preserving the "all types"
        // intent) and that both of ours are included.
        $attached = array_map('intval', $field->for_membership_type_ids ?? []);
        $allTypeIds = MembershipType::query()->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $this->assertEqualsCanonicalizing($allTypeIds, $attached, 'must attach to every membership type');
        $this->assertContains($a->id, $attached);
        $this->assertContains($b->id, $attached);
    }

    public function test_is_idempotent_and_merges_membership_types(): void
    {
        $a = $this->makeType('General', '11');
        app(PositionFieldProvisioner::class)->ensure([$a->id]);

        // A second type is added + the provisioner re-run with only that type;
        // the assignment must be MERGED, not replaced.
        $b = $this->makeType('Lifetime', '12');
        $second = app(PositionFieldProvisioner::class)->ensure([$b->id]);

        $this->assertFalse($second['created']);
        $this->assertSame(1, RegistrationField::query()->where('code', 'position')->count());

        $field = RegistrationField::query()->where('code', 'position')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$a->id, $b->id],
            array_map('intval', $field->for_membership_type_ids ?? []),
        );
    }

    public function test_position_is_a_new_field_separate_from_profession(): void
    {
        $this->makeType('General', '11');

        RegistrationField::query()->create([
            'code' => 'profession',
            'field_type' => 'text',
            'label_en' => 'Profession',
            'label_ne' => 'पेशा',
            'is_active' => true,
            'order_index' => 5,
        ]);

        app(PositionFieldProvisioner::class)->ensure();

        $this->assertSame(1, RegistrationField::query()->where('code', 'profession')->count());
        $this->assertSame(1, RegistrationField::query()->where('code', 'position')->count());
        $this->assertNotSame(
            RegistrationField::query()->where('code', 'profession')->value('id'),
            RegistrationField::query()->where('code', 'position')->value('id'),
        );
    }
}
