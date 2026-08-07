<?php

namespace App\Support\Sms;

use App\Providers\SmsConfigOverrideProvider;
use App\Providers\SmsServiceProvider;
use App\Support\Phone\Exceptions\InvalidPhoneNumberException;
use App\Support\Phone\PhoneNumber;
use App\Support\Sms\Contracts\SmsClient;
use App\Support\Sms\Data\SmsBalance;
use App\Support\Sms\Data\SmsSendResult;
use App\Support\Sms\Exceptions\InsufficientFundsException;
use App\Support\Sms\Exceptions\InvalidCredentialsException;
use App\Support\Sms\Exceptions\InvalidRecipientException;
use App\Support\Sms\Exceptions\IpNotAllowedException;
use App\Support\Sms\Exceptions\ProviderUnavailableException;
use App\Support\Sms\Exceptions\RateLimitedException;
use App\Support\Sms\Exceptions\ScopeDeniedException;
use App\Support\Sms\Exceptions\SmsClientException;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * SMS client for the Fewatech Teams SMS API (bearer-authenticated, JSON send,
 * prepaid points wallet + top-up requests).
 *
 * Base URL + token are resolved from `config('sms.fewatech.*')`, which the
 * {@see SmsConfigOverrideProvider} overlays per tenant from the
 * encrypted tenant secret. A fresh instance is bound per resolution
 * ({@see SmsServiceProvider}) so each tenant/job picks up its own
 * credentials.
 *
 * Idempotency: writes carry an `Idempotency-Key`; on 5xx/timeout the request is
 * retried with the SAME key so a retried send never double-charges the wallet.
 * HMAC signing is intentionally NOT used in v1 (bearer only).
 */
class FewatechTeamsSmsClient implements SmsClient
{
    private ?string $token;

    private string $baseUrl;

    public function __construct(?string $token = null, ?string $baseUrl = null)
    {
        $this->token = $token ?? config('sms.fewatech.token');
        $this->baseUrl = rtrim((string) ($baseUrl ?? config('sms.fewatech.base_url', 'https://fewatech.com.np/teams/api/sms')), '/');
    }

    public static function make(?string $token = null, ?string $baseUrl = null): self
    {
        return new self($token, $baseUrl);
    }

    public function send(array $to, string $text, ?string $idempotencyKey = null): SmsSendResult
    {
        $recipients = $this->normalizeRecipients($to);

        if (trim($text) === '') {
            throw new InvalidRecipientException('SMS text must not be empty.');
        }

        $key = $idempotencyKey ?: (string) Str::uuid();

        $response = $this->withRetry(
            $key,
            fn (PendingRequest $request): Response => $request->post('/send', [
                'to' => $recipients,
                'text' => $text,
            ]),
        );

        $this->throwForStatus($response);

        return SmsSendResult::fromResponse($this->dataNode($response));
    }

    public function balance(): SmsBalance
    {
        $response = $this->withRetry(null, fn (PendingRequest $request): Response => $request->get('/balance'));

        $this->throwForStatus($response);

        return SmsBalance::fromResponse($this->dataNode($response));
    }

    public function messages(array $query = []): array
    {
        $response = $this->withRetry(null, fn (PendingRequest $request): Response => $request->get('/messages', $query));

        $this->throwForStatus($response);

        return $this->jsonArray($response);
    }

    public function transactions(array $query = []): array
    {
        $response = $this->withRetry(null, fn (PendingRequest $request): Response => $request->get('/transactions', $query));

        $this->throwForStatus($response);

        return $this->jsonArray($response);
    }

    public function topups(array $query = []): array
    {
        $response = $this->withRetry(null, fn (PendingRequest $request): Response => $request->get('/topups', $query));

        $this->throwForStatus($response);

        return $this->jsonArray($response);
    }

    public function submitTopup(array $fields, ?UploadedFile $slip = null): array
    {
        $key = (string) Str::uuid();

        // Build explicit Guzzle multipart elements ([{name, contents, ...}]) so
        // the body is always well-formed regardless of Laravel's array coercion.
        $multipart = $this->multipartFields($fields);

        if ($slip !== null) {
            $multipart[] = array_filter([
                'name' => 'slip',
                'contents' => (string) file_get_contents($slip->getRealPath()),
                'filename' => $slip->getClientOriginalName(),
                'headers' => array_filter(['Content-Type' => $slip->getMimeType()]),
            ], static fn ($value) => $value !== null && $value !== []);
        }

        $response = $this->withRetry(
            $key,
            fn (PendingRequest $request): Response => $request->asMultipart()->post('/topups', $multipart),
        );

        $this->throwForStatus($response);

        return $this->jsonArray($response);
    }

