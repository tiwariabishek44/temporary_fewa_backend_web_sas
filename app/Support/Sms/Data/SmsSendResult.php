<?php

namespace App\Support\Sms\Data;

/**
 * Normalized result of a Fewatech Teams `POST /send` call.
 *
 * The provider wraps the payload in `{"data": {...}}`; this DTO flattens the
 * useful fields so call sites never touch the raw response shape.
 */
final class SmsSendResult
{
    /**
     * @param  array<int, array<string, mixed>>  $recipients
     */
    public function __construct(
        public readonly ?int $messageId,
        public readonly ?string $status,
        public readonly int $pointsCharged,
        public readonly ?int $balanceAfter,
        public readonly array $recipients = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data  The `data` node of the send response.
     */
    public static function fromResponse(array $data): self
    {
        return new self(
            messageId: isset($data['message_id']) ? (int) $data['message_id'] : null,
            status: isset($data['status']) ? (string) $data['status'] : null,
            pointsCharged: (int) ($data['points_charged'] ?? 0),
            balanceAfter: isset($data['balance_after']) ? (int) $data['balance_after'] : null,
            recipients: is_array($data['recipients'] ?? null) ? $data['recipients'] : [],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'message_id' => $this->messageId,
            'status' => $this->status,
            'points_charged' => $this->pointsCharged,
            'balance_after' => $this->balanceAfter,
            'recipients' => $this->recipients,
        ];
    }
}
