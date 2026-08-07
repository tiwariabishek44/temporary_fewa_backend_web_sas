<?php

namespace App\Events;

use App\Models\Tenant;
use Illuminate\Foundation\Events\Dispatchable;

class ModuleStateChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Tenant $tenant,
        public readonly string $moduleKey,
        public readonly bool $isInstalled,
        public readonly ?int $byAdminUserId = null,
    ) {}
}
