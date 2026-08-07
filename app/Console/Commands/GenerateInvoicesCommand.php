<?php

namespace App\Console\Commands;

use App\Services\Billing\InvoiceGenerationService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class GenerateInvoicesCommand extends Command
{
    protected $signature = 'billing:generate-invoices
        {--date= : Reference date (YYYY-MM-DD), defaults to today. Subscriptions with current_period_end ≤ this date get billed.}';

    protected $description = 'Generate invoices for subscriptions whose billing period has just ended (post-paid).';

    public function handle(InvoiceGenerationService $service): int
    {
        $reference = $this->option('date')
            ? Carbon::parse($this->option('date'))->startOfDay()
            : now()->startOfDay();

        $this->info("Running billing pass for reference date: {$reference->toDateString()}");

        $result = $service->run($reference);

        $this->table(
            ['Generated', 'Skipped (already billed)', 'Failed'],
            [[$result['generated'], $result['skipped'], $result['failed']]],
        );

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
