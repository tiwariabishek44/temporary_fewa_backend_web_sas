<?php

namespace Tests\Unit\Support\Adr;

use App\Models\AdrReportCounter;
use App\Support\Adr\TrackingId;
use Carbon\Carbon;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TrackingIdTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_call_in_a_year_returns_sequence_one(): void
    {
        Carbon::setTestNow('2026-05-12');
        $id = (new TrackingId())->next();
        $this->assertSame('ADR-2026-000001', $id);
    }

    public function test_subsequent_calls_in_same_year_increment(): void
    {
        Carbon::setTestNow('2026-05-12');
        $generator = new TrackingId();
        $generator->next();
        $generator->next();
        $third = $generator->next();
        $this->assertSame('ADR-2026-000003', $third);
    }

    public function test_year_change_resets_sequence(): void
    {
        Carbon::setTestNow('2026-12-31');
        $generator = new TrackingId();
        $generator->next();
        $generator->next();

        Carbon::setTestNow('2027-01-01');
        $first2027 = $generator->next();
        $this->assertSame('ADR-2027-000001', $first2027);
    }

    public function test_counter_row_is_persisted(): void
    {
        Carbon::setTestNow('2026-05-12');
        (new TrackingId())->next();

        $counter = AdrReportCounter::find(2026);
        $this->assertNotNull($counter);
        $this->assertSame(1, $counter->last_seq);
    }
}
