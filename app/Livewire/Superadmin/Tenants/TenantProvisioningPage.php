<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Jobs\ProvisionTenantJob;
use App\Models\ProvisioningLog;
use App\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

class TenantProvisioningPage extends Component
{
    /**
     * Canonical pipeline order. Matches ProvisionTenantJob::handle(). The UI
     * renders these as placeholders (status=pending) before the job touches
     * them, so operators can see "we're 4/8 in" rather than a blank page.
     *
     * @var array<int, array{key: string, label: string, description: string}>
     */
    public const PIPELINE = [
        ['key' => 'validate',            'label' => 'Validate',           'description' => 'Sector, primary domain, admin email present'],
        ['key' => 'create_db',           'label' => 'Create database',    'description' => 'CREATE DATABASE + storage skeleton'],
        ['key' => 'migrate',             'label' => 'Migrate schema',     'description' => 'Load schema dump (~2s) or run migrations'],
        ['key' => 'seed_sector_modules', 'label' => 'Sector modules',     'description' => 'Install default modules for the chosen sector'],
        ['key' => 'assign_sdui_layout', 'label' => 'App layout',         'description' => 'Assign the SDUI layout from the tenant sector'],
        ['key' => 'seed_app_data',       'label' => 'Seed app data',      'description' => 'Roles, permissions, settings, seed-template content'],
        ['key' => 'create_admin',        'label' => 'Create admin user',  'description' => 'Initial admin account + superadmin role'],
        ['key' => 'attach_subscription', 'label' => 'Attach subscription','description' => 'Trial subscription on default plan'],
        ['key' => 'send_welcome',        'label' => 'Send welcome email', 'description' => 'Best-effort welcome email with credentials'],
    ];

    public Tenant $tenant;

    public bool $confirmingPurge = false;

    public function mount(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function retry(): void
    {
        $this->tenant->refresh();

        // Allow retry only from terminal failure states. `provisioning` means
        // the job is currently running; re-dispatching would race.
        if (! in_array($this->tenant->status, ['pending_deletion', 'suspended'], true)) {
            $this->dispatch('toast', kind: 'error', message: "Cannot retry while tenant status is '{$this->tenant->status}'.");
            return;
        }

        // Clear previous failure state so the UI immediately reflects "running".
        $this->tenant->update([
            'status' => 'provisioning',
            'suspended_reason' => null,
        ]);

        ProvisioningLog::where('tenant_id', $this->tenant->id)
            ->where('status', 'failed')
            ->update(['status' => 'pending', 'message' => null]);

        // Idempotent log layer skips already-`done` steps; failed steps re-run.
        ProvisionTenantJob::dispatch(
            tenantId: $this->tenant->id,
            byAdminUserId: Auth::guard('superadmin')->id(),
        );

        Log::info("Tenant provisioning retry requested for {$this->tenant->id} by superadmin");
        $this->dispatch('toast', kind: 'success', message: 'Retry queued. Pipeline will resume from the failed step.');
    }

    public function confirmPurge(): void
    {
        $this->confirmingPurge = true;
    }

    public function cancelPurge(): void
    {
        $this->confirmingPurge = false;
    }

    public function purge(): void
    {
        $this->tenant->refresh();

        if ($this->tenant->status === 'active') {
            $this->dispatch('toast', kind: 'error', message: 'Refusing to purge an active tenant. Suspend it first.');
            $this->confirmingPurge = false;
            return;
        }

        $tenantId = $this->tenant->id;
        Log::warning("Purging tenant {$tenantId} via TenantProvisioningPage (initiated by superadmin)");

        // Build the tenant DB name from config rather than calling
        // $this->tenant->database()->getName(): the latter touches the
        // dynamic tenant connection manager and leaves tenancy()->initialized
        // in a stale state that breaks downstream middleware (e.g.
        // InjectThemeVariables querying theme_settings on the central
        // connection where it does not exist).
        $prefix = (string) config('tenancy.database.prefix', 'tenant');
        $suffix = (string) config('tenancy.database.suffix', '');
        $databaseName = $prefix . $tenantId . $suffix;

        try {
            DB::connection('mysql')->statement("DROP DATABASE IF EXISTS `{$databaseName}`");
        } catch (\Throwable $e) {
            Log::warning("Could not drop tenant DB {$databaseName}: {$e->getMessage()}");
        }

        $suffixBase = (string) config('tenancy.filesystem.suffix_base', 'tenant');
        $storageDir = storage_path($suffixBase . $tenantId);
        if (is_dir($storageDir)) {
            File::deleteDirectory($storageDir);
        }

        // Central DB cleanup via raw SQL — bypasses Eloquent model events
        // that fire stancl/tenancy listeners and corrupt tenancy() state.
        $central = DB::connection('central');
        $central->table('tenant_provisioning_logs')->where('tenant_id', $tenantId)->delete();
        $central->table('domains')->where('tenant_id', $tenantId)->delete();
        foreach (['tenant_subscriptions', 'tenant_module', 'tenant_secrets', 'tenant_secret_audits'] as $table) {
            if (Schema::connection('central')->hasTable($table)) {
                $central->table($table)->where('tenant_id', $tenantId)->delete();
            }
        }
        $central->table('tenants')->where('id', $tenantId)->delete();

        Log::info("Tenant {$tenantId} purged");

        // Full-page redirect (not navigate:true SPA). Livewire's wire:navigate
        // would re-mount this component briefly with a deleted tenant model,
        // which trips ModelNotFoundException → 404 view → cascading render
        // failures. A full reload throws away the dead component context.
        $this->redirect(route('superadmin.tenants.index'));
    }

    public function render()
    {
        $logsByStep = ProvisioningLog::where('tenant_id', $this->tenant->id)
            ->orderBy('id')
            ->get()
            ->keyBy('step');

        $tenant = $this->tenant->fresh();

        $rendered = collect(self::PIPELINE)->map(function (array $step) use ($logsByStep) {
            $log = $logsByStep->get($step['key']);
            $status = $log?->status ?? 'pending';
            return [
                'key' => $step['key'],
                'label' => $step['label'],
                'description' => $step['description'],
                'status' => $status === 'pending' ? 'pending' : $status,
                'duration_ms' => $log?->duration_ms,
                'message' => $log?->message,
                'metadata' => $log?->metadata,
                'started_at' => $log?->started_at,
                'finished_at' => $log?->finished_at,
            ];
        });

        $allDone = $rendered->every(fn ($s) => $s['status'] === 'done');
        $hasFailure = $rendered->contains(fn ($s) => $s['status'] === 'failed');
        $currentStep = $rendered->firstWhere('status', 'started')['key'] ?? null;

        if ($tenant->status === 'active' && $allDone) {
            $target = Route::has('superadmin.tenants.show')
                ? route('superadmin.tenants.show', $tenant)
                : route('superadmin.tenants.index');

            $this->redirect($target, navigate: true);
        }

        $totalElapsedMs = $rendered->sum(fn ($s) => $s['duration_ms'] ?? 0);

        return view('livewire.superadmin.tenants.tenant-provisioning-page', [
            'steps' => $rendered,
            'totalElapsedMs' => $totalElapsedMs,
            'hasFailure' => $hasFailure,
            'currentStep' => $currentStep,
            'allDone' => $allDone,
            'canRetry' => $hasFailure && in_array($tenant->status, ['pending_deletion', 'suspended'], true),
            'canPurge' => $tenant->status !== 'active',
        ])->layout('layouts.superadmin-dashboard', ['title' => 'Provisioning '.$this->tenant->name]);
    }
}