    /**
     * Build the base authenticated request. Token presence is asserted here so
     * DI (constructing the client for a token-less tenant) never fails — the
     * failure surfaces only when an actual request is attempted.
     */
    private function baseRequest(): PendingRequest
    {
        if (! filled($this->token)) {
            throw new InvalidCredentialsException('SMS auth token is not configured.');
        }

        return Http::baseUrl($this->baseUrl)
            ->withToken($this->token)
            ->acceptJson()
            ->connectTimeout((int) config('sms.fewatech.connect_timeout', 10))
            ->timeout((int) config('sms.fewatech.timeout', 30));
    }

    /**
     * Execute a request, retrying ONLY on 5xx responses and connection
     * timeouts, reusing the same Idempotency-Key each attempt so retried writes
     * never double-charge. `Retry-After` (seconds) on a 5xx is honored for the
     * backoff delay.
     *
     * @param  Closure(PendingRequest): Response  $perform
     */
    private function withRetry(?string $idempotencyKey, Closure $perform): Response
    {
        $times = max(1, (int) config('sms.fewatech.retry_times', 3));
        $baseSleepMs = max(0, (int) config('sms.fewatech.retry_sleep', 250));

        $lastException = null;

        for ($attempt = 1; $attempt <= $times; $attempt++) {
            $request = $this->baseRequest();

            if ($idempotencyKey !== null) {
                $request = $request->withHeaders(['Idempotency-Key' => $idempotencyKey]);
            }

            try {
                $response = $perform($request);
            } catch (ConnectionException $exception) {
                $lastException = $exception;

                if ($attempt < $times) {
                    $this->sleep($baseSleepMs * $attempt);

                    continue;
                }

                throw new ProviderUnavailableException(
                    $exception->getMessage() ?: 'SMS provider timed out.',
                    0,
                    $exception,
                );
            }

            if ($response->serverError() && $attempt < $times) {
                $this->sleep($this->retryDelayMs($response, $baseSleepMs, $attempt));

                continue;
            }

            return $response;
        }

        // Unreachable in practice (the loop returns or throws), but keeps the
        // return type total for static analysis.
        throw new ProviderUnavailableException(
            'SMS provider is unavailable.',
            0,
            $lastException,
        );
    }

    /**
     * Map a non-2xx response onto a typed exception. 2xx returns silently.
     */
    private function throwForStatus(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        $code = $this->errorCode($response);
        $message = $this->errorMessage($response);

        switch ($status) {
            case 401:
                throw new InvalidCredentialsException($message);
            case 402:
                throw new InsufficientFundsException($message);
            case 403:
                throw $code === 'ip_not_allowed'
                    ? new IpNotAllowedException($message)
                    : new ScopeDeniedException($message);
            case 422:
                throw new InvalidRecipientException($message);
            case 429:
                throw new RateLimitedException($message, $this->retryAfterSeconds($response));
        }

        if ($status >= 500) {
            throw new ProviderUnavailableException($message);
        }

        throw new SmsClientException($message);
    }

    /**
     * @param  array<int, string>  $to
     * @return array<int, string>
     */
    private function normalizeRecipients(array $to): array
    {
        $valid = [];

        foreach ($to as $number) {
            try {
                $valid[] = PhoneNumber::assertTenDigits((string) $number);
            } catch (InvalidPhoneNumberException) {
                // Skip invalid entries; surfaced below if none remain.
            }
        }

        $valid = array_values(array_unique($valid));

        if ($valid === []) {
            throw new InvalidRecipientException('No valid phone numbers were provided.');
        }

        return $valid;
    }

    /**
     * Convert an associative field map into explicit Guzzle multipart elements
     * (`[['name' => ..., 'contents' => ...], ...]`), skipping empty values.
     *
     * @param  array<string, mixed>  $fields
     * @return array<int, array{name: string, contents: string}>
     */
    private function multipartFields(array $fields): array
    {
        $elements = [];

        foreach ($fields as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $elements[] = [
                'name' => (string) $name,
                'contents' => is_scalar($value) ? (string) $value : json_encode($value),
            ];
        }

        return $elements;
    }

    /**
     * @return array<string, mixed>
     */
    private function dataNode(Response $response): array
    {
        $data = $response->json('data');

        if (is_array($data)) {
            return $data;
        }

        return $this->jsonArray($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonArray(Response $response): array
    {
        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function errorCode(Response $response): ?string
    {
        $code = $response->json('error.code') ?? $response->json('code');

        return is_string($code) ? $code : null;
    }

    private function errorMessage(Response $response): string
    {
        $message = $response->json('error.message')
            ?? $response->json('message')
            ?? $response->json('error');

        return is_string($message) && $message !== '' ? $message : 'SMS request failed.';
    }

    private function retryAfterSeconds(Response $response): ?int
    {
        $header = $response->header('Retry-After');

        return is_numeric($header) ? (int) $header : null;
    }

    private function retryDelayMs(Response $response, int $baseSleepMs, int $attempt): int
    {
        $retryAfter = $this->retryAfterSeconds($response);

        if ($retryAfter !== null) {
            return $retryAfter * 1000;
        }

        return $baseSleepMs * $attempt;
    }

    private function sleep(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            usleep($milliseconds * 1000);
        }
    }
}
