<?php

namespace App\Support\Sms\Data;

/**
 * Normalized tenant wallet balance from Fewatech Teams `GET /balance`.
 */
final class SmsBalance
{
    public function __construct(
        public readonly int $balancePoints,
        public readonly ?int $lowBalanceThreshold = null,
        public readonly ?string $lastTopupAt = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromResponse(array $data): self
    {
        return new self(
            balancePoints: (int) ($data['balance_points'] ?? 0),
            lowBalanceThreshold: isset($data['low_balance_threshold']) ? (int) $data['low_balance_threshold'] : null,
            lastTopupAt: isset($data['last_topup_at']) ? (string) $data['last_topup_at'] : null,
        );
    }

    /**
     * Rehydrate from a previously cached {@see toArray()} payload.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            balancePoints: (int) ($data['balance_points'] ?? 0),
            lowBalanceThreshold: isset($data['low_balance_threshold']) ? (int) $data['low_balance_threshold'] : null,
            lastTopupAt: isset($data['last_topup_at']) ? (string) $data['last_topup_at'] : null,
        );
    }

    /**
     * Whether the wallet is at/below its low-balance threshold.
     */
    public function isLow(): bool
    {
        return $this->lowBalanceThreshold !== null
            && $this->balancePoints <= $this->lowBalanceThreshold;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'balance_points' => $this->balancePoints,
            'low_balance_threshold' => $this->lowBalanceThreshold,
            'last_topup_at' => $this->lastTopupAt,
        ];
    }
}
