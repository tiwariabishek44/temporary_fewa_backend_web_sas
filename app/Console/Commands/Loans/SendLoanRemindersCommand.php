<?php

namespace App\Console\Commands\Loans;

use App\Livewire\Admin\Loans\Settings\NotificationTimingSettings;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Services\Loans\LoanReminderService;
use App\Support\Settings\Settings;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendLoanRemindersCommand extends Command
{
    protected $signature = 'loans:send-reminders
        {--tenant= : Run for a specific tenant ID only}
        {--force : Ignore the per-tenant configured hour and send now}';

    protected $description = 'Send loan installment reminders to members. Designed to be scheduled hourly; each tenant is gated by its configured notification hour + timezone.';

    public function handle(): int
    {
        $tenantIds = $this->resolveTenantIds();

        if (empty($tenantIds)) {
            $this->info('No tenants with loans module installed.');

            return self::SUCCESS;
        }

        $total = 0;
        $force = (bool) $this->option('force');

        foreach ($tenantIds as $tenantId) {
            $tenant = Tenant::find($tenantId);
            if (! $tenant) {
                continue;
            }

            // Isolate failures per tenant: a single tenant's broken DB/config
            // must not abort reminders for every tenant after it in the loop.
            try {
                $tenant->run(function () use (&$total, $force, $tenantId): void {
                    if (! $force && ! $this->isTenantSendHour()) {
                        $this->line("[tenant {$tenantId}] outside configured send hour, skipping.");

                        return;
                    }

                    $total += app(LoanReminderService::class)->sendReminders();
                });
            } catch (\Throwable $e) {
                report($e);
                $this->error("[tenant {$tenantId}] reminder run failed: {$e->getMessage()}");
            }
        }

        $this->info("Sent {$total} loan reminder notifications.");

        return self::SUCCESS;
    }

    /**
     * Honour the tenant's configured notification_hour + notification_timezone.
     * The cron is scheduled hourly; we only send when the current hour in the
     * tenant's timezone matches the configured hour.
     */
    private function isTenantSendHour(): bool
    {
        $hour = (int) Settings::get('loans.notification_hour', NotificationTimingSettings::DEFAULT_HOUR);
        $tz = (string) Settings::get('loans.notification_timezone', NotificationTimingSettings::DEFAULT_TIMEZONE);

        try {
            $now = Carbon::now($tz);
        } catch (\Throwable) {
            $now = Carbon::now(NotificationTimingSettings::DEFAULT_TIMEZONE);
        }

        return $now->hour === $hour;
    }

    /** @return list<string> */
    private function resolveTenantIds(): array
    {
        if ($specific = $this->option('tenant')) {
            return [$specific];
        }

        return TenantModule::where('module_key', 'loans')
            ->where('is_installed', true)
            ->pluck('tenant_id')
            ->toArray();
    }
}
