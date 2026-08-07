<?php

namespace App\Services\Auth;

use App\Models\AdminUser;
use App\Models\BlockedIp;
use App\Models\FailedLoginAttempt;

class LoginSecurityService
{
    private const TIER_1_THRESHOLD = 5;

    private const TIER_2_THRESHOLD = 10;

    private const ROLLING_WINDOW_MINUTES = 30;

    private const TIER_1_BLOCK_MINUTES = 30; 

    public function getActiveBlock(string $ip, string $guard = 'admin'): ?BlockedIp
    {
        return BlockedIp::query()
            ->forIp($ip)
            ->forGuard($guard)
            ->active()
            ->first();
    }

    public function recordFailedAttempt(string $ip, string $guard = 'admin', ?string $username = null, ?string $userAgent = null): void
    {
        FailedLoginAttempt::query()->create([
            'ip_address' => $ip,
            'guard' => $guard,
            'username' => $username,
            'user_agent' => $userAgent,
            'attempted_at' => now(),
        ]);

        $this->evaluateAndEscalate($ip, $guard);
    }

    public function remainingAttempts(string $ip, string $guard = 'admin'): int
    {
        $recentCount = $this->recentFailedCount($ip, $guard);

        return max(0, self::TIER_1_THRESHOLD - $recentCount);
    }

    public function clearOnSuccess(string $ip, string $guard = 'admin'): void
    {
        BlockedIp::query()
            ->forIp($ip)
            ->forGuard($guard)
            ->active()
            ->delete();

        FailedLoginAttempt::query()
            ->fromIp($ip)
            ->forGuard($guard)
            ->recent(self::ROLLING_WINDOW_MINUTES)
            ->delete();
    }

    public function unblock(BlockedIp $block, AdminUser $admin): void
    {
        $block->update([
            'unblocked_at' => now(),
            'unblocked_by' => $admin->id,
        ]);
    }

    private function evaluateAndEscalate(string $ip, string $guard): void
    {
        // Tier 2: count ALL failed attempts for this IP (lifetime, not rolling window)
        $totalCount = FailedLoginAttempt::query()
            ->fromIp($ip)
            ->forGuard($guard)
            ->count();

        if ($totalCount >= self::TIER_2_THRESHOLD) {
            $this->blockOrUpgrade($ip, $guard, 'threshold_10', $totalCount, null);

            return;
        }

        // Tier 1: count only within rolling window
        $recentCount = $this->recentFailedCount($ip, $guard);

        if ($recentCount >= self::TIER_1_THRESHOLD) {
            $this->blockOrUpgrade($ip, $guard, 'threshold_5', $recentCount, now()->addMinutes(self::TIER_1_BLOCK_MINUTES));
        }
    }

    private function blockOrUpgrade(string $ip, string $guard, string $reason, int $attemptCount, ?\DateTimeInterface $expiresAt): void
    {
        $existing = BlockedIp::query()
            ->forIp($ip)
            ->forGuard($guard)
            ->whereNull('unblocked_at')
            ->first();

        if ($existing) {
            $existing->update([
                'reason' => $reason,
                'attempt_count' => $attemptCount,
                'expires_at' => $expiresAt,
            ]);

            return;
        }

        BlockedIp::query()->create([
            'ip_address' => $ip,
            'guard' => $guard,
            'reason' => $reason,
            'attempt_count' => $attemptCount,
            'blocked_at' => now(),
            'expires_at' => $expiresAt,
        ]);
    }

    private function recentFailedCount(string $ip, string $guard): int
    {
        return FailedLoginAttempt::query()
            ->fromIp($ip)
            ->forGuard($guard)
            ->recent(self::ROLLING_WINDOW_MINUTES)
            ->count();
    }
}
