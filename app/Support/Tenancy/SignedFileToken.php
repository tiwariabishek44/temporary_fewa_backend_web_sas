<?php

namespace App\Support\Tenancy;

use RuntimeException;

class SignedFileToken
{
    public static function issue(string $tenantId, string $disk, string $path, ?int $actorId = null, int $ttl = 300): string
    {
        $payload = json_encode([
            'tenant_id' => $tenantId,
            'disk' => $disk,
            'path' => $path,
            'actor_id' => $actorId,
            'exp' => time() + $ttl,
        ], JSON_THROW_ON_ERROR);

        $b64 = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $b64, config('app.key'));
        return $b64 . '.' . $sig;
    }

    public static function verify(string $token): array
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2) {
            throw new RuntimeException('Invalid signed-file token format.');
        }
        [$b64, $sig] = $parts;

        $expected = hash_hmac('sha256', $b64, config('app.key'));
        if (! hash_equals($expected, $sig)) {
            throw new RuntimeException('Invalid signed-file token signature.');
        }

        $padded = $b64 . str_repeat('=', (4 - strlen($b64) % 4) % 4);
        $json = base64_decode(strtr($padded, '-_', '+/'), true);
        if ($json === false) {
            throw new RuntimeException('Invalid signed-file token payload.');
        }

        $payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (($payload['exp'] ?? 0) < time()) {
            throw new RuntimeException('Signed-file token expired.');
        }
        return $payload;
    }
}
