<?php

namespace Tests\Unit\Forms;

use App\Models\Member;
use App\Models\User;
use App\Support\Forms\PhoneMatcher;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 9 — phone normalization + member lookup.
 *
 * Phone lives on `users.phone` (the members table has no phone column; Member
 * belongsTo User). Stored formats vary (`+977-1-5550001`, `+9779812345678`,
 * `9812345678`). Normalization strips non-digits and compares the last 10
 * digits (Nepal local mobile length) so a respondent's phone matches the
 * member's regardless of country-code/dash formatting. Link only on a UNIQUE
 * match; ambiguous or none → null.
 */
class PhoneMatcherTest extends TestCase
{
    use RefreshDatabase;

    private function matcher(): PhoneMatcher
    {
        return app(PhoneMatcher::class);
    }

    private function memberWithPhone(string $phone): Member
    {
        $user = User::factory()->create(['phone' => $phone]);

        return Member::factory()->create(['user_id' => $user->id]);
    }

    public function test_normalize_strips_formatting(): void
    {
        $this->assertSame('9812345678', $this->matcher()->normalize('+977 98-1234 5678'));
        $this->assertSame('9812345678', $this->matcher()->normalize('98-1234-5678'));
        $this->assertSame('9812345678', $this->matcher()->normalize('977-9812345678'));
    }

    public function test_normalize_keeps_short_numbers_as_is(): void
    {
        // A value with <=10 digits is kept whole (e.g. an 8-digit landline).
        $this->assertSame('15550001', $this->matcher()->normalize('1-555-0001'));
        // A value with >10 digits is truncated to the trailing 10 (the
        // country-code prefix is dropped): +977-1-5550001 → 97715550001 → last 10.
        $this->assertSame('7715550001', $this->matcher()->normalize('+977-1-5550001'));
    }

    public function test_unique_match_returns_member(): void
    {
        $member = $this->memberWithPhone('+977-9812345678');

        $matched = $this->matcher()->matchMember('98 1234 5678');

        $this->assertNotNull($matched);
        $this->assertSame($member->id, $matched->id);
    }

    public function test_no_match_returns_null(): void
    {
        $this->memberWithPhone('+977-9812345678');

        $this->assertNull($this->matcher()->matchMember('9800000000'));
    }

    public function test_blank_input_returns_null(): void
    {
        $this->memberWithPhone('+977-9812345678');

        $this->assertNull($this->matcher()->matchMember(''));
        $this->assertNull($this->matcher()->matchMember('   '));
    }

    public function test_user_without_member_does_not_match(): void
    {
        // A plain user (no Member row) must not produce a link.
        User::factory()->create(['phone' => '+977-9812345678']);

        $this->assertNull($this->matcher()->matchMember('9812345678'));
    }

    public function test_ambiguous_match_returns_null(): void
    {
        // Two members whose normalized phones collide on the last-10 compare.
        // users.phone is unique, so we use two distinct stored strings that
        // normalize to the same suffix.
        $u1 = User::factory()->create(['phone' => '9812345678']);
        $u2 = User::factory()->create(['phone' => '+977-9812345678']);
        Member::factory()->create(['user_id' => $u1->id]);
        Member::factory()->create(['user_id' => $u2->id]);

        $this->assertNull($this->matcher()->matchMember('9812345678'));
    }
}
