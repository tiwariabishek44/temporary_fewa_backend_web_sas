<?php

namespace App\Http\Requests\Api\V1\NcdaBusinessDirectory;

use App\Http\Requests\Api\BaseApiRequest;
use App\Models\NcdaBusinessListingFieldDefinition;
use Illuminate\Http\UploadedFile;

/**
 * Submit / resubmit / update a member's own NCDA business listing (fork of
 * StoreMyBusinessListingRequest).
 *
 * The Livewire form lives at [Form.php](app/Livewire/User/NcdaBusinessListing/Form.php).
 *
 * API contract specifics:
 *  - Location (`province_id`/`district_id`/`local_level_id`) is REQUIRED on
 *    create (POST) as of 2026-07-14. The structured cascade IS the business
 *    address now — the free-text `address_line` field it replaced has been
 *    retired (see SeedDefaultFieldDefinitions + the
 *    2026_07_14_120000_drop_business_directory_address_and_details_fields
 *    tenant migration). A GPS-only listing is no longer a valid submission:
 *    coordinates pin a map marker, they do not tell a member which
 *    municipality a business is in, and every directory filter keys off the
 *    cascade. GPS remains optional and additive.
 *  - Banner and profile images are first-class listing fields, REQUIRED on
 *    create (POST). On update (PATCH) every field becomes optional
 *    (`sometimes`/`nullable`) so partial updates work and omitted images keep
 *    their existing value (the service preserves images on null).
 *
 * BACK-COMPAT WINDOW (shipped NCDA app):
 *  - PATCH never *newly* requires the location cascade. Sending a location key
 *    means it must be valid and non-empty (`sometimes` + `filled`), but a
 *    partial edit from an already-installed app that omits location keeps the
 *    stored value instead of 422-ing. Only NEW listings are forced complete.
 *  - Legacy top-level keys (`address`, `address_line`, `details`, `details_en`)
 *    are ACCEPTED AND IGNORED: they are absent from rules(), so Laravel drops
 *    them and `listingAttributes()` never sees them. They do not 422.
 *  - `fields.*.field_definition_id` is deliberately NOT validated with
 *    `exists:` any more. An app instance that fetched the field catalog before
 *    the two retired definitions were deleted would otherwise have every
 *    submission rejected wholesale by a stale id. Unknown ids are dropped in
 *    fieldInputs() below and again in ListingService::upsertFieldValues();
 *    they can never write a row (the FK would reject them anyway). Restore the
 *    `exists:` rule once the retired-field release has propagated.
 */
class StoreMyNcdaBusinessListingRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isPatch = $this->isMethod('patch');
        $optional = $isPatch ? ['sometimes'] : [];

        $rules = [
            'business_name' => [...$optional, $isPatch ? 'filled' : 'required', 'string', 'max:160'],
            'phone_primary' => [...$optional, $isPatch ? 'filled' : 'required', 'string', 'max:32'],
            'category_id' => [...$optional, $isPatch ? 'filled' : 'required', 'integer', 'exists:ncda_business_categories,id'],
        ];

        // Structured location is the business address. All three levels are
        // REQUIRED on create; on update they are `sometimes` + `filled` — a
        // partial PATCH from an already-installed app may omit them (keeping
        // the stored value), but may never blank them out. See the back-compat
        // note in the class docblock.
        $locationRule = $isPatch ? ['sometimes', 'filled'] : ['required'];
        $rules['province_id'] = [...$locationRule, 'integer', 'exists:provinces,id'];
        $rules['district_id'] = [...$locationRule, 'integer', 'exists:districts,id'];
        $rules['local_level_id'] = [...$locationRule, 'integer', 'exists:local_levels,id'];

        // GPS is always accepted by the API so the mobile contract
        // (top-level gps_lat / gps_lng) persists regardless of the
        // `ncda_business_directory.gps_enabled` tenant flag. That flag legitimately
        // controls whether the admin Livewire form *renders* the GPS picker;
        // gating storage on it caused 200-but-silently-dropped writes.
        $rules['gps_lat'] = ['nullable', 'numeric', 'between:-90,90'];
        $rules['gps_lng'] = ['nullable', 'numeric', 'between:-180,180'];

        // Fixed banner/profile images are first-class listing fields (not
        // dynamic EAV fields). REQUIRED on create (POST) — a new listing must
        // carry both a banner and a profile/logo image. On update (PATCH) they
        // are optional: omitting an image keeps the existing one (the service
        // preserves images on null), so a text-only edit never wipes them.
        $imageRequired = $isPatch ? 'nullable' : 'required';
        $rules['banner_image'] = [$imageRequired, 'file', 'image', 'max:5120'];
        $rules['profile_image'] = [$imageRequired, 'file', 'image', 'max:5120'];

        // No `exists:` on field_definition_id — see the back-compat note in the
        // class docblock. A stale id from a pre-retirement catalog is dropped,
        // not 422'd.
        $rules['fields'] = ['nullable', 'array'];
        $rules['fields.*.field_definition_id'] = ['required_with:fields', 'integer'];
        $rules['fields.*.value_text'] = ['nullable', 'string', 'max:5000'];
        $rules['fields.*.value_number'] = ['nullable', 'numeric'];
        $rules['fields.*.value_image'] = ['nullable', 'file', 'image', 'max:5120'];

        return $rules;
    }

    /**
     * Fixed banner/profile uploads, pulled from the request rather than
     * `validated()` (FormRequest::validated() strips UploadedFile instances).
     * Keys are always present; values are null when no file was sent so the
     * service can distinguish "replace" from "keep existing".
     *
     * @return array{banner_image: ?UploadedFile, profile_image: ?UploadedFile}
     */
    public function fixedImageInputs(): array
    {
        return [
            'banner_image' => $this->file('banner_image'),
            'profile_image' => $this->file('profile_image'),
        ];
    }

    /**
     * Collapse the validated `fields` array into the FieldInput shape the
     * ListingService::submit/update/resubmit signature expects.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fieldInputs(): array
    {
        $rows = (array) ($this->validated()['fields'] ?? []);
        $definitions = NcdaBusinessListingFieldDefinition::resolveAll()->keyBy('id');
        $inputs = [];

        foreach ($rows as $index => $row) {
            $defId = (int) ($row['field_definition_id'] ?? 0);
            $def = $definitions->get($defId);
            if ($def === null) {
                continue;
            }

            $entry = ['field_definition_id' => $defId];

            switch ($def->type) {
                case NcdaBusinessListingFieldDefinition::TYPE_NUMBER:
                    $entry['value_number'] = $row['value_number'] ?? null;
                    break;
                case NcdaBusinessListingFieldDefinition::TYPE_IMAGE:
                    // FormRequest::validated() strips UploadedFile; pull from request.
                    $entry['value_image'] = $this->file("fields.{$index}.value_image");
                    break;
                default:
                    $entry['value_text'] = $row['value_text'] ?? null;
                    break;
            }

            $inputs[] = $entry;
        }

        return $inputs;
    }

    /**
     * @return array<string, mixed>
     */
    public function listingAttributes(): array
    {
        $validated = $this->validated();

        return array_intersect_key($validated, array_flip([
            'business_name',
            'category_id',
            'phone_primary',
            'province_id',
            'district_id',
            'local_level_id',
            'gps_lat',
            'gps_lng',
        ]));
    }
}
