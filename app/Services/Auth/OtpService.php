<?php

namespace App\Services\Auth;

use App\Mail\OtpCodeMail;
use App\Models\User;
use App\Services\Auth\Exceptions\OtpException;
use App\Support\Cache\TenantCache;
use App\Support\Phone\Exceptions\InvalidPhoneNumberException;
use App\Support\Phone\PhoneNumber;
use App\Support\Settings\Settings;
use App\Support\Sms\Contracts\SmsClient;
use App\Support\Sms\Exceptions\SmsClientException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class OtpService
{
    private int $ttlSeconds;

    private int $maxAttempts;

    private int $sendLimit;

    private int $sendDecaySeconds;

    public function __construct()
    {
        $this->ttlSeconds = (int) config('otp.ttl_seconds', 300);
        $this->maxAttempts = (int) config('otp.max_attempts', 5);
        $this->sendLimit = (int) config('otp.send_limit', 5);
        $this->sendDecaySeconds = (int) config('otp.send_decay', 3600);
    }

    /**
     * @return array{expires_in:int, dev_code:?string, channel:string}
     */
    public function send(User $user, string $purpose = 'login'): array
    {
        $identifier = $this->identifier($user);
        $channel = Settings::otpChannel();

        $result = $this->issueCode($identifier, $purpose);

        $this->deliverCode(
            identifier: $identifier,
            code: $result['code'],
            channel: $channel,
            email: $user->email,
            phone: $user->phone,
        );

        return [
            'expires_in' => $this->ttlSeconds,
            'dev_code' => $this->devCode($result['code']),
            'channel' => $channel,
        ];
    }

    public function verify(User $user, string $code, string $purpose = 'login'): void
    {
        $identifier = $this->identifier($user);
        $this->verifyByIdentifier($identifier, $purpose, $code);
    }

    public function verifyForIdentifier(string $email, string $code, string $purpose = 'login'): void
    {
        $identifier = Str::lower($email);
        $this->verifyByIdentifier($identifier, $purpose, $code);
    }

    private function issueCode(string $identifier, string $purpose): array
    {
        $sendRateKey = $this->sendRateKey($identifier, $purpose);

        if (RateLimiter::tooManyAttempts($sendRateKey, $this->sendLimit)) {
            $retryAfter = RateLimiter::availableIn($sendRateKey);

            throw new OtpException(
                'RATE_LIMITED',
                __('Too many OTP requests. Please try again later.'),
                429,
                $retryAfter,
            );
        }

        $code = $this->generateCode();
        $expiresAt = CarbonImmutable::now()->addSeconds($this->ttlSeconds);

        Cache::put($this->cacheKey($identifier, $purpose), [
            'hash' => Hash::make($code),
            'expires_at' => $expiresAt,
        ], $this->ttlSeconds);

        RateLimiter::hit($sendRateKey, $this->sendDecaySeconds);

        return ['code' => $code];
    }

    private function deliverCode(string $identifier, string $code, string $channel, ?string $email, ?string $phone): void
    {
        $minutes = (int) ceil($this->ttlSeconds / 60);

        if ($channel === 'sms') {
            $this->ensureSmsEnabled();

            if (blank($phone)) {
                throw new OtpException('OTP_PHONE_REQUIRED', __('otp.errors.phone_required'), 422);
            }

            try {
                $sanitizedPhone = PhoneNumber::assertTenDigits($phone);
            } catch (InvalidPhoneNumberException) {
                throw new OtpException('OTP_PHONE_INVALID', __('otp.errors.phone_invalid'), 422);
            }

            if (blank(config('sms.fewatech.token')) && app()->environment(['local', 'testing'])) {
                // Bail out early in local/test so developers can still read the dev_code without a provider token.
                return;
            }

            try {
                $message = __('otp.sms_message', ['code' => $code, 'minutes' => $minutes]);
                app(SmsClient::class)->send([$sanitizedPhone], $message);
            } catch (SmsClientException $exception) {
                throw new OtpException(
                    'OTP_SMS_FAILED',
                    __('otp.errors.sms_failed', ['message' => $exception->getMessage()]),
                    502,
                );
            }

            return;
        }

        if (blank($email)) {
            throw new OtpException('OTP_CHANNEL_UNAVAILABLE', __('otp.errors.email_required'), 422);
        }

        if (! app()->environment(['local', 'testing'])) {
            Mail::to($email)->send(new OtpCodeMail($code, $minutes));
        }
    }

    private function ensureSmsEnabled(): void
    {
        if (! Settings::getBool('features.enable_sms', false)) {
            throw new OtpException('OTP_CHANNEL_UNAVAILABLE', __('otp.errors.sms_disabled'), 422);
        }

        if (blank(config('sms.fewatech.token')) && ! app()->environment(['local', 'testing'])) {
            throw new OtpException('OTP_CHANNEL_UNAVAILABLE', __('otp.errors.sms_disabled'), 422);
        }
    }

    private function verifyByIdentifier(string $identifier, string $purpose, string $code): void
    {
        $verifyKey = $this->verifyRateKey($identifier, $purpose);

        if (RateLimiter::tooManyAttempts($verifyKey, $this->maxAttempts)) {
            $retryAfter = RateLimiter::availableIn($verifyKey);

            throw new OtpException(
                'RATE_LIMITED',
                __('Too many incorrect OTP attempts. Please request a new code.'),
                429,
                $retryAfter,
            );
        }

        $payload = Cache::get($this->cacheKey($identifier, $purpose));

        if (! $payload || ! isset($payload['hash'], $payload['expires_at'])) {
            throw new OtpException('OTP_EXPIRED', __('The OTP code has expired.'), 410);
        }

        $expiresAt = CarbonImmutable::parse($payload['expires_at']);

        if (CarbonImmutable::now()->greaterThan($expiresAt)) {
            Cache::forget($this->cacheKey($identifier, $purpose));

            throw new OtpException('OTP_EXPIRED', __('The OTP code has expired.'), 410);
        }

        if (! $this->codeMatches($code, (string) $payload['hash'])) {
            RateLimiter::hit($verifyKey, $this->ttlSeconds);

            throw new OtpException('OTP_INVALID', __('The OTP code is invalid.'), 422);
        }

        Cache::forget($this->cacheKey($identifier, $purpose));
        RateLimiter::clear($verifyKey);
    }

    private function generateCode(): string
    {
        if (app()->environment(['local', 'testing'])) {
            return '123456';
        }

        return (string) random_int(100_000, 999_999);
    }

    private function devCode(string $code): ?string
    {
        return app()->environment(['local', 'testing']) ? $code : null;
    }

    private function identifier(User $user): string
    {
        return Str::lower($user->email);
    }

    /**
     * OTP codes and their rate-limit counters live on the SHARED cache/Redis
     * backend, so a bare "otp:code:{purpose}:{email}" key would collide across
     * tenants: two tenants with the same-email user would overwrite each
     * other's code and share throttle counters (cross-tenant OTP clobber + a
     * throttle DoS). Route every key through the same tenant prefix used by
     * App\Support\Cache\TenantCache ("tenant:{id}:…" / "central:…") so keys are
     * isolated per tenant. Behaviour within a single tenant is unchanged (the
     * prefix is constant for that request).
     */
    private function cacheKey(string $identifier, string $purpose): string
    {
        return TenantCache::key('otp:code:'.$purpose.':'.$identifier);
    }

    private function sendRateKey(string $identifier, string $purpose): string
    {
        return TenantCache::key('otp:send:'.$purpose.':'.$identifier);
    }

    private function verifyRateKey(string $identifier, string $purpose): string
    {
        return TenantCache::key('otp:verify:'.$purpose.':'.$identifier);
    }

    private function codeMatches(string $plain, string $hash): bool
    {
        return Hash::check($plain, $hash);
    }
}
