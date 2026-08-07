<?php

namespace App\Support\Renderers;

class CacheHasher
{
    /**
     * Produce a stable sha256 hash from the inputs that affect rendering.
     * Used as the cache key for rendered ID cards and certificates.
     *
     * @param  array<string,mixed>  $payload
     */
    public static function hash(int $templateId, string $templateUpdatedAt, array $payload): string
    {
        $normalized = self::normalize($payload);
        $json = json_encode([
            't' => $templateId,
            'u' => $templateUpdatedAt,
            'p' => $normalized,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return hash('sha256', $json);
    }

    /**
     * Whether a previously-stored render hash still matches the CURRENT render
     * inputs (template id + template updated_at + payload). The cache-skip gate
     * for ID cards / certificates: when this is true AND the issue already holds
     * a rendered file, the expensive Imagick/librsvg re-render can be skipped.
     *
     * A null/empty stored hash never matches (a never-rendered row must render),
     * and the compare is constant-time to keep it side-channel free even though
     * these hashes are not secrets.
     *
     * @param  array<string,mixed>  $payload
     */
    public static function matches(?string $storedHash, int $templateId, string $templateUpdatedAt, array $payload): bool
    {
        if ($storedHash === null || $storedHash === '') {
            return false;
        }

        return hash_equals($storedHash, self::hash($templateId, $templateUpdatedAt, $payload));
    }

    /**
     * Sort by key recursively so {a:1,b:2} hashes the same as {b:2,a:1}, and strip
     * the VOLATILE parts of any signed-URL value (see stabilizeValue).
     *
     * @param  array<mixed>  $input
     * @return array<mixed>
     */
    private static function normalize(array $input): array
    {
        ksort($input);
        foreach ($input as $key => $value) {
            $input[$key] = is_array($value)
                ? self::normalize($value)
                : self::stabilizeValue($value);
        }

        return $input;
    }

    /**
     * Neutralise the VOLATILE portion of a signed URL so it stops poisoning the
     * hash.
     *
     * A member's `photo_url` is a `URL::temporarySignedRoute(...)` with a 15-minute
     * expiry, so its `expires`/`signature` query params change on EVERY render even
     * when the underlying photo is identical. Left as-is, the payload hashed
     * differently each time and the skip-gate could NEVER fire for a photo-bearing
     * member — the exact members the render cache matters most for. Stripping those
     * two params leaves a STABLE photo identity: the file's path (route segment) +
     * `uid`, which changes only when the member's photo file actually changes
     * (a new File row → new path), so an unchanged photo now skips and a swapped
     * photo still re-renders.
     *
     * This runs identically wherever a hash is computed (both gates via matches(),
     * both render jobs via hash()), so the skip-check and the stored stamp stay in
     * lockstep by construction. It is a no-op for every non-signed value (only
     * strings carrying `signature=`/`expires=` in a query string are touched), and
     * it changes ONLY the hash input — never the persisted payload_json the renderer
     * consumes, so rendered output is byte-identical.
     *
     * NOTE: existing stored cache_hash values were computed BEFORE this change (with
     * the volatile URL embedded), so after deploy each ready card whose payload
     * carries a signed URL re-renders ONCE on its next regenerate, then stabilises.
     */
    private static function stabilizeValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        // Cheap guard: only signed URLs carry these, so everything else is untouched.
        if (! str_contains($value, 'signature=') && ! str_contains($value, 'expires=')) {
            return $value;
        }

        $parts = explode('?', $value, 2);

        // No query string to clean (e.g. a literal field value that merely contains
        // the substring) — leave it exactly as-is.
        if (count($parts) !== 2) {
            return $value;
        }

        parse_str($parts[1], $query);
        unset($query['signature'], $query['expires']);

        if ($query === []) {
            return $parts[0];
        }

        return $parts[0].'?'.http_build_query($query);
    }
}
