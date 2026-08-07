<?php

namespace App\Jobs;

use App\Mail\TenantWelcomeMail;
use App\Models\AdminUser;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\ProvisioningLog;
use App\Models\Role;
use App\Models\SduiLayout;
use App\Models\SeedTemplate;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Services\IdCards\TemplateService;
use App\Services\Modules\ModuleStateService;
use App\Support\Legal\LegalTemplateRenderer;
use Database\Seeders\UnitSeeder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ProvisionTenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    // 20min — migrations on a busy VPS can run 3-8 minutes; the original 5min
    // budget killed provisioning mid-migrate, leaving tenants in
    // pending_deletion. Keep this above the redis queue retry_after so the
    // job is never re-dispatched in parallel with itself.
    public int $timeout = 1200;

    public function __construct(
        public string $tenantId,
        public ?int $planId = null,
        public ?int $byAdminUserId = null,
        public ?int $seedTemplateId = null,
        public ?string $adminPasswordHash = null,
        public ?string $adminUsername = null,
    ) {
        $this->onQueue('tenants');
    }

    public function handle(): void
    {
        $tenant = Tenant::findOrFail($this->tenantId);
        Log::info("Provisioning tenant: {$tenant->id} ({$tenant->name})");

        // Captured by stepCreateAdmin so stepSendWelcome can include the
        // plaintext password (when randomly generated) without re-deriving it.
        $adminInfo = ['username' => 'admin', 'plaintext_password' => null];

        ProvisioningLog::log($this->tenantId, 'validate', fn () => $this->stepValidate($tenant));
        ProvisioningLog::log($this->tenantId, 'create_db', fn () => $this->stepCreateDb($tenant));
        ProvisioningLog::log($this->tenantId, 'migrate', fn () => $this->stepMigrate($tenant));
        ProvisioningLog::log($this->tenantId, 'seed_sector_modules', fn () => $this->stepSeedSectorModules($tenant));
        ProvisioningLog::log($this->tenantId, 'assign_sdui_layout', fn () => $this->stepAssignSduiLayout($tenant));
        ProvisioningLog::log($this->tenantId, 'seed_app_data', fn () => $this->stepSeedAppData($tenant));
        ProvisioningLog::log($this->tenantId, 'seed_id_card_default', fn () => $this->stepSeedIdCardDefault($tenant));
        ProvisioningLog::log($this->tenantId, 'seed_units', fn () => $this->stepSeedUnits($tenant));
        ProvisioningLog::log($this->tenantId, 'seed_legal_documents', fn () => ['seeded' => LegalTemplateRenderer::seedFor($tenant)]);
        ProvisioningLog::log($this->tenantId, 'create_admin', function () use ($tenant, &$adminInfo) {
            $adminInfo = $this->stepCreateAdmin($tenant);

            return ['admin_email' => $tenant->admin_email, 'username' => $adminInfo['username']];
        });
        ProvisioningLog::log($this->tenantId, 'attach_subscription', fn () => $this->stepAttachSubscription($tenant));
        ProvisioningLog::log($this->tenantId, 'send_welcome', fn () => $this->stepSendWelcome($tenant, $adminInfo));

        $tenant->refresh();
        $tenant->update([
            'status' => $tenant->trial_ends_at !== null ? 'trial' : 'active',
        ]);

        Log::info("Tenant provisioned successfully: {$tenant->id}");
    }

    protected function stepValidate(Tenant $tenant): array
    {
        if ($tenant->sector_id === null) {
            throw new \RuntimeException("Tenant {$tenant->id} is missing sector_id.");
        }

        $primaryDomain = $tenant->domains()->where('is_primary', true)->first();
        if ($primaryDomain === null) {
            throw new \RuntimeException("Tenant {$tenant->id} has no primary domain.");
        }

        if (empty($tenant->admin_email)) {
            throw new \RuntimeException("Tenant {$tenant->id} is missing admin_email.");
        }

        return [
            'tenant_id' => $tenant->id,
            'sector_id' => $tenant->sector_id,
            'primary_domain' => $primaryDomain->domain,
        ];
    }

    protected function stepCreateDb(Tenant $tenant): array
    {
        // Idempotent: stancl's synchronous pipeline may have already created
        // the DB when Tenant::create fired the TenantCreated event. Once the
        // job becomes queued (Task 9), the pipeline is bypassed and this
        // call performs the actual CREATE DATABASE.
        $databaseConfig = $tenant->database();
        $databaseName = $databaseConfig->getName();
        $manager = $databaseConfig->manager();

        if (! $manager->databaseExists($databaseName)) {
            $manager->createDatabase($tenant);
        }

        $this->createStorageSkeleton($tenant);

        return [
            'db_name' => $databaseName,
        ];
    }

    protected function stepMigrate(Tenant $tenant): array
    {
        // Fast path: load a pre-built schema dump (collapsed result of all
        // historical migrations) when the tenant DB has no migrations yet.
        // ~2 seconds vs ~5+ minutes for 170+ sequential ALTER TABLEs.
        $schemaPath = database_path('schema/tenant-schema.sql');
        $usedSchemaDump = false;
        $schemaCutoff = null;
        $driftCount = 0;

        if (file_exists($schemaPath)) {
            $schemaCutoff = $this->parseSchemaCutoff($schemaPath);
            $driftCount = $this->countMigrationsPastCutoff($schemaCutoff);
            if ($driftCount > 0) {
                Log::warning("Tenant schema dump is {$driftCount} migrations behind (cutoff: {$schemaCutoff}). Self-healing via tenants:migrate. Regenerate with: php artisan tenants:dump-schema");
            }

            $loaded = false;
            $tenant->run(function () use ($schemaPath, &$loaded) {
                $hasMigrationsTable = Schema::hasTable('migrations');
                $migrationCount = $hasMigrationsTable
                    ? DB::table('migrations')->count()
                    : 0;

                if ($migrationCount === 0) {
                    DB::connection()->disableQueryLog();
                    DB::unprepared(file_get_contents($schemaPath));
                    $loaded = true;
                }
            });

            if ($loaded) {
                $usedSchemaDump = true;
                Log::info("Tenant {$tenant->id}: loaded schema dump from {$schemaPath} (cutoff: {$schemaCutoff})");
            }
        }

        // When the dump is current (drift=0) AND was actually loaded for
        // this fresh tenant, skip the redundant `tenants:migrate` call.
        // Booting Laravel's migrator and scanning all 170+ migration files
        // costs ~20 s on this VPS even when there's nothing to apply, so
        // skipping is the difference between ~32 s and ~10 s total
        // provisioning time. Drift > 0 OR an existing partially-migrated DB
        // still falls through to the migrator so we self-heal.
        $skipMigrate = $usedSchemaDump && $driftCount === 0;
        $migrateOutput = '';

        if (! $skipMigrate) {
            Artisan::call('tenants:migrate', [
                '--tenants' => [$tenant->id],
                '--force' => true,
            ]);
            $migrateOutput = trim(Artisan::output());
        } else {
            Log::info("Tenant {$tenant->id}: skipped tenants:migrate (dump current, drift=0)");
            $migrateOutput = 'skipped: dump current';
        }

        return [
            'used_schema_dump' => $usedSchemaDump,
            'schema_cutoff' => $schemaCutoff,
            'schema_drift' => $driftCount,
            'schema_dump_bytes' => $schemaPath && file_exists($schemaPath) ? (filesize($schemaPath) ?: 0) : 0,
            'skipped_migrate' => $skipMigrate,
            'output' => $migrateOutput,
        ];
    }

    private function parseSchemaCutoff(string $schemaPath): ?string
    {
        $handle = fopen($schemaPath, 'r');
        if ($handle === false) {
            return null;
        }
        try {
            for ($i = 0; $i < 20; $i++) {
                $line = fgets($handle);
                if ($line === false) {
                    return null;
                }
                $trimmed = trim($line);
                if (str_starts_with($trimmed, '-- Cutoff migration:')) {
                    return trim(substr($trimmed, strlen('-- Cutoff migration:')));
                }
            }
        } finally {
            fclose($handle);
        }

        return null;
    }

    private function countMigrationsPastCutoff(?string $cutoff): int
    {
        if ($cutoff === null) {
            return 0;
        }
        $files = glob(base_path('database/migrations/tenant/*.php')) ?: [];
        $past = 0;
        foreach ($files as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME);
            if (strcmp($name, $cutoff) > 0) {
                $past++;
            }
        }

        return $past;
    }

    protected function stepSeedSectorModules(Tenant $tenant): array
    {
        return app(ModuleStateService::class)->provisionDefaultsForNewTenant($tenant);
    }

    /**
     * Best-effort: assign the SDUI layout from the tenant's sector default.
     * Falls back to 'federation' layout, then first published layout.
     * Never throws — a missing or misconfigured layout must not abort provisioning.
     */
    protected function stepAssignSduiLayout(Tenant $tenant): array
    {
        try {
            // An explicit choice made at tenant creation wins over the sector
            // default. This step used to overwrite it unconditionally, so the
            // layout an admin picked in the wizard was silently replaced.
            $explicitKey = data_get($tenant->platform_settings, 'sdui.layout_key');
            $explicit = is_string($explicitKey) && $explicitKey !== '';

            $desiredKey = $explicit ? $explicitKey : $tenant->sector?->default_layout_key;

            // Resolve to a published layout: explicit → sector default → federation fallback → first published
            $fallback = false;
            $layout = null;

            if ($desiredKey !== null) {
                $layout = SduiLayout::where('key', $desiredKey)->where('status', 'published')->first();
            }

            if ($layout === null) {
                $fallback = true;
                $layout = SduiLayout::where('key', 'federation')->where('status', 'published')->first()
                    ?? SduiLayout::where('status', 'published')->orderBy('id')->first();
            }

            if ($layout === null) {
                Log::info("assign_sdui_layout: no published layouts — skipping write for tenant {$tenant->id}");

                return ['assigned' => false, 'reason' => 'no published layouts'];
            }

            $chosenKey = $layout->key;
            $s = $tenant->platform_settings ?? [];
            data_set($s, 'schema_version', Tenant::PLATFORM_UI_SCHEMA_VERSION);
            data_set($s, 'sdui.layout_key', $chosenKey);
            data_set($s, 'sdui.source', 'asset');
            data_set($s, 'sdui.min_app_version', null);
            $tenant->forceFill(['platform_settings' => $s])->save();

            Log::info("assign_sdui_layout: tenant={$tenant->id} layout_key={$chosenKey} explicit={$explicit} fallback={$fallback}");

            return ['assigned' => true, 'layout_key' => $chosenKey, 'source' => 'asset', 'explicit' => $explicit, 'fallback' => $fallback];
        } catch (\Throwable $e) {
            Log::warning("assign_sdui_layout failed for tenant {$tenant->id}: {$e->getMessage()}");

            return ['assigned' => false, 'error' => $e->getMessage()];
        }
    }

    protected function stepSeedAppData(Tenant $tenant): array
    {
        $template = $this->seedTemplateId !== null
            ? SeedTemplate::on('central')->find($this->seedTemplateId)
            : SeedTemplate::default();

        $seeders = $template?->seeders() ?? SeedTemplate::defaultSeederList();

        if ($template !== null) {
            Log::info("Using seed template: {$template->name} (#{$template->id})");
        }

        $tenant->run(function () use ($seeders) {
            foreach ($seeders as $seeder) {
                if (class_exists($seeder)) {
                    Artisan::call('db:seed', [
                        '--class' => $seeder,
                        '--force' => true,
                    ]);
                    Log::info("Seeded: {$seeder}");
                } else {
                    Log::warning("Seeder not found, skipping: {$seeder}");
                }
            }
        });

        return [
            'template' => $template?->name ?? 'default',
            'count' => count($seeders),
        ];
    }

    /**
     * D4: ensure a freshly provisioned tenant has a default `vertical-standard`
     * ID-card template, auto-filled from its theme + org settings. Idempotent
     * and complementary to the backfill tenant migration: when a fresh tenant
     * boots from the collapsed schema dump (which carries no data-migration
     * rows), the migration may be skipped, so this step guarantees the default
     * exists. When the migration DID run, seedDefaultForTenant() no-ops.
     */
    protected function stepSeedIdCardDefault(Tenant $tenant): array
    {
        $created = null;

        $tenant->run(function () use (&$created): void {
            $created = app(TemplateService::class)->seedDefaultForTenant();
        });

        return [
            'created' => $created !== null,
            'template_id' => $created?->id,
        ];
    }

    /**
     * Guarantee the canonical `units` vocabulary on every freshly provisioned
     * tenant. Idempotent, and complementary to the backfill tenant migration
     * 2026_07_21_120000_seed_units_for_existing_tenants for exactly the reason
     * stepSeedIdCardDefault() above exists.
     *
     * WHY A STEP AND NOT A SEEDER-LIST ENTRY. The obvious-looking fix is to add
     * UnitSeeder to SeedTemplate::defaultSeederList(), and it is the wrong one:
     *
     *   - that list is only a FALLBACK. SeedTemplate::seeders() returns it *only*
     *     when no template is chosen or the chosen one configures no seeders; an
     *     operator who provisions with a template that names its own seeders
     *     bypasses it completely. A guarantee cannot be opt-out.
     *   - SeedTemplate::availableSeeders() — the catalogue the template form
     *     offers — does not list UnitSeeder, so such an operator could not opt
     *     back in even deliberately.
     *   - defaultSeederList()'s own docblock scopes it to "infrastructure the app
     *     can't function without" and deliberately omits dictionary content.
     *     Units are a dictionary; the reason they must exist anyway is the
     *     medicines module's `medicine_prices.unit_id` FK, which is a module
     *     concern, not a platform-boot concern.
     *
     * WHY IT IS NEEDED AT ALL, given the migration. A fresh tenant imports
     * database/schema/tenant-schema.sql, which ships `CREATE TABLE units` but no
     * data rows and a PRE-POPULATED `migrations` table; stepMigrate() above then
     * skips `tenants:migrate` outright once drift reaches 0. Today the backfill
     * migration IS drift, so it runs — but the next `php artisan tenants:dump-schema`
     * ends that silently and new tenants would get 0 units again. This step does
     * not read the dump's cutoff at all, so it cannot be disarmed that way.
     *
     * NO DOUBLE-SEED. UnitSeeder upserts by slug
     * (`Unit::withTrashed()->updateOrCreate(['slug' => …])`), so running here
     * after the migration already ran in the same provisioning pass re-affirms
     * the same 13 rows in place rather than inserting a second set.
     */
    protected function stepSeedUnits(Tenant $tenant): array
    {
        $tenant->run(function (): void {
            (new UnitSeeder)->run();
        });

        return ['units' => count(UnitSeeder::UNITS)];
    }

    /**
     * @return array{username: string, plaintext_password: ?string}
     */
    protected function stepCreateAdmin(Tenant $tenant): array
    {
        $info = ['username' => 'admin', 'plaintext_password' => null];
        $tenant->run(function () use ($tenant, &$info) {
            $info = $this->createInitialAdmin($tenant);
        });

        return $info;
    }

    /**
     * Welcome email is best-effort and MUST NOT fail provisioning.
     * - Uses Mail::queue, so the provisioning worker doesn't block on SMTP.
     * - Wraps in try/catch, so even a queue-connection failure just logs a
     *   warning and returns sent=false — the rest of handle() still runs.
     *
     * @param  array{username: string, plaintext_password: ?string}  $adminInfo
     */
    protected function stepSendWelcome(Tenant $tenant, array $adminInfo): array
    {
        try {
            $primaryDomain = $tenant->domains()->where('is_primary', true)->first();
            $loginUrl = "https://{$primaryDomain->domain}/admin/login";

            Mail::queue(new TenantWelcomeMail(
                tenantName: $tenant->name,
                loginUrl: $loginUrl,
                username: $adminInfo['username'],
                plaintextPassword: $adminInfo['plaintext_password'],
                recipientEmail: $tenant->admin_email,
                recipientName: $tenant->admin_name ?? $tenant->admin_email,
            ));

            return [
                'sent_to' => $tenant->admin_email,
                'mode' => $adminInfo['plaintext_password'] !== null ? 'with_password' : 'login_link_only',
            ];
        } catch (\Throwable $e) {
            Log::warning("Welcome email queue failed for tenant {$tenant->id}: {$e->getMessage()}");

            return ['sent' => false, 'error' => $e->getMessage()];
        }
    }

    protected function stepAttachSubscription(Tenant $tenant): array
    {
        $plan = $this->planId !== null
            ? Plan::find($this->planId)
            : Plan::trialDefault();

        $this->attachTrialSubscription($tenant, $plan);

        return ['plan_slug' => $plan?->slug ?? 'none'];
    }

    protected function createStorageSkeleton(Tenant $tenant): void
    {
        $suffix = (string) config('tenancy.filesystem.suffix_base', 'tenant').$tenant->id;
        $base = storage_path($suffix);

        foreach ([
            $base.'/app/private',
            $base.'/app/public',
            $base.'/framework/cache/data',
            $base.'/framework/sessions',
            $base.'/framework/views',
            $base.'/framework/testing',
        ] as $dir) {
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
        }
    }

    /**
     * @return array{username: string, plaintext_password: ?string}
     */
    protected function createInitialAdmin(Tenant $tenant): array
    {
        $username = $this->adminUsername ?? 'admin';

        // Idempotent: a retried provisioning job (after timeout/failure) must
        // not error on a duplicate-email constraint. If the admin already
        // exists we keep their existing password and report no plaintext.
        $existing = AdminUser::where('email', $tenant->admin_email)->first();
        if ($existing !== null) {
            $this->ensureSuperadminRole($existing);
            Log::info("Initial admin already exists for tenant {$tenant->id}: email={$tenant->admin_email} (idempotent retry)");

            return [
                'username' => $existing->username ?? $username,
                'plaintext_password' => null,
            ];
        }

        $randomPlain = $this->adminPasswordHash === null ? Str::random(16) : null;
        $passwordHash = $this->adminPasswordHash ?? Hash::make($randomPlain);

        $admin = AdminUser::create([
            'name' => $tenant->admin_name,
            'email' => $tenant->admin_email,
            'username' => $username,
            'password' => $passwordHash,
            'is_active' => true,
        ]);

        $this->ensureSuperadminRole($admin);

        // SECURITY: never log the plaintext password. It is returned out-of-band
        // via the job's 'plaintext_password' payload for one-time operator
        // display — logs must never carry the credential.
        Log::info("Created initial admin for tenant {$tenant->id}: email={$tenant->admin_email} username={$username}");

        return [
            'username' => $username,
            'plaintext_password' => $randomPlain,
        ];
    }

    protected function ensureSuperadminRole(AdminUser $admin): void
    {
        if (! class_exists(Role::class)) {
            return;
        }

        $role = Role::where('name', 'superadmin')->first();
        if ($role === null) {
            return;
        }

        // syncWithoutDetaching is idempotent — duplicate calls don't create
        // duplicate pivot rows or detach existing role assignments.
        $admin->roles()->syncWithoutDetaching([$role->id]);
    }

    protected function attachTrialSubscription(Tenant $tenant, ?Plan $plan): void
    {
        if ($plan === null) {
            Log::info("No plan resolved; skipping trial subscription for {$tenant->id}");

            return;
        }

        // Idempotent: a retried job must not create a second trial row.
        // We treat the existing active/trial subscription (if any) as
        // authoritative and only update trial_ends_at to keep them aligned.
        $existing = TenantSubscription::where('tenant_id', $tenant->getKey())
            ->whereIn('status', ['trial', 'active'])
            ->orderByDesc('id')
            ->first();

        if ($existing !== null) {
            if ($existing->current_period_end !== null) {
                $tenant->update(['trial_ends_at' => $existing->current_period_end]);
            }
            Log::info("Trial subscription already exists: tenant={$tenant->id} subscription_id={$existing->id} (idempotent retry)");

            return;
        }

        $trialDays = (int) PlatformSetting::get('billing.trial_days', PlatformSetting::DEFAULTS['billing.trial_days']);
        $start = now()->startOfDay();
        $end = $start->copy()->addDays($trialDays)->subDay();

        TenantSubscription::create([
            'tenant_id' => $tenant->getKey(),
            'plan_id' => $plan->id,
            'status' => 'trial',
            'billing_cycle' => 'monthly',
            'current_period_start' => $start->toDateString(),
            'current_period_end' => $end->toDateString(),
        ]);

        $tenant->update(['trial_ends_at' => $end]);

        Log::info("Trial subscription attached: tenant={$tenant->id} plan={$plan->slug} ends={$end->toDateString()}");
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("Tenant provisioning failed for {$this->tenantId}: {$exception->getMessage()}");

        // Close out any log rows still in 'started' state. The per-step try/catch
        // inside ProvisioningLog::log only fires on PHP exceptions thrown inside
        // the step closure — it cannot run when the worker is killed externally
        // (queue timeout SIGALRM, OOM, lost worker). Without this cleanup the UI
        // shows "in progress…" forever for the dead step.
        ProvisioningLog::closeStartedAsFailed($this->tenantId, $exception);

        $tenant = Tenant::find($this->tenantId);
        if ($tenant !== null) {
            $tenant->update([
                'status' => 'pending_deletion',
                'suspended_reason' => 'Provisioning failed: '.Str::limit($exception->getMessage(), 200),
            ]);
        }
    }
}
