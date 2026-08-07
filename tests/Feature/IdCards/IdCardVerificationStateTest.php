<?php

namespace Tests\Feature\IdCards;

use App\Http\Controllers\Web\IdCardVerificationController;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression guard for the verify page.
 *
 * A revoked or superseded card keeps status=generated (only revoked_at/superseded_at
 * are set), so the old query — filtering on status alone — served it back and the view
 * rendered "This is a valid ID card." That turned the admin delete-guards' advice
 * ("revoke it instead of deleting") into a no-op: a scanned stolen/forged card would
 * still verify. The controller now hands the view an explicit state.
 */
class IdCardVerificationStateTest extends TestCase
{
    use RefreshDatabase;

    private function issue(array $overrides = []): IdCardIssue
    {
        $template = IdCardTemplate::factory()->create();
        $member = Member::factory()->create();

        return IdCardIssue::factory()->for($template, 'template')->create(array_merge([
            'recipient_type' => 'member',
            'recipient_id' => $member->id,
            'status' => IdCardIssue::STATUS_GENERATED,
            'render_status' => 'ready',
            'valid_from' => now()->subMonth(),
            'valid_until' => now()->addYear(),
        ], $overrides));
    }

    private function stateFor(string $serial): ?string
    {
        $view = app(IdCardVerificationController::class)->show($serial);

        return $view->getData()['state'] ?? null;
    }

    public function test_a_live_card_verifies_as_valid(): void
    {
        $issue = $this->issue();

        $this->assertSame('valid', $this->stateFor($issue->serial));
    }

    public function test_a_revoked_card_does_not_verify_as_valid(): void
    {
        $issue = $this->issue(['revoked_at' => now()]);

        $this->assertSame('revoked', $this->stateFor($issue->serial));
    }

    public function test_a_superseded_card_does_not_verify_as_valid(): void
    {
        $issue = $this->issue(['superseded_at' => now()]);

        $this->assertSame('superseded', $this->stateFor($issue->serial));
    }

    public function test_an_expired_card_reads_as_expired_not_valid(): void
    {
        $issue = $this->issue([
            'valid_from' => now()->subYears(2),
            'valid_until' => now()->subDay(),
        ]);

        $this->assertSame('expired', $this->stateFor($issue->serial));
    }

    public function test_an_unknown_serial_is_not_found(): void
    {
        $this->assertSame('not_found', $this->stateFor('NO-SUCH-SERIAL'));
    }

    public function test_a_revoked_card_takes_precedence_over_expiry(): void
    {
        // Revocation is the stronger signal — a revoked-and-expired card reads revoked.
        $issue = $this->issue([
            'revoked_at' => now(),
            'valid_until' => now()->subDay(),
        ]);

        $this->assertSame('revoked', $this->stateFor($issue->serial));
    }
}
