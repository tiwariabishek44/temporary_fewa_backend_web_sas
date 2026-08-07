<?php

namespace App\Console\Commands;

use App\Models\MembershipRequest;
use App\Services\Payments\InvoiceService;
use Illuminate\Console\Command;

class BackfillInvoiceMembers extends Command
{
    protected $signature = 'invoices:backfill-members {--chunk=100 : Number of requests to process per chunk}';

    protected $description = 'Link orphaned invoices to their member records when possible';

    public function handle(InvoiceService $invoiceService): int
    {
        $chunkSize = (int) $this->option('chunk');
        $totalUpdated = 0;

        MembershipRequest::query()
            ->with(['user.member'])
            ->whereHas('invoices', fn ($query) => $query->whereNull('member_id'))
            ->chunkById($chunkSize, function ($requests) use ($invoiceService, &$totalUpdated): void {
                foreach ($requests as $request) {
                    $member = $request->user?->member;

                    if (! $member) {
                        continue;
                    }

                    $before = $request->invoices()->whereNull('member_id')->count();
                    if ($before === 0) {
                        continue;
                    }

                    $invoiceService->linkInvoicesForRequest($request, $member);
                    $after = $request->invoices()->whereNull('member_id')->count();

                    $totalUpdated += max(0, $before - $after);
                }
            });

        $this->info(sprintf('Linked %d invoices to member records.', $totalUpdated));

        return self::SUCCESS;
    }
}
