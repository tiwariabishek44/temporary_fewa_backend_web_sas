<?php

return [

    /*
    |--------------------------------------------------------------------------
    | API Tester
    |--------------------------------------------------------------------------
    |
    | Configures the superadmin API tester feature. The target_tenant_domain
    | is the tenant domain that all "Try it" requests are routed to. This
    | tenant should be flagged is_system=true and seeded by the
    | ApiTesterTestTenantSeeder so its outbound channels (SMS / push /
    | payments) are sandbox-only.
    |
    */

    'api_tester' => [
        'target_tenant_domain' => env('API_TESTER_TARGET_DOMAIN', 'test.fewaoms.com'),
    ],

];
