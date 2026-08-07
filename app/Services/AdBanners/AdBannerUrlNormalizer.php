<?php

namespace App\Services\AdBanners;

class AdBannerUrlNormalizer
{
    /**
     * TLDs accepted for redirect URLs. Keep narrow on purpose: this is an admin-managed
     * field, so we'd rather reject an unknown TLD and let the admin clarify than silently
     * accept typos like ".cmo".
     *
     * Multi-label TLDs (e.g. com.np) MUST come before their single-label parents so the
     * matcher prefers the longer match.
     *
     * @var list<string>
     */
    public const ALLOWED_TLDS = [
        'com.np', 'org.np', 'gov.np', 'edu.np', 'ac.np', 'net.np', 'mil.np',
        'co.uk', 'org.uk', 'ac.uk', 'gov.uk',
        'com', 'np', 'org', 'net', 'io', 'co', 'gov', 'edu', 'info', 'biz',
        'app', 'dev', 'ai', 'tech', 'me', 'us',
    ];

    /**
     * @return array{ok: true, url: string}|array{ok: false, error: string}
     */
    public function normalize(string $input): array
    {
        $trimmed = trim($input);

        if ($trimmed === '') {
            return ['ok' => false, 'error' => 'URL is required.'];
        }

        if (! preg_match('#^[a-zA-Z][a-zA-Z0-9+.\-]*://#', $trimmed)) {
            $trimmed = 'https://'.ltrim($trimmed, '/');
        } else {
            // Force https:// regardless of user-provided scheme to avoid mixed-content.
            $trimmed = preg_replace('#^[a-zA-Z][a-zA-Z0-9+.\-]*://#', 'https://', $trimmed, 1);
        }

        $parts = parse_url($trimmed);

        if ($parts === false || empty($parts['host'])) {
            return ['ok' => false, 'error' => 'URL is malformed.'];
        }

        $host = strtolower($parts['host']);

        if (! $this->hostHasAllowedTld($host)) {
            return ['ok' => false, 'error' => 'URL must end with an allowed TLD (e.g. .com, .np, .org.np, .org).'];
        }

        $rebuilt = 'https://'.$host;

        if (isset($parts['port'])) {
            $rebuilt .= ':'.$parts['port'];
        }

        $rebuilt .= $parts['path'] ?? '';

        if (isset($parts['query'])) {
            $rebuilt .= '?'.$parts['query'];
        }

        if (isset($parts['fragment'])) {
            $rebuilt .= '#'.$parts['fragment'];
        }

        return ['ok' => true, 'url' => $rebuilt];
    }

    private function hostHasAllowedTld(string $host): bool
    {
        foreach (self::ALLOWED_TLDS as $tld) {
            if (str_ends_with($host, '.'.$tld)) {
                return true;
            }
        }

        return false;
    }
}
