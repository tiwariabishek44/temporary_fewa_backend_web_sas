<?php

namespace Tests\Unit\SubOrgs;

use App\Models\SubOrg;
use App\Support\SubOrgs\SubOrgContext;
use Tests\TestCase;

class SubOrgContextTest extends TestCase
{
    public function test_defaults_to_null(): void
    {
        SubOrgContext::clear();
        $this->assertNull(current_sub_org());
    }

    public function test_set_and_get(): void
    {
        $s = new SubOrg(['slug' => 'ktm']);
        SubOrgContext::set($s);
        $this->assertSame('ktm', current_sub_org()->slug);
        SubOrgContext::clear();
        $this->assertNull(current_sub_org());
    }
}
