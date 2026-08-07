<?php

namespace Tests\Unit\Support\Forms;

use App\Support\Calendar\NepaliCalendar;
use App\Support\Forms\DateFieldSubmissionHandler;
use Tests\TestCase;

class DateFieldSubmissionHandlerTest extends TestCase
{
    private DateFieldSubmissionHandler $h;

    protected function setUp(): void
    {
        parent::setUp();
        $this->h = new DateFieldSubmissionHandler(new NepaliCalendar());
    }

    public function test_ad_passthrough_no_sibling(): void
    {
        $r = $this->h->process('dob', ['ad'], 'ad', ['calendar' => 'ad', 'date' => '2024-10-05']);
        $this->assertNull($r['error']);
        $this->assertSame(['dob' => '2024-10-05'], $r['values']);
    }

    public function test_bs_converts_to_ad_and_keeps_sibling(): void
    {
        // 2081-06-19 BS  ->  2024-10-05 AD (verify with NepaliCalendar in the test)
        $cal = new NepaliCalendar();
        $expectedAd = $cal->toAd(2081, 6, 19)->format('Y-m-d');

        $r = $this->h->process('dob', ['bs'], 'ad', ['calendar' => 'bs', 'bs' => ['y' => 2081, 'm' => 6, 'd' => 19]]);
        $this->assertNull($r['error']);
        $this->assertSame($expectedAd, $r['values']['dob']);
        $this->assertSame(['y' => 2081, 'm' => 6, 'd' => 19], $r['values']['dob__bs']);
    }

    public function test_disallowed_calendar_is_rejected(): void
    {
        $r = $this->h->process('dob', ['ad'], 'ad', ['calendar' => 'bs', 'bs' => ['y' => 2081, 'm' => 6, 'd' => 19]]);
        $this->assertNotNull($r['error']);
        $this->assertSame([], $r['values']);
    }

    public function test_invalid_bs_date_is_rejected(): void
    {
        $r = $this->h->process('dob', ['bs'], 'ad', ['calendar' => 'bs', 'bs' => ['y' => 2081, 'm' => 13, 'd' => 40]]);
        $this->assertNotNull($r['error']);
        $this->assertSame([], $r['values']);
    }

    public function test_ad_overflow_date_is_rejected(): void
    {
        $r = $this->h->process('dob', ['ad'], 'ad', ['calendar' => 'ad', 'date' => '2024-02-30']);
        $this->assertNotNull($r['error']);
        $this->assertSame([], $r['values']);
    }

    public function test_partial_bs_date_is_rejected(): void
    {
        $r = $this->h->process('dob', ['bs'], 'ad', ['calendar' => 'bs', 'bs' => ['y' => 2081, 'm' => 0, 'd' => 0]]);
        $this->assertNotNull($r['error']);
        $this->assertSame([], $r['values']);
    }

    public function test_empty_input_is_null(): void
    {
        $r = $this->h->process('dob', ['ad', 'bs'], 'ad', ['calendar' => 'ad', 'date' => '']);
        $this->assertNull($r['error']);
        $this->assertSame(['dob' => null], $r['values']);
    }

    /**
     * Owner-reported regression (rolpali `date_of_birth` on admin Add-Member):
     * a FILLED BS date whose 'calendar' flag still reads the tenant default
     * ('ad') — the exact payload the composite widget emitted in side_by_side
     * render mode, where the BS group is populated but no toggle updates the
     * flag. This previously canonicalised the empty AD side to null and the
     * user saw "date of birth is required" for a date they had filled in. It
     * must now honour the populated (allowed) BS side and convert it to AD.
     */
    public function test_filled_bs_side_is_honoured_when_flag_still_says_ad(): void
    {
        $cal = new NepaliCalendar();
        $expectedAd = $cal->toAd(2050, 1, 15)->format('Y-m-d');

        $r = $this->h->process('dob', ['ad', 'bs'], 'ad', [
            'calendar' => 'ad',
            'date' => '',
            'bs' => ['y' => 2050, 'm' => 1, 'd' => 15],
        ]);

        $this->assertNull($r['error']);
        $this->assertSame($expectedAd, $r['values']['dob']);
        $this->assertSame(['y' => 2050, 'm' => 1, 'd' => 15], $r['values']['dob__bs']);
    }

    /** Mirror case: a filled AD date whose flag still reads 'bs'. */
    public function test_filled_ad_side_is_honoured_when_flag_still_says_bs(): void
    {
        $r = $this->h->process('dob', ['ad', 'bs'], 'bs', [
            'calendar' => 'bs',
            'date' => '1998-06-15',
            'bs' => ['y' => '', 'm' => '', 'd' => ''],
        ]);

        $this->assertNull($r['error']);
        $this->assertSame(['dob' => '1998-06-15'], $r['values']);
    }

    /**
     * Negative control 1 — a genuinely empty value must STILL read as null
     * (→ "required") even though both calendars are allowed. The recovery only
     * adopts a POPULATED side; it never invents one.
     */
    public function test_both_sides_empty_still_null_when_both_allowed(): void
    {
        $r = $this->h->process('dob', ['ad', 'bs'], 'ad', [
            'calendar' => 'ad',
            'date' => '',
            'bs' => ['y' => '', 'm' => '', 'd' => ''],
        ]);

        $this->assertNull($r['error']);
        $this->assertSame(['dob' => null], $r['values']);
    }

    /**
     * Negative control 2 — the recovery must never adopt a DISALLOWED calendar.
     * The field allows AD only; the flag (correctly 'ad') is empty while the BS
     * side carries data. BS is not allowed, so it must not be picked up: the
     * value stays null (→ "required"), never silently converts the BS date.
     */
    public function test_populated_but_disallowed_side_is_not_adopted(): void
    {
        $r = $this->h->process('dob', ['ad'], 'ad', [
            'calendar' => 'ad',
            'date' => '',
            'bs' => ['y' => 2050, 'm' => 1, 'd' => 15],
        ]);

        $this->assertNull($r['error']);
        $this->assertSame(['dob' => null], $r['values']);
    }
}
