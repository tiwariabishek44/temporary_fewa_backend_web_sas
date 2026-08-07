<?php

namespace Tests\Unit\Support;

use App\Support\Sms\Contracts\SmsClient;
use App\Support\Sms\FewatechTeamsSmsClient;
use Tests\TestCase;

class SmsClientBindingTest extends TestCase
{
    public function test_contract_resolves_to_fewatech_implementation(): void
    {
        $this->assertInstanceOf(FewatechTeamsSmsClient::class, app(SmsClient::class));
    }

    public function test_binding_is_not_shared_so_config_is_reread_per_resolution(): void
    {
        // A fresh instance each time lets the per-tenant config overlay take
        // effect between queued jobs / requests.
        $this->assertNotSame(app(SmsClient::class), app(SmsClient::class));
    }
}
