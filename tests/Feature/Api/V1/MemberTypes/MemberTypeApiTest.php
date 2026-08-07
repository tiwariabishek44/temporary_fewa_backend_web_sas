<?php

namespace Tests\Feature\Api\V1\MemberTypes;

use App\Models\DocumentType;
use App\Models\MembershipType;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use App\Models\RegistrationField;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberTypeApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    private function curatedSchema(): array
    {
        return [
            [
                'slug' => 'full_name',
                'label_en' => 'Full Name',
                'label_ne' => 'पूरा नाम',
                'type' => 'text',
                'required' => true,
                'public_visible' => true,
                'order' => 0,
                'options' => null,
            ],
            [
                'slug' => 'secret_note',
                'label_en' => 'Secret Note',
                'label_ne' => 'गोप्य टिप्पणी',
                'type' => 'text',
                'required' => false,
                'public_visible' => false,
                'order' => 1,
                'options' => null,
            ],
        ];
    }

    // ------------------------------------------------------------------
    // GET /api/v1/member-types
    // ------------------------------------------------------------------

    public function test_index_returns_only_active_public_types_ordered(): void
    {
        $curated = MemberType::create([
            'slug' => 'leadership',
            'name_en' => 'Leadership',
            'name_ne' => 'नेतृत्व',
            'mode' => MemberType::MODE_CURATED,
            'icon' => 'star',
            'color_token' => 'brand-primary',
            'order_index' => 1,
            'is_active' => true,
            'public_visible' => true,
            'field_schema' => $this->curatedSchema(),
        ]);

        $membershipType = MembershipType::factory()->create();
        MemberType::create([
            'slug' => 'general-members',
            'name_en' => 'General Members',
            'name_ne' => 'साधारण सदस्य',
            'mode' => MemberType::MODE_REGISTRATION,
            'membership_type_id' => $membershipType->id,
            'order_index' => 0,
            'is_active' => true,
            'public_visible' => true,
            'registration_open' => true,
        ]);

        // Hidden — not public.
        MemberType::create([
            'slug' => 'hidden',
            'name_en' => 'Hidden',
            'mode' => MemberType::MODE_CURATED,
            'order_index' => 2,
            'is_active' => true,
            'public_visible' => false,
        ]);

        // Hidden — not active.
        MemberType::create([
            'slug' => 'inactive',
            'name_en' => 'Inactive',
            'mode' => MemberType::MODE_CURATED,
            'order_index' => 3,
            'is_active' => false,
            'public_visible' => true,
        ]);

        $response = $this->getJson('/api/v1/member-types')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('meta.count', 2)
            // ordered by order_index -> registration (0) before curated (1)
            ->assertJsonPath('data.items.0.slug', 'general-members')
            ->assertJsonPath('data.items.1.slug', 'leadership')
            ->assertJsonPath('data.items.1.name', 'Leadership')
            ->assertJsonPath('data.items.1.mode', 'curated')
            ->assertJsonPath('data.items.1.icon', 'star')
            ->assertJsonPath('data.items.1.color_token', 'brand-primary');

        $slugs = array_column($response->json('data.items'), 'slug');
        $this->assertNotContains('hidden', $slugs);
        $this->assertNotContains('inactive', $slugs);
    }

    public function test_index_localizes_names_in_nepali(): void
    {
        MemberType::create([
            'slug' => 'leadership',
            'name_en' => 'Leadership',
            'name_ne' => 'नेतृत्व',
            'mode' => MemberType::MODE_CURATED,
            'order_index' => 0,
            'is_active' => true,
            'public_visible' => true,
        ]);

        $this->getJson('/api/v1/member-types?lang=ne')
            ->assertOk()
            ->assertJsonPath('data.items.0.name', 'नेतृत्व');
    }

    // ------------------------------------------------------------------
    // GET /api/v1/member-types/{slug}/entries
    // ------------------------------------------------------------------

    public function test_entries_returns_only_published_with_public_fields(): void
    {
        $type = MemberType::create([
            'slug' => 'leadership',
            'name_en' => 'Leadership',
            'name_ne' => 'नेतृत्व',
            'mode' => MemberType::MODE_CURATED,
            'order_index' => 0,
            'is_active' => true,
            'public_visible' => true,
            'field_schema' => $this->curatedSchema(),
        ]);

        $published = MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => [
                'full_name' => ['en' => 'Alice Sharma', 'ne' => 'एलिस शर्मा'],
                'secret_note' => 'hush hush',
            ],
            'photo_path' => 'member-type-entries/'.$type->id.'/alice.jpg',
            'order_index' => 0,
            'publish_status' => 'published',
            'is_active' => true,
        ]);

        // Draft — must be excluded.
        MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => ['full_name' => ['en' => 'Draft Person', 'ne' => 'ड्राफ्ट']],
            'order_index' => 1,
            'publish_status' => 'draft',
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/member-types/leadership/entries')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('meta.count', 1)
            ->assertJsonPath('data.items.0.id', $published->id)
            ->assertJsonPath('data.items.0.values.full_name', 'Alice Sharma');

        // Non-public field must be stripped out.
        $values = $response->json('data.items.0.values');
        $this->assertArrayNotHasKey('secret_note', $values);
        $this->assertNotNull($response->json('data.items.0.photo_url'));
    }

    public function test_entries_localizes_field_values_in_nepali(): void
    {
        $type = MemberType::create([
            'slug' => 'leadership',
            'name_en' => 'Leadership',
            'mode' => MemberType::MODE_CURATED,
            'order_index' => 0,
            'is_active' => true,
            'public_visible' => true,
            'field_schema' => $this->curatedSchema(),
        ]);

        MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => ['full_name' => ['en' => 'Alice Sharma', 'ne' => 'एलिस शर्मा']],
            'order_index' => 0,
            'publish_status' => 'published',
            'is_active' => true,
        ]);

        $this->getJson('/api/v1/member-types/leadership/entries?lang=ne')
            ->assertOk()
            ->assertJsonPath('data.items.0.values.full_name', 'एलिस शर्मा');
    }

    public function test_entries_returns_404_for_registration_type(): void
    {
        $membershipType = MembershipType::factory()->create();
        MemberType::create([
            'slug' => 'general-members',
            'name_en' => 'General Members',
            'mode' => MemberType::MODE_REGISTRATION,
            'membership_type_id' => $membershipType->id,
            'order_index' => 0,
            'is_active' => true,
            'public_visible' => true,
        ]);

        $this->getJson('/api/v1/member-types/general-members/entries')
            ->assertNotFound();
    }

    public function test_entries_returns_404_for_unknown_slug(): void
    {
        $this->getJson('/api/v1/member-types/does-not-exist/entries')
            ->assertNotFound();
    }

    public function test_entries_returns_404_for_non_public_curated_type(): void
    {
        MemberType::create([
            'slug' => 'hidden',
            'name_en' => 'Hidden',
            'mode' => MemberType::MODE_CURATED,
            'order_index' => 0,
            'is_active' => true,
            'public_visible' => false,
            'field_schema' => $this->curatedSchema(),
        ]);

        $this->getJson('/api/v1/member-types/hidden/entries')
            ->assertNotFound();
    }

    // ------------------------------------------------------------------
    // GET /api/v1/member-types/{slug}/registration-schema
    // ------------------------------------------------------------------

    public function test_registration_schema_returns_fields_and_documents(): void
    {
        $membershipType = MembershipType::factory()->create();

        MemberType::create([
            'slug' => 'general-members',
            'name_en' => 'General Members',
            'mode' => MemberType::MODE_REGISTRATION,
            'membership_type_id' => $membershipType->id,
            'order_index' => 0,
            'is_active' => true,
            'public_visible' => true,
            'registration_open' => true,
        ]);

        RegistrationField::create([
            'code' => 'full_name',
            'field_type' => RegistrationField::TYPE_TEXT,
            'label_en' => 'Full Name',
            'label_ne' => 'पूरा नाम',
            'order_index' => 0,
            'for_membership_type_ids' => [$membershipType->id],
            'is_active' => true,
        ]);

        DocumentType::factory()->create([
            'name_en' => 'Citizenship',
            'for_membership_type_ids' => [$membershipType->id],
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/member-types/general-members/registration-schema')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['fields', 'document_requirements', 'settings'],
            ]);

        $this->assertSame('full_name', $response->json('data.fields.0.code'));
        $this->assertSame('Citizenship', $response->json('data.document_requirements.0.name_en'));
    }

    public function test_registration_schema_returns_404_for_curated_type(): void
    {
        MemberType::create([
            'slug' => 'leadership',
            'name_en' => 'Leadership',
            'mode' => MemberType::MODE_CURATED,
            'order_index' => 0,
            'is_active' => true,
            'public_visible' => true,
            'field_schema' => $this->curatedSchema(),
        ]);

        $this->getJson('/api/v1/member-types/leadership/registration-schema')
            ->assertNotFound();
    }

    public function test_registration_schema_returns_404_for_unknown_slug(): void
    {
        $this->getJson('/api/v1/member-types/nope/registration-schema')
            ->assertNotFound();
    }

    public function test_registration_schema_returns_404_for_non_public_type(): void
    {
        $membershipType = MembershipType::factory()->create();
        MemberType::create([
            'slug' => 'hidden-reg',
            'name_en' => 'Hidden Reg',
            'mode' => MemberType::MODE_REGISTRATION,
            'membership_type_id' => $membershipType->id,
            'order_index' => 0,
            'is_active' => true,
            'public_visible' => false,
            'registration_open' => true,
        ]);

        $this->getJson('/api/v1/member-types/hidden-reg/registration-schema')
            ->assertNotFound();
    }
}
