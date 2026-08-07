<?php

namespace Tests\Feature\Jobs;

use App\Jobs\ProvisionTenantJob;
use App\Models\Plan;
use App\Models\ProvisioningLog;
use App\Models\Sector;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ProvisionTenantJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Fake stancl events; the job will create the tenant DB itself in stepCreateDb
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    protected function dropTenantDb(string $tenantId): void
    {
        $prefix = config('tenancy.database.prefix', 'tenant');
        $name = $prefix.$tenantId;
        \Illuminate\Support\Facades\DB::statement("DROP DATABASE IF EXISTS `{$name}`");
    }

    /**
     * The expected list is the WHOLE pipeline, asserted with assertSame — adding
     * a step to ProvisionTenantJob::handle() has to be reflected here or this
     * fails. It was stale before this change (it predated `seed_id_card_default`
     * and had been failing on that alone), which is precisely how a provisioning
     * step can be added or lost unnoticed.
     */
    public function test_happy_path_writes_every_pipeline_step_in_order(): void
    {
        $this->dropTenantDb('jobtest');
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();

        $plan = Plan::create([
            'slug' => 'trial',
            'name' => 'Trial',
            'is_active' => true,
            'is_trial_default' => true,
            'price_monthly' => 0,
            'price_yearly' => 0,
            'currency' => 'NPR',
            'included_modules' => [],
        ]);

        $tenant = Tenant::create([
            'id' => 'jobtest', 'name' => 'Jobtest', 'slug' => 'jobtest',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);
        $tenant->domains()->create(['domain' => 'jobtest', 'is_primary' => true]);

        (new ProvisionTenantJob($tenant->id, $plan->id))->handle();

        $steps = ProvisioningLog::where('tenant_id', $tenant->id)->orderBy('id')->pluck('step')->all();
        $expected = ['validate', 'create_db', 'migrate', 'seed_sector_modules', 'assign_sdui_layout', 'seed_app_data', 'seed_id_card_default', 'seed_units', 'seed_legal_documents', 'create_admin', 'attach_subscription', 'send_welcome'];
        $this->assertSame($expected, $steps);

        $statuses = ProvisioningLog::where('tenant_id', $tenant->id)->pluck('status')->unique()->values()->all();
        $this->assertSame(['done'], $statuses);

        // A NEW tenant must land with the canonical unit vocabulary, and with
        // exactly one copy of it. `units` is where the install-only seeder trap
        // bit for the 4th time: UnitSeeder is wired only into DatabaseSeeder,
        // which provisioning never calls, so without stepSeedUnits() this count
        // is 0 the moment the schema dump is regenerated and stepMigrate()
        // starts skipping tenants:migrate.
        //
        // 13, not 26, is also the double-seed proof: on this run the backfill
        // migration 2026_07_21_120000 IS drift, so tenants:migrate applies it
        // AND the provisioning step runs UnitSeeder again afterwards. The
        // upsert-by-slug makes the second pass re-affirm the same rows.
        $tenant->run(function () {
            $this->assertSame(
                count(UnitSeeder::UNITS),
                \App\Models\Unit::withTrashed()->count(),
                'a freshly provisioned tenant must hold exactly one copy of the canonical units',
            );
            $this->assertDatabaseHas('units', ['slug' => 'tablet', 'is_active' => true]);
        });
    }

    public function test_admin_password_hash_is_used_when_provided(): void
    {
        $this->dropTenantDb('pwtest');
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();
        $plan = Plan::create([
            'slug' => 'trial', 'name' => 'Trial',
            'is_active' => true, 'is_trial_default' => true,
            'price_monthly' => 0, 'price_yearly' => 0,
            'currency' => 'NPR', 'included_modules' => [],
        ]);

        $tenant = Tenant::create([
            'id' => 'pwtest', 'name' => 'Pwtest', 'slug' => 'pwtest',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);
        $tenant->domains()->create(['domain' => 'pwtest', 'is_primary' => true]);

        $hash = \Illuminate\Support\Facades\Hash::make('OperatorChosen#42');

        (new ProvisionTenantJob($tenant->id, $plan->id, null, null, $hash))->handle();

        $tenant->run(function () {
            $admin = \App\Models\AdminUser::where('username', 'admin')->first();
            $this->assertNotNull($admin);
            $this->assertTrue(\Illuminate\Support\Facades\Hash::check('OperatorChosen#42', $admin->password));
        });
    }

    public function test_admin_password_falls_back_to_random_when_hash_null(): void
    {
        $this->dropTenantDb('rndpw');
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();
        $plan = Plan::create([
            'slug' => 'trial', 'name' => 'Trial',
            'is_active' => true, 'is_trial_default' => true,
            'price_monthly' => 0, 'price_yearly' => 0,
            'currency' => 'NPR', 'included_modules' => [],
        ]);

        $tenant = Tenant::create([
            'id' => 'rndpw', 'name' => 'Rndpw', 'slug' => 'rndpw',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);
        $tenant->domains()->create(['domain' => 'rndpw', 'is_primary' => true]);

        (new ProvisionTenantJob($tenant->id, $plan->id, null, null, null))->handle();

        $tenant->run(function () {
            $admin = \App\Models\AdminUser::where('username', 'admin')->first();
            $this->assertNotNull($admin);
            // Default fallback must NOT match the operator-chosen marker.
            $this->assertFalse(\Illuminate\Support\Facades\Hash::check('OperatorChosen#42', $admin->password));
            $this->assertNotEmpty($admin->password);
        });
    }

    public function test_created_admin_log_line_contains_no_plaintext_password(): void
    {
        $this->dropTenantDb('nolog');
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();
        $plan = Plan::create([
            'slug' => 'trial', 'name' => 'Trial',
            'is_active' => true, 'is_trial_default' => true,
            'price_monthly' => 0, 'price_yearly' => 0,
            'currency' => 'NPR', 'included_modules' => [],
        ]);

        $tenant = Tenant::create([
            'id' => 'nolog', 'name' => 'Nolog', 'slug' => 'nolog',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);
        $tenant->domains()->create(['domain' => 'nolog', 'is_primary' => true]);

        \Illuminate\Support\Facades\Mail::fake();

        $messages = [];
        \Illuminate\Support\Facades\Log::listen(function ($event) use (&$messages): void {
            $messages[] = $event->message;
        });

        // Random-password branch (no operator-supplied hash) — the path that
        // previously logged `... password=<plaintext>`.
        (new ProvisionTenantJob($tenant->id, $plan->id, null, null, null))->handle();

        // No log message may carry the credential.
        foreach ($messages as $message) {
            $this->assertStringNotContainsString('password=', $message, 'A log line leaked the admin password.');
        }

        // The identity fields (email + username) are still logged for operability.
        $adminLines = array_values(array_filter(
            $messages,
            fn (string $m): bool => str_contains($m, 'Created initial admin')
        ));

        $this->assertNotEmpty($adminLines, 'Expected a "Created initial admin" log line.');
        $this->assertStringContainsString('username=admin', $adminLines[0]);
        $this->assertStringContainsString('email=a@b.com', $adminLines[0]);
    }

    public function test_admin_username_custom_value_is_used_when_provided(): void
    {
        $this->dropTenantDb('cuser');
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();
        $plan = Plan::create([
            'slug' => 'trial', 'name' => 'Trial',
            'is_active' => true, 'is_trial_default' => true,
            'price_monthly' => 0, 'price_yearly' => 0,
            'currency' => 'NPR', 'included_modules' => [],
        ]);

        $tenant = Tenant::create([
            'id' => 'cuser', 'name' => 'Cuser', 'slug' => 'cuser',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);
        $tenant->domains()->create(['domain' => 'cuser', 'is_primary' => true]);

        \Illuminate\Support\Facades\Mail::fake();

        (new ProvisionTenantJob($tenant->id, $plan->id, null, null, null, 'cuser-admin'))->handle();

        $tenant->run(function () {
            $admin = \App\Models\AdminUser::where('username', 'cuser-admin')->first();
            $this->assertNotNull($admin);
            $this->assertNull(\App\Models\AdminUser::where('username', 'admin')->first());
        });
    }

    public function test_welcome_email_sent_with_random_password_when_operator_did_not_supply(): void
    {
        $this->dropTenantDb('welc1');
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();
        $plan = Plan::create([
            'slug' => 'trial', 'name' => 'Trial',
            'is_active' => true, 'is_trial_default' => true,
            'price_monthly' => 0, 'price_yearly' => 0,
            'currency' => 'NPR', 'included_modules' => [],
        ]);

        $tenant = Tenant::create([
            'id' => 'welc1', 'name' => 'Welc1', 'slug' => 'welc1',
            'admin_email' => 'admin@welc1.example', 'admin_name' => 'Wel',
            'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);
        $tenant->domains()->create(['domain' => 'welc1', 'is_primary' => true]);

        \Illuminate\Support\Facades\Mail::fake();

        (new ProvisionTenantJob($tenant->id, $plan->id, null, null, null, null))->handle();

        \Illuminate\Support\Facades\Mail::assertQueued(\App\Mail\TenantWelcomeMail::class, function ($mail) {
            return $mail->hasTo('admin@welc1.example')
                && $mail->username === 'admin'
                && is_string($mail->plaintextPassword)
                && strlen($mail->plaintextPassword) >= 12;
        });
    }

    public function test_welcome_email_omits_password_when_operator_supplied_hash(): void
    {
        $this->dropTenantDb('welc2');
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();
        $plan = Plan::create([
            'slug' => 'trial', 'name' => 'Trial',
            'is_active' => true, 'is_trial_default' => true,
            'price_monthly' => 0, 'price_yearly' => 0,
            'currency' => 'NPR', 'included_modules' => [],
        ]);

        $tenant = Tenant::create([
            'id' => 'welc2', 'name' => 'Welc2', 'slug' => 'welc2',
            'admin_email' => 'admin@welc2.example', 'admin_name' => 'Wel2',
            'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);
        $tenant->domains()->create(['domain' => 'welc2', 'is_primary' => true]);

        \Illuminate\Support\Facades\Mail::fake();

        $hash = \Illuminate\Support\Facades\Hash::make('AdminPickedThis123');

        (new ProvisionTenantJob($tenant->id, $plan->id, null, null, $hash, null))->handle();

        \Illuminate\Support\Facades\Mail::assertQueued(\App\Mail\TenantWelcomeMail::class, function ($mail) {
            return $mail->hasTo('admin@welc2.example')
                && $mail->plaintextPassword === null;
        });
    }

    public function test_failure_at_validate_marks_row_failed_and_rethrows(): void
    {
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();
        $plan = Plan::create([
            'slug' => 'trial', 'name' => 'Trial',
            'is_active' => true, 'price_monthly' => 0, 'price_yearly' => 0,
            'currency' => 'NPR', 'included_modules' => [],
        ]);

        $tenant = Tenant::create([
            'id' => 'failtest', 'name' => 'Failtest', 'slug' => 'failtest',
            'admin_email' => 'x@y.com', 'admin_name' => 'X',
            'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);
        // No primary domain → validate step throws

        $this->expectException(\RuntimeException::class);

        try {
            (new ProvisionTenantJob($tenant->id, $plan->id))->handle();
        } finally {
            $row = ProvisioningLog::where('tenant_id', $tenant->id)->where('status', 'failed')->first();
            $this->assertNotNull($row);
            $this->assertSame('validate', $row->step);
        }
    }

    public function test_org_name_settings_seeded_from_tenant_name_and_not_clobbered(): void
    {
        $this->dropTenantDb('orgtest');
        $this->seed(SectorSeeder::class);
        $sector = Sector::where('key', 'cooperative')->first();
        $plan = Plan::create([
            'slug' => 'trial', 'name' => 'Trial',
            'is_active' => true, 'is_trial_default' => true,
            'price_monthly' => 0, 'price_yearly' => 0,
            'currency' => 'NPR', 'included_modules' => [],
        ]);

        $tenant = Tenant::create([
            'id' => 'orgtest', 'name' => 'Himalayan Traders Association',
            'slug' => 'orgtest', 'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $sector->id, 'status' => 'provisioning',
        ]);
        $tenant->domains()->create(['domain' => 'orgtest', 'is_primary' => true]);

        \Illuminate\Support\Facades\Mail::fake();

        (new ProvisionTenantJob($tenant->id, $plan->id))->handle();

        $tenant->run(function () {
            // org.name_* must reflect the organisation entered at tenant
            // creation in the superadmin panel — not a shared placeholder.
            $this->assertSame(
                'Himalayan Traders Association',
                \App\Models\AppSetting::where('key', 'org.name_en')->value('value_string')
            );
            $this->assertSame(
                'Himalayan Traders Association',
                \App\Models\AppSetting::where('key', 'org.name_ne')->value('value_string')
            );

            // A re-run of the settings seeder (re-provision / seed-template
            // re-apply) must not clobber a value an admin has since edited.
            \App\Models\AppSetting::where('key', 'org.name_en')
                ->update(['value_string' => 'Admin Customised Name']);
            (new \Database\Seeders\AppSettingsSeeder)->run();
            $this->assertSame(
                'Admin Customised Name',
                \App\Models\AppSetting::where('key', 'org.name_en')->value('value_string')
            );
        });

        $this->dropTenantDb('orgtest');
    }
}
