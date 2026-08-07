<?php

namespace Tests\Unit\Support;

use App\Support\Notifications\WebPushConfig;
use Tests\TestCase;

class WebPushConfigTest extends TestCase
{
    public function test_is_not_configured_when_web_keys_are_empty(): void
    {
        config([
            'notifications.fcm.web.api_key' => '',
            'notifications.fcm.web.app_id' => '',
            'notifications.fcm.web.vapid_key' => '',
            'notifications.fcm.web.messaging_sender_id' => '',
        ]);

        $this->assertFalse(WebPushConfig::isConfigured());
    }

    public function test_is_configured_and_resolves_from_config(): void
    {
        config([
            'notifications.fcm.project_id' => 'demo-project',
            'notifications.fcm.web.api_key' => 'AIza-test',
            'notifications.fcm.web.app_id' => '1:123:web:abc',
            'notifications.fcm.web.messaging_sender_id' => '123456789',
            'notifications.fcm.web.vapid_key' => 'BVAPID-test',
            'notifications.fcm.web.auth_domain' => '',
        ]);

        $this->assertTrue(WebPushConfig::isConfigured());

        $cfg = WebPushConfig::forCurrentTenant();
        $this->assertSame('AIza-test', $cfg['apiKey']);
        $this->assertSame('demo-project', $cfg['projectId']);
        // auth_domain falls back to "<projectId>.firebaseapp.com" when unset.
        $this->assertSame('demo-project.firebaseapp.com', $cfg['authDomain']);
        $this->assertSame('BVAPID-test', $cfg['vapidKey']);
    }
}
