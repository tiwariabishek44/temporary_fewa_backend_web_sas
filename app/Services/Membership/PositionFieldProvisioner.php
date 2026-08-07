<?php

namespace App\Services\Membership;

use App\Models\MembershipType;
use App\Models\RegistrationField;
use App\Services\Registration\RegistrationFieldService;

/**
 * Idempotently ensures a tenant has a `position` (पद) custom registration field
 * and that it is attached to the tenant's membership types.
 *
 * Backs the ID-card `institutional-portrait-v2` slot-map binding
 * `custom:position` — IssueService::resolveCustomField() reads it from a
 * member's latest membership-request custom-field values (denormalized JSON,
 * then the normalized membership_request_field_values table), matched by
 * registration_fields.code.
 *
 * `position` (पद, the member's office/role in the org) is a GENUINE NEW field,
 * distinct from the pre-existing `profession` / पेशा (occupation) that the
 * form-lead importer mirrors. Idempotency key: registration_fields.code =
 * 'position'. Membership-type assignment is MERGED (never replaced) so a re-run
 * never strips types an admin attached in the interim — mirroring
 * FormSubmissionMembershipImporter::ensureRegistrationFields().
 *
 * Must run INSIDE the target tenant's DB context (the artisan command wraps this
 * in $tenant->run()); it reads/writes registration_fields + membership_types,
 * which live in the tenant DB.
 */
class PositionFieldProvisioner
{
    /**
     * The `position` field definition. registration_fields has no dedicated
     * "short text" vs "long text" split — a single-line role uses 'text'
     * (RegistrationField::FIELD_TYPES). label_en is NOT NULL at the DB level.
     */
    public const FIELD = [
        'code' => 'position',
        'field_type' => 'text',
        'label_en' => 'Position',
        'label_ne' => 'पद',
    ];

    public function __construct(
        private readonly RegistrationFieldService $fieldService = new RegistrationFieldService,
    ) {}

    /**
     * Ensure the `position` field exists and is attached to the given membership
     * types (defaults to ALL membership types in the tenant so the field is
     * broadly collectible at registration).
     *
     * @param  array<int, int>|null  $membershipTypeIds  explicit type ids, or null for all
     * @return array{field: RegistrationField, created: bool}
     */
    public function ensure(?array $membershipTypeIds = null): array
    {
        $def = self::FIELD;

        $field = RegistrationField::query()->firstOrCreate(
            ['code' => $def['code']],
            [
                'field_type' => $def['field_type'],
                'label_en' => $def['label_en'],
                'label_ne' => $def['label_ne'],
                'is_active' => true,
                'order_index' => (int) RegistrationField::query()->max('order_index') + 10,
            ]
        );

        $created = $field->wasRecentlyCreated;

        $typeIds = $membershipTypeIds
            ?? MembershipType::query()->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        // MERGE (do not replace): setForMembershipTypes overwrites
        // for_membership_type_ids, so union our ids with whatever is already
        // attached to keep re-runs non-destructive.
        $merged = array_values(array_unique(array_merge(
            array_map('intval', $field->for_membership_type_ids ?? []),
            array_map('intval', $typeIds),
        )));

        $this->fieldService->setForMembershipTypes($field, $merged);

        return ['field' => $field->refresh(), 'created' => $created];
    }
}
