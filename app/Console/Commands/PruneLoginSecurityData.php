<?php

namespace App\Console\Commands;

use App\Models\BlockedIp;
use App\Models\FailedLoginAttempt;
use Illuminate\Console\Command;

class PruneLoginSecurityData extends Command
{
    protected $signature = 'security:prune-login-data';

    protected $description = 'Remove expired IP blocks and old failed login attempts';

    public function handle(): int
    {
        $expiredBlocks = BlockedIp::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now()->subDay())
            ->delete();

        $oldAttempts = FailedLoginAttempt::query()
            ->where('attempted_at', '<', now()->subDays(30))
            ->delete();

        $this->info("Pruned {$expiredBlocks} expired blocks and {$oldAttempts} old failed attempts.");

        return self::SUCCESS;
    }
}
