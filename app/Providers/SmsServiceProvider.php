<?php

namespace App\Providers;

use App\Support\Sms\Contracts\SmsClient;
use App\Support\Sms\FewatechTeamsSmsClient;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the gateway-agnostic {@see SmsClient} contract to the Fewatech Teams
 * implementation.
 *
 * Bound (not shared/singleton) so every resolution constructs a fresh client
 * that re-reads `config('sms.fewatech.*')` — which the per-tenant overlay in
 * {@see SmsConfigOverrideProvider} mutates on each `TenancyBootstrapped`. A
 * singleton would pin the first tenant's credentials across a long-lived queue
 * worker.
 */
class SmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SmsClient::class, static fn (): FewatechTeamsSmsClient => new FewatechTeamsSmsClient);
    }
}
