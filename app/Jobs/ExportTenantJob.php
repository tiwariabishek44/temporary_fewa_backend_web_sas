<?php

namespace App\Jobs;

use App\Models\TenantExport;
use App\Services\Tenancy\TenantExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ExportTenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public int $exportId) {}

    public function handle(TenantExportService $service): void
    {
        $export = TenantExport::on('central')->find($this->exportId);
        if ($export === null || $export->status !== TenantExport::STATUS_PENDING) {
            return;
        }

        $service->run($export);
    }

    public function failed(\Throwable $e): void
    {
        $export = TenantExport::on('central')->find($this->exportId);
        if ($export !== null && in_array($export->status, [TenantExport::STATUS_PENDING, TenantExport::STATUS_RUNNING], true)) {
            $export->forceFill([
                'status' => TenantExport::STATUS_FAILED,
                'error_message' => substr($e->getMessage(), 0, 5000),
                'completed_at' => now(),
            ])->save();
        }
    }
}
