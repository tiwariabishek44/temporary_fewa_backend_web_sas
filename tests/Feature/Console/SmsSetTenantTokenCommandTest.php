<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * `sms:set-tenant-token` — the headless provisioning primitive for the
 * Aakash -> Fewatech rollout. Stores/removes the encrypted per-tenant secret
 * `sms.fewatech.token` that SmsConfigOverrideProvider overlays onto config.
 */
class SmsSetTenantTokenCommandTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET_KEY = 'sms.fewatech.token';

    private const TOKEN = 'tsk_live_6f97ca04768c97e5021ee2107c8d31d9';

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
    }

    private function makeTenant(string $slug): Tenant
    {
        return Tenant::create([
            'id' => (string) Str::uuid(),
            'name' => ucfirst($slug),
            'slug' => $slug,
            'admin_email' => "admin@{$slug}.test",
            'admin_name' => "{$slug} Admin",
        ]);
    }

    public function test_sets_token_secret_by_slug(): void
    {
        $tenant = $this->makeTenant('lakco');

        $this->artisan('sms:set-tenant-token', ['tenant' => 'lakco', 'token' => self::TOKEN])
            ->assertExitCode(0);

        $this->assertSame(self::TOKEN, $tenant->fresh()->getSecret(self::SECRET_KEY));
    }

    public function test_resolves_tenant_by_numeric_id(): void
    {
        $tenant = $this->makeTenant('byid');

        $this->artisan('sms:set-tenant-token', ['tenant' => (string) $tenant->getKey(), 'token' => self::TOKEN])
            ->assertExitCode(0);

        $this->assertSame(self::TOKEN, $tenant->fresh()->getSecret(self::SECRET_KEY));
    }

    public function test_is_idempotent_on_same_token(): void
    {
        $tenant = $this->makeTenant('idem');

        $this->artisan('sms:set-tenant-token', ['tenant' => 'idem', 'token' => self::TOKEN])->assertExitCode(0);
        $this->artisan('sms:set-tenant-token', ['tenant' => 'idem', 'token' => self::TOKEN])
            ->expectsOutputToContain('No change')
            ->assertExitCode(0);

        $this->assertSame(self::TOKEN, $tenant->fresh()->getSecret(self::SECRET_KEY));
    }

    public function test_rejects_token_without_expected_prefix(): void
    {
        $tenant = $this->makeTenant('badtok');

        $this->artisan('sms:set-tenant-token', ['tenant' => 'badtok', 'token' => 'not-a-real-token'])
            ->assertExitCode(1);

        $this->assertNull($tenant->fresh()->getSecret(self::SECRET_KEY));
    }

    public function test_fails_for_unknown_tenant(): void
    {
        $this->artisan('sms:set-tenant-token', ['tenant' => 'does-not-exist', 'token' => self::TOKEN])
            ->assertExitCode(1);
    }

    public function test_forget_removes_the_secret(): void
    {
        $tenant = $this->makeTenant('forgetco');
        $tenant->setSecret(self::SECRET_KEY, self::TOKEN);

        $this->artisan('sms:set-tenant-token', ['tenant' => 'forgetco', '--forget' => true])
            ->assertExitCode(0);

        $this->assertNull($tenant->fresh()->getSecret(self::SECRET_KEY));
        $this->assertFalse($tenant->fresh()->hasSecret(self::SECRET_KEY));
    }

    public function test_forget_is_noop_when_absent(): void
    {
        $this->makeTenant('nosecret');

        $this->artisan('sms:set-tenant-token', ['tenant' => 'nosecret', '--forget' => true])
            ->expectsOutputToContain('No change')
            ->assertExitCode(0);
    }
}
