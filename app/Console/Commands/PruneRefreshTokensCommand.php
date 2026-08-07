<?php

namespace App\Console\Commands;

use App\Models\RefreshToken;
use App\Models\Tenant;
use Illuminate\Console\Command;
use Throwable;

/**
 * Delete stale refresh tokens (expired or revoked more than 7 days ago) from
 * every tenant's `refresh_tokens` table.
 *
 * `refresh_tokens` is a TENANT table, so the command iterates every tenant and
 * runs the delete inside that tenant's context (mirrors PurgeExpiredTenants'
 * per-tenant loop, but scoped to tenant DBs via $tenant->run()). Companion of
 * `sanctum:prune-expired`, which is scheduled via `tenants:run` for the same
 * reason. A 7-day grace after expiry/revocation is deliberate: it keeps a short
 * forensic trail of a revoked family available for incident review.
 */
class PruneRefreshTokensCommand extends Command
{
    protected $signature = 'tokens:prune';

    protected $description = 'Delete expired/revoked refresh tokens (older than 7 days) across every tenant.';

    public function handle(): int
    {
        $cutoff = now()->subDays(7);
        $tenants = Tenant::query()->get();
        $total = 0;

        foreach ($tenants as $tenant) {
            try {
                $tenant->run(function () use ($cutoff, $tenant, &$total): void {
                    $deleted = RefreshToken::query()
                        ->where(function ($query) use ($cutoff): void {
                            $query->where('expires_at', '<', $cutoff)
                                ->orWhere('revoked_at', '<', $cutoff);
                        })
                        ->delete();

                    $total += $deleted;
                    $this->line("  [{$tenant->getKey()}] pruned {$deleted} refresh token(s).");
                });
            } catch (Throwable $e) {
                // A tenant whose DB isn't migrated yet (or is otherwise
                // unreachable) must not abort the whole fleet prune.
                $this->warn("  [{$tenant->getKey()}] skipped: {$e->getMessage()}");
            }
        }

        $this->info("Done. Pruned {$total} refresh token(s) across {$tenants->count()} tenant(s).");

        return self::SUCCESS;
    }
}
