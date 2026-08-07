<?php

namespace App\Support\Membership;

use App\Models\RegistrationField;
use App\Services\Membership\FormMembershipRouter;
use App\Services\Registration\RegistrationFieldService;
use Illuminate\Support\Str;

/**
 * ADMIN-TIME provisioning of the registration fields a form's membership routing
 * needs. Called ONLY from the admin config action (FormsTable::saveMembershipConfig),
 * never from the anonymous public submit path — public input must never mutate the
 * registration schema (that was a security finding). Idempotent by field `code`;
 * type assignment is MERGED (never stripped) so re-saving config is safe.
 *
 * It ensures:
 *   - the maps_to=profile_photo FILE field (so onboarding/ProfilePhotoCopier can
 *     copy the applicant photo onto the member), when a photo target is mapped;
 *   - a text/date field per NON-reserved custom target (date_of_birth, gender, …),
 *     so those answers surface as normalized member roster / ID-card values.
 *
 * Identity targets (full_name/email/phone) and payment_slip need no registration
 * field — they live on the User / MembershipRequest directly.
 */
class MembershipFieldMapProvisioner
{
    /** The stable code of the maps_to=profile_photo file field this provisions. */
    public const PHOTO_FIELD_CODE = 'profile_photo';

    /**
     * Registration-field type inference for the non-reserved (custom) targets.
     * Anything not listed becomes a plain text field.
     *
     * @var array<string, string>
     */
    private const CUSTOM_FIELD_TYPES = [
        'date_of_birth' => RegistrationField::TYPE_DATE,
    ];

    public function __construct(
        private readonly RegistrationFieldService $fieldService = new RegistrationFieldService,
    ) {}

    /**
     * @param  array<string, string>  $fieldMap  form_field_key => member_target
     */
    public function provision(int $membershipTypeId, array $fieldMap): void
    {
        $targets = array_values(array_unique(array_filter(
            $fieldMap,
            static fn ($t): bool => is_string($t) && $t !== '',
        )));

        foreach ($targets as $target) {
            if ($target === FormMembershipRouter::TARGET_PROFILE_PHOTO) {
                $this->ensurePhotoField($membershipTypeId);

                continue;
            }

            // Identity + slip targets need no registration field.
            if (in_array($target, [
                FormMembershipRouter::TARGET_FULL_NAME,
                FormMembershipRouter::TARGET_EMAIL,
                FormMembershipRouter::TARGET_PHONE,
                FormMembershipRouter::TARGET_PAYMENT_SLIP,
            ], true)) {
                continue;
            }

            $this->ensureCustomField($target, $membershipTypeId);
        }
    }

    private function ensurePhotoField(int $membershipTypeId): RegistrationField
    {
        $field = RegistrationField::query()->firstOrCreate(
            ['code' => self::PHOTO_FIELD_CODE],
            [
                'field_type' => RegistrationField::TYPE_FILE,
                'label_en' => 'Photo',
                'label_ne' => 'फोटो',
                'options' => ['maps_to' => 'profile_photo'],
                'is_active' => true,
                'order_index' => (int) RegistrationField::query()->max('order_index') + 10,
            ]
        );

        if (($field->options['maps_to'] ?? null) !== 'profile_photo') {
            $options = $field->options ?? [];
            $options['maps_to'] = 'profile_photo';
            $field->forceFill(['options' => $options])->save();
        }

        $this->attachType($field, $membershipTypeId);

        return $field;
    }

    private function ensureCustomField(string $code, int $membershipTypeId): RegistrationField
    {
        $field = RegistrationField::query()->firstOrCreate(
            ['code' => $code],
            [
                'field_type' => self::CUSTOM_FIELD_TYPES[$code] ?? RegistrationField::TYPE_TEXT,
                'label_en' => Str::headline($code),
                'is_active' => true,
                'order_index' => (int) RegistrationField::query()->max('order_index') + 10,
            ]
        );

        $this->attachType($field, $membershipTypeId);

        return $field;
    }

    private function attachType(RegistrationField $field, int $membershipTypeId): void
    {
        $current = array_map('intval', $field->for_membership_type_ids ?? []);
        $merged = array_values(array_unique(array_merge($current, [$membershipTypeId])));

        if ($merged !== $current) {
            $this->fieldService->setForMembershipTypes($field, $merged);
        }
    }
}
