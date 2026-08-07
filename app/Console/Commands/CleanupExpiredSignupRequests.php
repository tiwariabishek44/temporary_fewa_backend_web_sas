<?php

namespace App\Console\Commands;

use App\Models\SignupRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class CleanupExpiredSignupRequests extends Command
{
    protected $signature = 'signup:cleanup-expired';

    protected $description = 'Mark pending signup requests past their expires_at as expired, releasing reserved subdomains.';

    public function handle(): int
    {
        $now = Carbon::now();

        $count = SignupRequest::query()
            ->where('status', SignupRequest::STATUS_PENDING)
            ->where('expires_at', '<=', $now)
            ->update([
                'status' => SignupRequest::STATUS_EXPIRED,
                'updated_at' => $now,
            ]);

        $this->info("Expired {$count} pending signup requests.");

        return self::SUCCESS;
    }
}
