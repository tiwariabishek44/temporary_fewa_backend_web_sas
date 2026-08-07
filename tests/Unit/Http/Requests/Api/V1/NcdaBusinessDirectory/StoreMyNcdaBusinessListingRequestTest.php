<?php

namespace Tests\Unit\Http\Requests\Api\V1\NcdaBusinessDirectory;

use App\Http\Requests\Api\V1\NcdaBusinessDirectory\StoreMyNcdaBusinessListingRequest;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * Unit coverage for the API contract on the member "my NCDA business
 * listing" submit/update request (fork of StoreMyBusinessListingRequestTest):
 *  - location (province/district/local_level) is REQUIRED on create (POST) —
 *    since 2026-07-14 the structured cascade IS the business address (the
 *    free-text `address_line` field it replaced was retired); on update
 *    (PATCH) it is `sometimes` + `filled` (an already-installed app may omit
 *    it to keep the stored value, but may never blank it out). See the
 *    back-compat note on StoreMyNcdaBusinessListingRequest;
 *  - banner_image + profile_image are REQUIRED on create (POST) and
 *    optional/nullable on update (PATCH) so a text-only edit preserves them;
 *  - the custom-fields shape stays `fields:[{field_definition_id, ...}]`.
 *
 * Exercised at the rules() level (no DB/tenant context needed) because the
 * tenant API routes are module-gated and 404 in the local test harness.
 */
class StoreMyNcdaBusinessListingRequestTest extends TestCase
{
    private function rulesFor(string $method): array
    {
        $request = StoreMyNcdaBusinessListingRequest::createFrom(
            Request::create('/api/v1/me/directory-listing', $method)
        );

        return $request->rules();
    }

    public function test_location_is_required_on_create(): void
    {
        $rules = $this->rulesFor('POST');

        foreach (['province_id', 'district_id', 'local_level_id'] as $field) {
            $this->assertContains('required', $rules[$field], "$field must be required on create");
            $this->assertNotContains('nullable', $rules[$field], "$field must not be nullable on create");
        }
    }

    public function test_location_is_sometimes_filled_on_update(): void
    {
        $rules = $this->rulesFor('PATCH');

        foreach (['province_id', 'district_id', 'local_level_id'] as $field) {
            $this->assertContains('sometimes', $rules[$field], "$field must be sometimes on update");
            $this->assertContains('filled', $rules[$field], "$field must be filled (non-blank) on update when present");
            $this->assertNotContains('required', $rules[$field], "$field must not be unconditionally required on update");
        }
    }

    public function test_images_required_on_create(): void
    {
        $rules = $this->rulesFor('POST');

        foreach (['banner_image', 'profile_image'] as $field) {
            $this->assertContains('required', $rules[$field], "$field must be required on create");
            $this->assertContains('image', $rules[$field]);
            $this->assertContains('max:5120', $rules[$field]);
        }
    }

    public function test_images_optional_on_update(): void
    {
        $rules = $this->rulesFor('PATCH');

        foreach (['banner_image', 'profile_image'] as $field) {
            $this->assertContains('nullable', $rules[$field], "$field must be optional on update");
            $this->assertNotContains('required', $rules[$field], "$field must not be required on update");
            $this->assertContains('image', $rules[$field]);
        }
    }

    public function test_custom_fields_shape_unchanged(): void
    {
        $rules = $this->rulesFor('POST');

        // Frozen contract: custom fields stay {field_definition_id, value_*}
        // and are NOT renamed to field_values.
        $this->assertArrayHasKey('fields', $rules);
        $this->assertArrayHasKey('fields.*.field_definition_id', $rules);
        $this->assertArrayHasKey('fields.*.value_text', $rules);
        $this->assertArrayHasKey('fields.*.value_number', $rules);
        $this->assertArrayHasKey('fields.*.value_image', $rules);
        $this->assertArrayNotHasKey('field_values', $rules);
    }

    public function test_core_fields_required_on_create_optional_on_update(): void
    {
        $create = $this->rulesFor('POST');
        $update = $this->rulesFor('PATCH');

        foreach (['business_name', 'phone_primary', 'category_id'] as $field) {
            $this->assertContains('required', $create[$field], "$field required on create");
            $this->assertContains('sometimes', $update[$field], "$field is sometimes on update");
            $this->assertNotContains('required', $update[$field]);
        }
    }
}
