<?php

namespace Tests\Feature\Api\V1\Voting;

use App\Models\Poll;
use Illuminate\Support\Carbon;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Poll::scopeOpenNow() is the SQL mirror of Poll::isOpen(). If the two ever
 * disagree, ?open=1 either hides a poll the member can still vote on or offers
 * one the vote endpoint will refuse — a worse bug than having no filter at all,
 * and an invisible one, because each half looks correct on its own.
 *
 * These tests pin the agreement directly: every row is evaluated BOTH ways and
 * the two answers must match, with the boundary cases (opens_at == now,
 * closes_at == now, NULL bounds) enumerated explicitly.
 */
class PollOpenSemanticsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every interesting row shape: [label, status, opens_at, closes_at, expected isOpen].
     * Times are relative to the frozen "now" (2026-07-14 12:00:00).
     *
     * @return array<string, array{0: string, 1: ?string, 2: ?string, 3: bool}>
     */
    public static function pollShapes(): array
    {
        return [
            // --- the half-open interval [opens_at, closes_at) ---
            'open: no bounds at all' => [Poll::STATUS_PUBLISHED, null, null, true],
            'open: opened in the past, closes in the future' => [Poll::STATUS_PUBLISHED, '-1 hour', '+1 hour', true],
            'open: opens_at NULL, closes in the future' => [Poll::STATUS_PUBLISHED, null, '+1 hour', true],
            'open: opened in the past, closes_at NULL' => [Poll::STATUS_PUBLISHED, '-1 hour', null, true],

            // BOUNDARY: opens_at == now is INCLUSIVE -> already open.
            'boundary: opens_at == now (inclusive -> OPEN)' => [Poll::STATUS_PUBLISHED, 'now', '+1 hour', true],
            // BOUNDARY: closes_at == now is EXCLUSIVE -> already closed.
            'boundary: closes_at == now (exclusive -> CLOSED)' => [Poll::STATUS_PUBLISHED, '-1 hour', 'now', false],

            // one second either side of each boundary
            'closed: opens one second from now' => [Poll::STATUS_PUBLISHED, '+1 second', '+1 hour', false],
            'open: opened one second ago' => [Poll::STATUS_PUBLISHED, '-1 second', '+1 hour', true],
            'open: closes one second from now' => [Poll::STATUS_PUBLISHED, '-1 hour', '+1 second', true],
            'closed: closed one second ago' => [Poll::STATUS_PUBLISHED, '-1 hour', '-1 second', false],

            // --- status gate (a poll past closes_at that the sweeper has not
            //     yet flipped is still correctly reported closed by both) ---
            'closed: draft, even inside its window' => [Poll::STATUS_DRAFT, '-1 hour', '+1 hour', false],
            'closed: status=closed, even inside its window' => [Poll::STATUS_CLOSED, '-1 hour', '+1 hour', false],
            'closed: draft with no bounds' => [Poll::STATUS_DRAFT, null, null, false],
            'closed: published but window fully in the past' => [Poll::STATUS_PUBLISHED, '-2 hours', '-1 hour', false],
            'closed: published but window fully in the future' => [Poll::STATUS_PUBLISHED, '+1 hour', '+2 hours', false],
        ];
    }

    /**
     * @dataProvider pollShapes
     */
    public function test_scope_open_now_agrees_with_is_open(
        string $status,
        ?string $opensAt,
        ?string $closesAt,
        bool $expectedOpen,
    ): void {
        $now = Carbon::parse('2026-07-14 12:00:00');
        Carbon::setTestNow($now);

        $poll = Poll::factory()->create([
            'status' => $status,
            'opens_at' => $this->resolve($opensAt, $now),
            'closes_at' => $this->resolve($closesAt, $now),
        ]);

        // 1. The PHP predicate says what we expect.
        $this->assertSame(
            $expectedOpen,
            $poll->fresh()->isOpen(),
            'Poll::isOpen() disagreed with the expected open state.',
        );

        // 2. The SQL scope reaches the SAME verdict for the same row. This is
        //    the assertion that stops the two implementations drifting apart.
        $matchedBySql = Poll::query()->openNow()->whereKey($poll->id)->exists();

        $this->assertSame(
            $expectedOpen,
            $matchedBySql,
            'Poll::scopeOpenNow() (SQL) disagreed with Poll::isOpen() (PHP) for this row.',
        );

        Carbon::setTestNow();
    }

    /**
     * A single query must partition the table exactly the way isOpen() does —
     * proving agreement over the whole set at once, not just row by row.
     */
    public function test_scope_open_now_selects_exactly_the_polls_is_open_accepts(): void
    {
        $now = Carbon::parse('2026-07-14 12:00:00');
        Carbon::setTestNow($now);

        foreach (self::pollShapes() as [$status, $opensAt, $closesAt, $expectedOpen]) {
            Poll::factory()->create([
                'status' => $status,
                'opens_at' => $this->resolve($opensAt, $now),
                'closes_at' => $this->resolve($closesAt, $now),
            ]);
        }

        $expectedIds = Poll::all()
            ->filter(fn (Poll $poll): bool => $poll->isOpen())
            ->pluck('id')
            ->sort()
            ->values()
            ->all();

        $sqlIds = Poll::query()->openNow()->orderBy('id')->pluck('id')->all();

        $this->assertNotEmpty($expectedIds, 'Fixture is degenerate — no open polls to compare.');
        $this->assertSame($expectedIds, $sqlIds, 'scopeOpenNow() and isOpen() partitioned the table differently.');

        Carbon::setTestNow();
    }

    private function resolve(?string $offset, Carbon $now): ?Carbon
    {
        if ($offset === null) {
            return null;
        }

        return $offset === 'now'
            ? $now->copy()
            : $now->copy()->modify($offset);
    }
}
