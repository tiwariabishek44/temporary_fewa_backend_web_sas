<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GoogleAuthService
{
    /**
     * Find or create a user from Google profile data.
     *
     * @param  array{google_id:string, name:string, email:string, avatar_url:?string}  $profile
     */
    public function findOrCreateUser(array $profile): User
    {
        if (! Settings::getBool('registration.google_enabled', false)) {
            throw ValidationException::withMessages([
                'google' => __('auth.google.disabled'),
            ]);
        }

        // Try to find by google_id first, then by email
        $user = User::query()
            ->where('google_id', $profile['google_id'])
            ->first();

        if ($user) {
            $user->update([
                'avatar_url' => $profile['avatar_url'],
            ]);

            return $user;
        }

        // Check if email already exists (user registered via email/password)
        $user = User::query()
            ->where('email', $profile['email'])
            ->first();

        if ($user) {
            // Link Google account to existing user
            $user->update([
                'google_id' => $profile['google_id'],
                'avatar_url' => $profile['avatar_url'],
            ]);

            return $user;
        }

        // Create new user (no password — Google-only account)
        return DB::transaction(function () use ($profile): User {
            $user = User::query()->create([
                'name' => $profile['name'],
                'email' => $profile['email'],
                'google_id' => $profile['google_id'],
                'avatar_url' => $profile['avatar_url'],
                'password' => null,
                'preferred_locale' => app()->getLocale(),
                'email_verified_at' => now(), // Google accounts are pre-verified
            ]);

            // is_member / is_active are not mass-assignable — set explicitly.
            $user->forceFill([
                'is_member' => false,
                'is_active' => true,
            ])->save();

            return $user;
        });
    }

    /**
     * Verify a Google ID token (for mobile/API flow) and extract profile data.
     *
     * @return array{google_id:string, name:string, email:string, avatar_url:?string}
     */
    public function verifyIdToken(string $idToken): array
    {
        $payload = null;

        try {
            $client = new \Google\Auth\AccessToken;
            $payload = $client->verify($idToken, [
                'certsLocation' => \Google\Auth\AccessToken::IAP_CERT_URL,
            ]);
        } catch (\Throwable $e) {
            // Malformed JWT or unreachable certs endpoint. Fall through to
            // the Google_Client fallback; if that also fails the
            // ValidationException below will surface a clean 422.
            $payload = null;
        }

        if (! $payload) {
            try {
                $payload = $this->verifyWithGoogleClient($idToken);
            } catch (\Throwable $e) {
                $payload = null;
            }
        }

        if (! $payload || empty($payload['sub']) || empty($payload['email'])) {
            throw ValidationException::withMessages([
                'id_token' => __('auth.google.invalid_token'),
            ]);
        }

        return [
            'google_id' => $payload['sub'],
            'name' => $payload['name'] ?? $payload['email'],
            'email' => $payload['email'],
            'avatar_url' => $payload['picture'] ?? null,
        ];
    }

    private function verifyWithGoogleClient(string $idToken): ?array
    {
        $clientId = config('services.google.client_id');

        if (! $clientId) {
            return null;
        }

        $client = new \Google_Client(['client_id' => $clientId]);
        $payload = $client->verifyIdToken($idToken);

        return $payload ?: null;
    }
}
