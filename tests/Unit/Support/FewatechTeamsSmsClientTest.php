<?php

namespace Tests\Unit\Support;

use App\Support\Sms\Data\SmsBalance;
use App\Support\Sms\Data\SmsSendResult;
use App\Support\Sms\Exceptions\InsufficientFundsException;
use App\Support\Sms\Exceptions\InvalidCredentialsException;
use App\Support\Sms\Exceptions\InvalidRecipientException;
use App\Support\Sms\Exceptions\IpNotAllowedException;
use App\Support\Sms\Exceptions\ProviderUnavailableException;
use App\Support\Sms\Exceptions\RateLimitedException;
use App\Support\Sms\Exceptions\ScopeDeniedException;
use App\Support\Sms\FewatechTeamsSmsClient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FewatechTeamsSmsClientTest extends TestCase
{
    private const BASE = 'https://fewatech.com.np/teams/api/sms';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sms.fewatech.base_url' => self::BASE,
            'sms.fewatech.token' => 'tsk_live_test',
            'sms.fewatech.retry_times' => 3,
            'sms.fewatech.retry_sleep' => 0,
        ]);
    }

    private function client(): FewatechTeamsSmsClient
    {
        return new FewatechTeamsSmsClient;
    }

    public function test_send_posts_json_array_with_idempotency_header_and_parses_result(): void
    {
        Http::fake([
            self::BASE.'/send' => Http::response([
                'success' => true,
                'data' => [
                    'message_id' => 42,
                    'status' => 'sent',
                    'points_charged' => 2,
                    'balance_after' => 98,
                    'recipients' => [
                        ['number' => '9843223774', 'status' => 'sent'],
                        ['number' => '9812345678', 'status' => 'sent'],
                    ],
                ],
            ], 200),
        ]);

        $result = $this->client()->send(['9843223774', '9812345678'], 'Hello there', 'key-abc');

        $this->assertInstanceOf(SmsSendResult::class, $result);
        $this->assertSame(42, $result->messageId);
        $this->assertSame('sent', $result->status);
        $this->assertSame(2, $result->pointsCharged);
        $this->assertSame(98, $result->balanceAfter);
        $this->assertCount(2, $result->recipients);

        Http::assertSent(function ($request) {
            return $request->url() === self::BASE.'/send'
                && $request->method() === 'POST'
                && $request['to'] === ['9843223774', '9812345678']
                && $request['text'] === 'Hello there'
                && $request->hasHeader('Authorization', 'Bearer tsk_live_test')
                && $request->hasHeader('Idempotency-Key', 'key-abc');
        });
    }

    public function test_send_throws_invalid_recipient_when_no_valid_numbers(): void
    {
        Http::fake();

        $this->expectException(InvalidRecipientException::class);

        $this->client()->send(['123', 'abc'], 'Hello');
    }

    public function test_402_maps_to_insufficient_funds(): void
    {
        Http::fake([
            self::BASE.'/send' => Http::response(['error' => ['code' => 'insufficient_funds', 'message' => 'Wallet too low']], 402),
        ]);

        $this->expectException(InsufficientFundsException::class);
        $this->expectExceptionMessage('Wallet too low');

        $this->client()->send(['9843223774'], 'Hi');
    }

    public function test_401_maps_to_invalid_credentials(): void
    {
        Http::fake([self::BASE.'/send' => Http::response(['message' => 'bad token'], 401)]);

        $this->expectException(InvalidCredentialsException::class);

        $this->client()->send(['9843223774'], 'Hi');
    }

    public function test_403_scope_denied_maps_to_scope_denied(): void
    {
        Http::fake([self::BASE.'/send' => Http::response(['error' => ['code' => 'scope_denied', 'message' => 'no scope']], 403)]);

        try {
            $this->client()->send(['9843223774'], 'Hi');
            $this->fail('Expected ScopeDeniedException');
        } catch (ScopeDeniedException $e) {
            $this->assertSame('no scope', $e->getMessage());
        }
    }

    public function test_403_ip_not_allowed_maps_to_ip_not_allowed(): void
    {
        Http::fake([self::BASE.'/send' => Http::response(['error' => ['code' => 'ip_not_allowed', 'message' => 'blocked ip']], 403)]);

        $this->expectException(IpNotAllowedException::class);

        $this->client()->send(['9843223774'], 'Hi');
    }

    public function test_422_maps_to_invalid_recipient(): void
    {
        Http::fake([self::BASE.'/send' => Http::response(['error' => ['code' => 'invalid_recipient', 'message' => 'bad number']], 422)]);

        $this->expectException(InvalidRecipientException::class);

        $this->client()->send(['9843223774'], 'Hi');
    }

    public function test_429_maps_to_rate_limited_with_retry_after(): void
    {
        Http::fake([
            self::BASE.'/send' => Http::response(['error' => ['code' => 'rate_limited']], 429, ['Retry-After' => '30']),
        ]);

        try {
            $this->client()->send(['9843223774'], 'Hi');
            $this->fail('Expected RateLimitedException');
        } catch (RateLimitedException $e) {
            $this->assertSame(30, $e->retryAfter());
        }
    }

    public function test_5xx_retries_with_same_idempotency_key_then_succeeds(): void
    {
        Http::fakeSequence(self::BASE.'/send')
            ->push(['error' => ['code' => 'provider_unavailable']], 503)
            ->push(['data' => ['message_id' => 7, 'status' => 'sent', 'points_charged' => 1]], 200);

        $result = $this->client()->send(['9843223774'], 'Hi', 'retry-key');

        $this->assertSame(7, $result->messageId);

        $sent = [];
        Http::assertSent(function ($request) use (&$sent) {
            $sent[] = $request->header('Idempotency-Key')[0] ?? null;

            return true;
        });

        // Two attempts, both carrying the SAME idempotency key.
        $this->assertCount(2, $sent);
        $this->assertSame(['retry-key', 'retry-key'], $sent);
    }

    public function test_5xx_exhausted_maps_to_provider_unavailable(): void
    {
        Http::fake([self::BASE.'/send' => Http::response(['error' => ['code' => 'provider_unavailable']], 500)]);

        $this->expectException(ProviderUnavailableException::class);

        $this->client()->send(['9843223774'], 'Hi', 'k');
    }

    public function test_balance_parses_points_and_threshold(): void
    {
        Http::fake([
            self::BASE.'/balance' => Http::response([
                'balance_points' => 250,
                'low_balance_threshold' => 100,
                'last_topup_at' => '2026-07-01T10:00:00Z',
            ], 200),
        ]);

        $balance = $this->client()->balance();

        $this->assertInstanceOf(SmsBalance::class, $balance);
        $this->assertSame(250, $balance->balancePoints);
        $this->assertSame(100, $balance->lowBalanceThreshold);
        $this->assertFalse($balance->isLow());
    }

    public function test_balance_low_flag(): void
    {
        Http::fake([
            self::BASE.'/balance' => Http::response(['balance_points' => 50, 'low_balance_threshold' => 100], 200),
        ]);

        $this->assertTrue($this->client()->balance()->isLow());
    }

    public function test_submit_topup_sends_multipart_with_slip_and_fields(): void
    {
        Http::fake([self::BASE.'/topups' => Http::response(['success' => true, 'data' => ['id' => 9, 'status' => 'pending']], 201)]);

        $slip = UploadedFile::fake()->create('receipt.png', 10, 'image/png');

        $response = $this->client()->submitTopup([
            'npr_amount' => 150,
            'payment_method' => 'bank',
            'payment_reference' => 'TXN-001',
            'requested_points' => 100,
        ], $slip);

        $this->assertSame('pending', $response['data']['status']);

        Http::assertSent(function ($request) {
            $body = collect($request->data())->keyBy('name');

            return $request->url() === self::BASE.'/topups'
                && $request->method() === 'POST'
                && $request->hasHeader('Idempotency-Key')
                && $request->isMultipart()
                && $body->has('npr_amount')
                && $body->has('slip');
        });
    }

    public function test_missing_token_throws_invalid_credentials_on_request(): void
    {
        config(['sms.fewatech.token' => null]);
        Http::fake();

        $this->expectException(InvalidCredentialsException::class);

        (new FewatechTeamsSmsClient)->send(['9843223774'], 'Hi');
    }
}
