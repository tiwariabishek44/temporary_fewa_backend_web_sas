<?php

namespace Tests\Feature\Superadmin\Apis\Stubs;

class FakeMembersController
{
    public function show(int $member): void
    {
        // no-op stub used by RouteIntrospector tests
    }

    public function store(StoreFakeMemberRequest $request): void
    {
        // no-op stub used by RouteIntrospector tests
    }
}
