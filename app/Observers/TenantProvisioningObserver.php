<?php

namespace App\Observers;

use App\Models\Tenant;
use App\Services\Tenancy\TenantSetupStatus;

class TenantProvisioningObserver
{
    public function __construct(private readonly TenantSetupStatus $status) {}

    public function saved(Tenant $tenant): void
    {
        if ($tenant->status !== 'provisioning') {
            return;
        }
        if ($this->status->isComplete($tenant)) {
            // Use saveQuietly to avoid recursing through saved()
            $tenant->forceFill(['status' => 'active'])->saveQuietly();
        }
    }
}
