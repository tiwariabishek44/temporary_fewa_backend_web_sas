<?php

namespace App\Console\Commands\Voting;

use App\Models\Tenant;
use App\Models\TenantModule;
use App\Services\Voting\PollCloser;
use Illuminate\Console\Command;

class CloseDuePollsCommand extends Command
{
    protected $signature = 'voting:close-due
        {--tenant= : Run for a specific tenant ID only}';

    protected $description = 'Close published polls whose scheduled close time has passed.';

    public function handle(): int
    {
        $tenantIds = $this->resolveTenantIds();

        if (empty($tenantIds)) {
            $this->info('No tenants with the voting module installed.');

            return self::SUCCESS;
        }

        $totalClosed = 0;

        foreach ($tenantIds as $tenantId) {
            $tenant = Tenant::find($tenantId);
            if (! $tenant) {
                continue;
            }

            $tenant->run(function () use (&$totalClosed): void {
                $totalClosed += app(PollCloser::class)->closeDue();
            });
        }

        $this->info("Closed {$totalClosed} due poll(s).");

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function resolveTenantIds(): array
    {
        if ($specific = $this->option('tenant')) {
            return [$specific];
        }

        return TenantModule::where('module_key', 'voting')
            ->where('is_installed', true)
            ->pluck('tenant_id')
            ->toArray();
    }
}
