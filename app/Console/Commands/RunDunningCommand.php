<?php

namespace App\Console\Commands;

use App\Services\Billing\DunningService;
use Illuminate\Console\Command;

class RunDunningCommand extends Command
{
    protected $signature = 'billing:run-dunning';

    protected $description = 'Advance overdue invoices and suspend tenants whose dunning thresholds have lapsed.';

    public function handle(DunningService $service): int
    {
        $result = $service->run();

        $this->table(
            ['Marked Overdue', 'Subs → Past Due', 'Tenants Suspended'],
            [[$result['overdue'], $result['past_due'], $result['suspended']]],
        );

        return self::SUCCESS;
    }
}
