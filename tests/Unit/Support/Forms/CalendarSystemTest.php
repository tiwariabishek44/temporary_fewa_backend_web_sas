<?php

namespace Tests\Unit\Support\Forms;

use App\Support\Forms\CalendarSystem;
use PHPUnit\Framework\TestCase;

class CalendarSystemTest extends TestCase
{
    public function test_normalize_empty_falls_back_to_tenant_default(): void
    {
        $this->assertSame(['ad'], CalendarSystem::normalize(null, 'ad'));
        $this->assertSame(['bs'], CalendarSystem::normalize([], 'bs'));
    }

    public function test_normalize_orders_and_dedupes_and_drops_unknown(): void
    {
        $this->assertSame(['ad', 'bs'], CalendarSystem::normalize(['bs', 'ad', 'bs'], 'ad'));
        $this->assertSame(['bs'], CalendarSystem::normalize(['bs', 'xx'], 'ad'));
        $this->assertSame(['ad'], CalendarSystem::normalize(['nonsense'], 'ad'));
    }

    public function test_is_valid_list(): void
    {
        $this->assertTrue(CalendarSystem::isValidList(['ad', 'bs']));
        $this->assertTrue(CalendarSystem::isValidList([]));
        $this->assertFalse(CalendarSystem::isValidList(['ad', 'x']));
        $this->assertFalse(CalendarSystem::isValidList('ad'));
    }
}
