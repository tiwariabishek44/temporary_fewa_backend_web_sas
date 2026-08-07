<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Billing: post-paid invoice generation runs daily at 02:00.
// Subscriptions whose current_period_end ≤ today are invoiced and rolled forward.
Schedule::command('billing:generate-invoices')->dailyAt('02:00');

// Billing: dunning runs hourly to advance overdue → past_due → suspended states.
Schedule::command('billing:run-dunning')->hourly();

// Signup: clean up expired signup_requests so reserved subdomains are released.
Schedule::command('signup:cleanup-expired')->hourly();

// Tenancy: delete ephemeral secret materializer files older than 24 hours.
Schedule::command('tenants:clear-runtime')->dailyAt('04:00');

// Loans: mark overdue installments and loans daily at 01:00.
// Pin to UTC so the run time is stable regardless of server timezone, and
// guard against overlap if a prior run is still in flight.
Schedule::command('loans:update-overdue')->dailyAt('01:00')->timezone('UTC')->withoutOverlapping();

// Loans: send due-soon / due-today / overdue reminders hourly. The command
// itself gates per-tenant on the configured notification_hour + timezone
// (admin-settable), so each tenant cooperative gets reminders at their own
// preferred local time without needing a per-tenant scheduler entry.
// Pin to UTC and prevent overlap: the run fans out across every tenant, so a
// slow sweep must not double-dispatch by colliding with the next hourly tick.
Schedule::command('loans:send-reminders')->hourly()->timezone('UTC')->withoutOverlapping(10);

// Voting: flip published polls past their closes_at to status=closed. Fans out
// across every tenant with the voting module installed (the command resolves
// tenants from tenant_module and wraps each in $tenant->run()); pin to UTC and
// guard overlap with a 10-minute lock expiry so a crashed run cannot wedge the
// schedule (a bare withoutOverlapping() holds its lock for 24h).
//
// Every five minutes, not hourly. Vote ACCEPTANCE never depended on this sweep
// — Poll::isOpen() and Poll::scopeOpenNow() both evaluate closes_at directly,
// so a not-yet-swept poll is already refused and already excluded from
// ?open=1. But `status` itself does depend on it, and results_visible is
// derived from `status === closed`; at hourly cadence a poll that closed at
// 14:05 kept its results hidden from non-voters until 15:00. The sweep is one
// indexed query per tenant, so the tighter cadence is effectively free.
Schedule::command('voting:close-due')->everyFiveMinutes()->timezone('UTC')->withoutOverlapping(10);
