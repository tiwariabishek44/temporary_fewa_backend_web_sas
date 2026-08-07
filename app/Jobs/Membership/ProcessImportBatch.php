<?php

namespace App\Jobs\Membership;

use App\Models\MembershipImportBatch;
use App\Services\Membership\Import\MemberImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessImportBatch implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly MembershipImportBatch $batch) {}

    public function handle(MemberImportService $service): void
    {
        $service->process($this->batch);
    }
}
