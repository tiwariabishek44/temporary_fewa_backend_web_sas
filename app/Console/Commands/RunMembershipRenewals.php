<?php

namespace App\Console\Commands;

use App\Services\Membership\RenewalService;
use App\Support\Settings\Settings;
use Illuminate\Console\Command;

class RunMembershipRenewals extends Command
{
    protected $signature = 'membership:process-renewals {--dry-run : Run without making changes}';

    protected $description = 'Process membership renewals: generate invoices, send reminders, and mark expired terms';

    public function handle(RenewalService $renewalService): int
    {
        $isDryRun = $this->option('dry-run');

        if ($isDryRun) {
            $this->warn('DRY RUN MODE - No changes will be made');
        }

        $this->info('Starting membership renewal processing...');
        $this->newLine();

        // Step 1: Generate renewal invoices (D-30)
        $this->info('[1/4] Generating renewal invoices...');
        $invoiceDaysBefore = Settings::getInt('renewal.invoice_days_before', 30);

        if (! $isDryRun) {
            $invoiceResults = $renewalService->generateRenewalInvoices($invoiceDaysBefore);
            $this->line(sprintf('  Success: %d, Failed: %d, Skipped: %d',
                $invoiceResults['success'],
                $invoiceResults['failed'],
                $invoiceResults['skipped']
            ));

            if (! empty($invoiceResults['errors'])) {
                foreach ($invoiceResults['errors'] as $error) {
                    $this->error('  '.$error);
                }
            }
        } else {
            $this->line('  Skipped (dry-run)');
        }

        $this->newLine();

        // Step 2: Send renewal reminders (D-14, D-3, D-0)
        $this->info('[2/4] Sending renewal reminders...');
        $reminderDays = [14, 3, 0];

        if (! $isDryRun) {
            foreach ($reminderDays as $days) {
                $reminderResults = $renewalService->sendRenewalReminders($days);
                $this->line(sprintf('  D-%d: Success: %d, Failed: %d, Skipped: %d',
                    $days,
                    $reminderResults['success'],
                    $reminderResults['failed'],
                    $reminderResults['skipped']
                ));

                if (! empty($reminderResults['errors'])) {
                    foreach ($reminderResults['errors'] as $error) {
                        $this->error('    '.$error);
                    }
                }
            }
        } else {
            $this->line('  Skipped (dry-run)');
        }

        $this->newLine();

        // Step 3: Mark expired terms
        $this->info('[3/4] Marking expired membership terms...');

        if (! $isDryRun) {
            $expiredResults = $renewalService->markExpiredTerms();
            $this->line(sprintf('  Marked %d membership(s) as expired', $expiredResults['expired_count']));
        } else {
            $this->line('  Skipped (dry-run)');
        }

        $this->newLine();

        // Step 4: Summary
        $this->info('[4/4] Renewal processing completed');

        if ($isDryRun) {
            $this->warn('DRY RUN MODE - No changes were made');
        }

        return self::SUCCESS;
    }
}
