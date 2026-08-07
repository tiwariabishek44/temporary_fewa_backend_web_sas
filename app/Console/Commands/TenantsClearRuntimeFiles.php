<?php

namespace App\Console\Commands;

use App\Support\Tenancy\TenantSecretFile;
use Illuminate\Console\Command;

class TenantsClearRuntimeFiles extends Command
{
    protected $signature = 'tenants:clear-runtime {--minutes=1440 : Files older than N minutes are deleted}';
    protected $description = 'Delete stale materialized tenant secret files from storage/app/tenant_runtime/';

    public function handle(): int
    {
        $deleted = TenantSecretFile::clearStale((int) $this->option('minutes'));
        $this->info("Deleted {$deleted} stale runtime files.");
        return self::SUCCESS;
    }
}
