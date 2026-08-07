<?php

namespace App\Support\Sms\Contracts;

use App\Providers\SmsServiceProvider;
use App\Support\Sms\Data\SmsBalance;
use App\Support\Sms\Data\SmsSendResult;
use App\Support\Sms\FewatechTeamsSmsClient;
use Illuminate\Http\UploadedFile;

/**
 * Gateway-agnostic contract for the tenant SMS provider.
 *
 * The concrete binding is {@see FewatechTeamsSmsClient},
 * wired in {@see SmsServiceProvider}. Call sites depend on this
 * interface (never a concrete client) so the provider can be swapped without
 * touching notification / OTP / batch code.
 */
interface SmsClient
{
    /**
     * Send an SMS to one or more recipients.
     *
     * @param  array<int, string>  $to  10-digit recipient phone numbers.
     * @param  string|null  $idempotencyKey  Reused across retries so a re-queued
     *                                       send never double-charges the wallet.
     */
    public function send(array $to, string $text, ?string $idempotencyKey = null): SmsSendResult;

    /**
     * Fetch the tenant wallet balance (points).
     */
    public function balance(): SmsBalance;

    /**
     * List sent messages for this tenant.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function messages(array $query = []): array;

    /**
     * List wallet ledger transactions for this tenant.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function transactions(array $query = []): array;

    /**
     * List submitted top-up ("request for addition") records.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function topups(array $query = []): array;

    /**
     * Submit a top-up request with an optional payment slip (multipart).
     *
     * @param  array<string, mixed>  $fields  npr_amount, payment_method,
     *                                        payment_reference, requested_points.
     * @return array<string, mixed>
     */
    public function submitTopup(array $fields, ?UploadedFile $slip = null): array;
}
