<?php

namespace Tests\Unit\Services\IdCards;

use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestFieldValue;
use App\Models\RegistrationField;
use App\Models\User;
use App\Services\IdCards\IssueService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Unit coverage for the configurable field-slot source resolver
 * (IssueService::resolveSlotSource and friends). Uses UNSAVED Eloquent models
 * with in-memory relations (setRelation) so the whole grammar — column aliases,
 * dotted null-safe relation paths, custom-field JSON + normalized fallback,
 * text: literals, and the |bs long-Nepali-BS modifier — is exercised without
 * touching the database.
 *
 * BS anchor used: AD 2024-04-13 is Baishakh 1, BS 2081 (Nepali New Year 2081).
 * The |bs slot modifier drives membership/join dates, which render WITHOUT the
 * "गते" suffix → "२०८१ बैशाख १" (the suffix is reserved for the card's official
 * issue/expiry dates, formatted in the Renderer).
 */
class IdCardSlotSourceTest extends TestCase
{
    private IssueService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new IssueService;
    }

    private function resolve(string $source, ?Member $member): ?string
    {
        $ref = new ReflectionMethod(IssueService::class, 'resolveSlotSource');
        $ref->setAccessible(true);

        return $ref->invokeArgs($this->service, [$source, $member]);
    }

    /**
     * Build an in-memory member with a user, created_at, and a latest membership
     * request carrying both denormalized JSON and normalized field-value rows.
     *
     * @param  array<string, mixed>  $customJson
     * @param  array<string, string>  $normalized  code => value
     */
    private function member(array $customJson = [], array $normalized = [], ?string $phone = '9800000000'): Member
    {
        $user = new User(['name' => 'Sita Rana']);
        $user->phone = $phone;

        $request = new MembershipRequest(['custom_field_values' => $customJson]);
        $request->submitted_at = Carbon::parse('2024-04-13');

        $rows = new Collection;
        foreach ($normalized as $code => $value) {
            $fv = new MembershipRequestFieldValue(['value' => $value]);
            $fv->setRelation('registrationField', new RegistrationField(['code' => $code]));
            $rows->push($fv);
        }
        $request->setRelation('fieldValues', $rows);

        $member = new Member;
        $member->created_at = Carbon::parse('2024-04-13');
        $member->setRelation('user', $user);
        $member->setRelation('latestMembershipRequest', $request);

        return $member;
    }

    // --- column: sources -----------------------------------------------------

    public function test_column_alias_resolves_phone_via_user_relation(): void
    {
        $this->assertSame('9800000000', $this->resolve('column:phone', $this->member()));
    }

    public function test_column_dotted_member_root_path(): void
    {
        // `member.created_at` refers to the member itself; Carbon renders as Y-m-d.
        $this->assertSame('2024-04-13', $this->resolve('column:member.created_at', $this->member()));
    }

    public function test_column_dotted_relation_path_is_null_safe_when_hop_missing(): void
    {
        $member = $this->member(phone: null);

        // user.phone is null → resolves to blank (null), never throws.
        $this->assertNull($this->resolve('column:phone', $member));
    }

    public function test_column_relation_column_path(): void
    {
        // A dotted path across a relation. This used to point at
        // `latestMembershipRequest.user_address`; that column was dropped with the
        // legacy store fields and the Rolpali अ.ठेगाना slot now binds
        // `custom:temporary_address` instead (see the custom: coverage below).
        $this->assertSame(
            '2024-04-13',
            $this->resolve('column:latestMembershipRequest.submitted_at', $this->member())
        );
    }

    public function test_temporary_address_slot_resolves_from_the_custom_field(): void
    {
        // The exact binding the Rolpali institutional-portrait-v2 card now uses
        // for the अ.ठेगाना (temporary address) slot, via BOTH read paths.
        $fromJson = $this->member(customJson: ['temporary_address' => 'Ward 5, Rolpa']);
        $this->assertSame('Ward 5, Rolpa', $this->resolve('custom:temporary_address', $fromJson));

        $fromNormalized = $this->member(normalized: ['temporary_address' => 'Ward 5, Rolpa']);
        $this->assertSame('Ward 5, Rolpa', $this->resolve('custom:temporary_address', $fromNormalized));
    }

    // --- custom: sources -----------------------------------------------------

    public function test_custom_reads_denormalized_json_by_code(): void
    {
        $member = $this->member(customJson: ['citizenship_number' => '12-34-56789']);

        $this->assertSame('12-34-56789', $this->resolve('custom:citizenship_number', $member));
    }

    public function test_custom_falls_back_to_normalized_field_values(): void
    {
        // JSON lacks the code; the normalized row supplies it.
        $member = $this->member(customJson: [], normalized: ['position' => 'Treasurer']);

        $this->assertSame('Treasurer', $this->resolve('custom:position', $member));
    }

    public function test_custom_json_wins_over_normalized_on_conflict(): void
    {
        $member = $this->member(
            customJson: ['position' => 'From JSON'],
            normalized: ['position' => 'From Table'],
        );

        $this->assertSame('From JSON', $this->resolve('custom:position', $member));
    }

    public function test_missing_custom_field_blanks_cleanly(): void
    {
        // `position` NEW field not yet backfilled → blank, no crash.
        $this->assertNull($this->resolve('custom:position', $this->member()));
    }

    // --- text: literal sources ----------------------------------------------

    public function test_text_literal_returns_verbatim(): void
    {
        // Org-level constants: estd year + registration numbers.
        $this->assertSame('२०७५', $this->resolve('text:२०७५', $this->member()));
        $this->assertSame('३२१/०७४/०७५', $this->resolve('text:३२१/०७४/०७५', $this->member()));
        $this->assertSame('५८०९२', $this->resolve('text:५८०९२', $this->member()));
    }

    public function test_text_literal_is_not_member_gated(): void
    {
        // Renders even without a member (e.g. board/founding recipients).
        $this->assertSame('२०७५', $this->resolve('text:२०७५', null));
    }

    // --- |bs modifier --------------------------------------------------------

    public function test_bs_modifier_on_custom_date_yields_long_nepali_bs_without_gate_suffix(): void
    {
        $member = $this->member(customJson: ['join_date' => '2024-04-13']);

        $this->assertSame('२०८१ बैशाख १', $this->resolve('custom:join_date|bs', $member));
    }

    public function test_bs_modifier_on_column_date_yields_long_nepali_bs_without_gate_suffix(): void
    {
        $this->assertSame('२०८१ बैशाख १', $this->resolve('column:member.created_at|bs', $this->member()));
    }

    public function test_bs_modifier_on_unparseable_value_blanks(): void
    {
        $member = $this->member(customJson: ['join_date' => 'not-a-date']);

        $this->assertNull($this->resolve('custom:join_date|bs', $member));
    }

    // --- graceful degradation ------------------------------------------------

    public function test_non_member_recipient_resolves_to_blank(): void
    {
        $this->assertNull($this->resolve('column:phone', null));
        $this->assertNull($this->resolve('custom:citizenship_number', null));
    }

    public function test_malformed_source_returns_null(): void
    {
        $this->assertNull($this->resolve('no-colon-here', $this->member()));
        $this->assertNull($this->resolve('column:', $this->member()));
        $this->assertNull($this->resolve('unknownkind:phone', $this->member()));
    }
}
