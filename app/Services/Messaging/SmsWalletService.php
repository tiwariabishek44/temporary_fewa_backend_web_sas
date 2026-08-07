<?php

namespace App\Services\Messaging;

use App\Support\Cache\TenantCache;
use App\Support\Sms\Contracts\SmsClient;
use App\Support\Sms\Data\SmsBalance;
use App\Support\Sms\Exceptions\SmsClientException;
use Illuminate\Http\Client\ConnectionException;

/**
 * Read-through wrapper over the Fewatech Teams wallet endpoints (`GET /balance`,
 * `GET /transactions`) with the standard tenant-scoped 300s cache used across
 * the app. Both the header badge and the Integrations screen read balance from
 * here so a single provider round-trip is shared per tenant.
 */
class SmsWalletService
{
    private const BALANCE_CACHE_KEY = 'sms_wallet_balance';

    public function __construct(private readonly SmsClient $client) {}

    /**
     * Whether a token is configured for the active tenant (via config, which the
     * per-tenant overlay populates from the encrypted secret).
     */
    public function configured(): bool
    {
        return filled(config('sms.fewatech.token'));
    }

    /**
     * Cached wallet balance, or null when unconfigured / unreachable.
     *
     * A successful balance is cached for the full TTL; a provider failure caches
     * a short-lived "unavailable" sentinel so a down endpoint is not hit on
     * every page render (but recovers quickly).
     */
    public function balance(bool $fresh = false): ?SmsBalance
    {
        if (! $this->configured()) {
            return null;
        }

        if ($fresh) {
            TenantCache::forget(self::BALANCE_CACHE_KEY);
        }

        $cached = TenantCache::get(self::BALANCE_CACHE_KEY);

        if (is_array($cached)) {
            return ($cached['__unavailable'] ?? false) === true
                ? null
                : $this->withThresholdFallback(SmsBalance::fromArray($cached));
        }

        try {
            $balance = $this->client->balance();
        } catch (SmsClientException|ConnectionException) {
            TenantCache::put(
                self::BALANCE_CACHE_KEY,
                ['__unavailable' => true],
                (int) config('sms.fewatech.balance_error_cache_ttl', 30),
            );

            return null;
        }

        TenantCache::put(
            self::BALANCE_CACHE_KEY,
            $balance->toArray(),
            (int) config('sms.fewatech.balance_cache_ttl', 300),
        );

        return $this->withThresholdFallback($balance);
    }

    /**
     * Fall back to the configured low-balance threshold when the provider does
     * not return one, so isLow() and the low-balance badge stay meaningful.
     */
    private function withThresholdFallback(SmsBalance $balance): SmsBalance
    {
        if ($balance->lowBalanceThreshold !== null) {
            return $balance;
        }

        $threshold = config('sms.fewatech.low_balance_threshold');

        if (! filled($threshold)) {
            return $balance;
        }

        return new SmsBalance($balance->balancePoints, (int) $threshold, $balance->lastTopupAt);
    }

    /**
     * Wallet ledger transactions (never cached — always live).
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function transactions(array $query = []): array
    {
        if (! $this->configured()) {
            return [];
        }

        try {
            return $this->client->transactions($query);
        } catch (SmsClientException|ConnectionException) {
            return [];
        }
    }

    public function forget(): void
    {
        TenantCache::forget(self::BALANCE_CACHE_KEY);
    }
}
