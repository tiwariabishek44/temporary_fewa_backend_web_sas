<?php

namespace App\Jobs\Tenants;

use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class PurgeTenantFiles implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly string $tenantId) {}

    public function handle(): void
    {
        $tenant = Tenant::withTrashed()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }

        $tid = $tenant->id;

        // We delete OUTSIDE tenancy so paths address the tenant prefix directly.
        Storage::disk('public')->deleteDirectory("tenant{$tid}");
        Storage::disk('private')->deleteDirectory("tenant{$tid}");

        File::deleteDirectory(storage_path("app/tenant_runtime/{$tid}"));

        // Null out the secrets virtual attribute (stancl repacks data JSON on save).
        $tenant->setAttribute('secrets', null);
        $tenant->saveQuietly();

        TenantSecretAudit::log(
            tenant: $tenant,
            key: '*',
            action: 'purge',
            actorType: 'system',
        );
    }
}
